<?php
/**
 * polski.berlin - TYPO3 Extension
 *
 * Author: Dipl.-Inform. Michał Murawicki
 * Rights holder: Roter Ballonchen-Club e.V.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * Oprogramowanie powstało w ramach projektu
 * "polski.berlin - Informacyjny portal polonijny
 * dla Polaków w Berlinie (2026)".
 *
 * Utwór powstał w ramach zlecania przez Kancelarię
 * Senatu realizacji zadań w zakresie opieki nad
 * Polonią i Polakami za granicą w 2026 roku.
 *
 * Projekt współfinansowany ze środków Kancelarii
 * Senatu RP za pośrednictwem Fundacji Wolność
 * i Demokracja, w ramach konkursu
 * "Senat - Polonia 2026".
 */

declare(strict_types=1);

namespace Rbc\Polskiberlin\Frontend;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Rbc\Polskiberlin\Account\AccountScope;
use Rbc\Polskiberlin\Account\DashboardQuery;
use Rbc\Polskiberlin\Backend\PortalScope;
use Rbc\Polskiberlin\Search\SearchQuery;
use Rbc\Polskiberlin\Search\SearchResults;
use Rbc\Polskiberlin\Search\SearchWorkLimit;
use Rbc\Polskiberlin\Submission\SubmissionInput;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\RateLimiter\RateLimiterFactory;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;

final readonly class CatalogQueryMiddleware implements MiddlewareInterface
{
    private const FILTERS = ['q', 'district', 'categoryType', 'topic', 'range', 'format', 'access', 'sort', 'p'];

    public function __construct(private PortalPages $pages, private SearchResults $results, private RateLimiterFactory $limiter,
        private AccountScope $accounts, private DashboardQuery $dashboard, private PublicPageCache $publicCache,
        private Context $context) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = $request->getAttribute('site');
        $routing = $request->getAttribute('routing');
        if (!$site instanceof Site || $site->getIdentifier() !== PortalScope::SITE
            || !$routing instanceof PageArguments
        ) {
            return $handler->handle($request);
        }
        $uid = $routing->getPageId();
        $session = $request->getAttribute('frontend.user');
        $accountPage = in_array($uid, array_map(fn($slug) => $this->pages->id($site, $slug), ['/login','/rejestracja','/konto']), true);
        if ($accountPage) {
            $instruction = $request->getAttribute('frontend.cache.instruction', new CacheInstruction());
            $instruction->disableCache('Prywatny widok konta.');
            $request = $request->withAttribute('frontend.cache.instruction', $instruction);
        }
        if ($uid > 0 && $accountPage) {
            if ($uid === $this->pages->id($site, '/konto')) {
                if (array_key_exists('view', $request->getQueryParams())) {
                    return $this->privateView($request, $site);
                }
                if ($routing->get('cHash') === null) {
                    // Zakładka i numery stron wpływają tylko na prywatny widok, a nie na routing TYPO3.
                    $args = array_diff_key($routing->getQueryArguments(),
                        array_fill_keys(['tab', 'likedPage', 'attendingPage', 'organizationPage', 'placePage'], true));
                    $request = $request->withAttribute('routing', new PageArguments(
                        $uid, $routing->getPageType(), $routing->getRouteArguments(), $routing->getStaticArguments(), $args,
                    ));
                }
            }
            $post = (array)$request->getParsedBody();
            if ($uid === $this->pages->id($site, '/login') && $request->getMethod() === 'POST'
                && ($post['logintype'] ?? '') === 'login' && !empty($session->user['tx_polskiberlin_email'])
                && (int)$session->user['pid'] === (int)$site->getSettings()->get('polskiberlin.account.usersPid')) {
                $url = $this->pages->url($site, '/konto');
                $submission = SubmissionInput::returnContext($post['intent'] ?? null);
                if ($submission !== null) {
                    $url = $this->pages->url($site, '/dodaj', $submission);
                } elseif (is_string($post['intent'] ?? null) && preg_match('/^(event|place|organization):([1-9][0-9]{0,8}):(like|attend)$/D', $post['intent'], $matches)) {
                    $url = $this->pages->detail($site, $matches[1], (int)$matches[2]) . '#pb-' . $matches[3];
                }
                return (new \TYPO3\CMS\Core\Http\RedirectResponse($url, 303))->withHeader('Cache-Control', 'private, no-store');
            }
            return $handler->handle($request)->withHeader('Cache-Control', 'private, no-store')
                ->withHeader('Referrer-Policy', 'no-referrer')->withHeader('X-Robots-Tag', 'noindex, nofollow');
        }
        if ($uid > 0 && in_array($uid, [$this->pages->id($site, '/dodaj'), $this->pages->id($site, '/kontakt')], true)) {
            $instruction = $request->getAttribute('frontend.cache.instruction', new CacheInstruction());
            $instruction->disableCache('Prywatny formularz i token przypisany do sesji.');
            return $handler->handle($request->withAttribute('frontend.cache.instruction', $instruction))->withHeader('Cache-Control', 'private, no-store');
        }
        foreach (SearchQuery::VIEWS as $slug => $mode) {
            if ($uid > 0 && $uid === $this->pages->id($site, $slug)) {
                $params = $request->getQueryParams();
                $api = $slug === '/szukaj' && isset($params['api']);
                if ($api && $request->getMethod() !== 'GET') {
                    return new JsonResponse(['error' => 'Dozwolona jest metoda GET.'], 405, ['Allow' => 'GET']);
                }
                if (!$this->acceptsRequest($request)) {
                    return new JsonResponse(['error' => 'Zbyt wiele zapytań. Spróbuj za minutę.'], 429, ['Retry-After' => '60']);
                }
                if ($api) {
                    if ($params['api'] !== 'v1' || !in_array($params['mode'] ?? 'search', [...array_values(SearchQuery::VIEWS), 'month'], true)) {
                        return new JsonResponse(['error' => 'Nieznany wariant API.'], 400);
                    }
                    $mode = $params['mode'] ?? 'search';
                    try {
                        $projection = $params['projection'] ?? 'both';
                        $offset = $params['overlayOffset'] ?? '0';
                        $monthAnchor = $params['monthAnchor'] ?? null;
                        if (!in_array($projection, ['both', 'list', 'map', 'calendar'], true)
                            || !is_scalar($offset) || !preg_match('/^\d{1,6}$/D', (string)$offset)
                            || (int)$offset > 120000 || (int)$offset % SearchResults::OVERLAY_PAGE_SIZE !== 0
                            || ((int)$offset !== 0 && !in_array($projection, ['map', 'calendar'], true))
                            || ($monthAnchor !== null && ($mode !== 'search' || (int)$offset !== 0
                                || !is_string($monthAnchor) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $monthAnchor)))
                        ) {
                            throw new \DomainException('Nieprawidłowa projekcja wyników wyszukiwania.');
                        }
                        unset($params['api'], $params['mode'], $params['projection'], $params['overlayOffset'], $params['monthAnchor']);
                        $query = SearchQuery::parse($params, $mode);
                        $month = $monthAnchor === null ? null : SearchResults::monthQuery($query, $monthAnchor);
                        $headers = ['Cache-Control' => 'private, no-store'];
                        $render = fn(): array => $mode === 'month' ? $this->results->month($site, $query)
                            : $this->results->get($site, $query, $projection, $month, (int)$offset);
                        if ($params === [] && $mode !== 'month' && $projection === 'both' && $offset === '0' && $month === null
                            && !$this->context->getPropertyFromAspect('frontend.user', 'isLoggedIn', false)
                            && !$request->getAttribute('backend.user')) {
                            [$data, $status] = $this->publicCache->defaultProjection($site, $request->getAttribute('language', $site->getDefaultLanguage()), $mode, $render);
                            $headers['Server-Timing'] = 'pb-api-cache;desc="' . $status . '"';
                        } else {
                            $data = $render();
                        }
                        return new JsonResponse($data, 200, $headers);
                    } catch (SearchWorkLimit $error) {
                        return new JsonResponse(['error' => $error->getMessage(), 'code' => 'search_scope'], 422,
                            ['Cache-Control' => 'private, no-store']);
                    } catch (\DomainException $error) {
                        return new JsonResponse(['error' => $error->getMessage()], 400);
                    } catch (\Throwable $error) {
                        \TYPO3\CMS\Core\Utility\GeneralUtility::makeInstance(\TYPO3\CMS\Core\Log\LogManager::class)
                            ->getLogger(self::class)->error('Błąd publicznego wyszukiwania polski.berlin', ['exception' => $error]);
                        return new JsonResponse(['error' => 'Wyszukiwanie jest chwilowo niedostępne.'], 503, ['Cache-Control' => 'no-store']);
                    }
                }
                $filters = array_intersect_key($routing->getQueryArguments(), array_flip(SearchQuery::FIELDS));
                if (isset($params['kind']) && !isset($params['kinds'])) {
                    // Formularz HTML pozwala zaznaczyć kilka typów także bez JavaScript.
                    $types = is_array($params['kind']) ? $params['kind'] : [$params['kind']];
                    if (array_filter($types, 'is_string') !== $types) {
                        return new JsonResponse(['error' => 'Nieprawidłowa lista typów.'], 400);
                    }
                    $params['kinds'] = implode(',', $types);
                    unset($params['kind']);
                    $filters['kind'] = true;
                    $request = $request->withQueryParams($params);
                }
                try {
                    SearchQuery::parse(array_intersect_key($params, array_flip(SearchQuery::FIELDS)), $mode);
                } catch (\DomainException $error) {
                    return new JsonResponse(['error' => $error->getMessage()], 400);
                }
                return $filters === [] ? $handler->handle($request) : $this->withFilters($request, $handler, $routing, $filters);
            }
        }
        if ($routing->getQueryArguments() === [] || $routing->get('cHash') !== null) {
            return $handler->handle($request);
        }
        $section = false;
        foreach (PortalPages::SECTIONS as $type) {
            if ($this->pages->id($site, $type['list']) === $uid) {
                $section = true;
                break;
            }
        }
        $district = false;
        if (!$section) {
            foreach (array_keys(PortalScope::DISTRICTS) as $code) {
                if ($this->pages->id($site, 'district:' . $code) === $uid) {
                    $district = true;
                    break;
                }
            }
        }
        $filters = [];
        foreach ($routing->getQueryArguments() as $key => $value) {
            if (is_scalar($value) && (($section && in_array($key, self::FILTERS, true))
                || ($district && preg_match('/^pbWidget[1-9]\d{0,9}$/D', $key)))
            ) {
                $filters[$key] = $value;
            }
        }
        if ($filters === []) {
            return $handler->handle($request);
        }

        return $this->withFilters($request, $handler, $routing, $filters);
    }

    private function privateView(ServerRequestInterface $request, Site $site): ResponseInterface
    {
        $headers = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow'];
        if ($request->getMethod() !== 'GET') {
            return new JsonResponse(['error' => 'Dozwolona jest metoda GET.'], 405, $headers + ['Allow' => 'GET']);
        }
        $owner = $this->accounts->current($request);
        if ($owner <= 0) {
            return new JsonResponse(['error' => 'Zaloguj się, aby zobaczyć swoje dane.'], 401, $headers);
        }
        $params = $request->getQueryParams();
        try {
            if ($params['view'] === 'calendar' && array_diff_key($params, array_flip(['view', 'from', 'to'])) === []) {
                [$from, $to] = DashboardQuery::dateRange($params['from'] ?? null, $params['to'] ?? null);
                return new JsonResponse(['events' => $this->dashboard->terms($site, $owner, $from, $to)], 200, $headers);
            }
            if ($params['view'] === 'map' && array_diff_key($params, array_flip(['view', 'kind'])) === []
                && in_array($params['kind'] ?? '', ['organization', 'place'], true)) {
                return new JsonResponse(['points' => $this->dashboard->map($site, $owner, $params['kind'])], 200, $headers);
            }
            throw new \DomainException('Nieznany widok konta.');
        } catch (\DomainException $error) {
            return new JsonResponse(['error' => $error->getMessage()], 400, $headers);
        }
    }

    private function acceptsRequest(ServerRequestInterface $request): bool
    {
        // Na Windows dwa równoczesne zapisy tego samego licznika plikowego mogą kolidować.
        $key = $request->getAttribute('normalizedParams')->getRemoteAddress();
        $lock = \TYPO3\CMS\Core\Utility\GeneralUtility::makeInstance(\TYPO3\CMS\Core\Locking\LockFactory::class)
            ->createLocker('polskiberlin-search-rate-' . substr(hash('sha256', $key), 0, 2));
        $lock->acquire();
        try {
            return $this->limiter->createLimiter([
                'id' => 'polskiberlin-public-search', 'policy' => 'sliding_window', 'limit' => 90, 'interval' => '1 minute',
            ], $key)->consume()->isAccepted();
        } finally {
            $lock->release();
        }
    }

    private function withFilters(ServerRequestInterface $request, RequestHandlerInterface $handler, PageArguments $routing, array $filters): ResponseInterface
    {
        $uid = $routing->getPageId();
        // Filtry interfejsu nie sterują trasą ani pluginem. Pozostałe parametry nadal sprawdza TYPO3.
        $query = array_diff_key($routing->getQueryArguments(), $filters);
        $cache = $request->getAttribute('frontend.cache.instruction', new CacheInstruction());
        $cache->disableCache('polski.berlin: filtry publicznego katalogu');
        return $handler->handle($request
            ->withAttribute('polskiberlin.catalog.filters', $filters)
            ->withAttribute('frontend.cache.instruction', $cache)
            ->withAttribute('routing', new PageArguments(
                $uid, $routing->getPageType(), $routing->getRouteArguments(), $routing->getStaticArguments(), $query,
            )));
    }
}
