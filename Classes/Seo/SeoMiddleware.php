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

namespace Rbc\Polskiberlin\Seo;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Rbc\Polskiberlin\Backend\PortalScope;
use Rbc\Polskiberlin\Frontend\PublicPageCache;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\MetaTag\MetaTagManagerRegistry;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;

final readonly class SeoMiddleware implements MiddlewareInterface
{
    public function __construct(private SeoPolicy $policy, private PageRepository $pages,
        private PublicPageCache $cache, private MetaTagManagerRegistry $meta) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = $request->getAttribute('site');
        $routing = $request->getAttribute('routing');
        if (!$site instanceof Site || $site->getIdentifier() !== PortalScope::SITE
            || !$routing instanceof PageArguments || (int)$routing->getPageType() !== 0) {
            return $handler->handle($request);
        }
        $page = $this->pages->getPage($routing->getPageId());
        if ($page === []) {
            return $handler->handle($request);
        }
        $slug = $page['slug'];
        $private = in_array($slug, [...SeoPolicy::ACCOUNTS, '/dodaj', '/kontakt'], true);
        $eligible = !$private && $request->getUri()->getQuery() === ''
            && in_array($request->getMethod(), ['GET', 'HEAD'], true);
        $this->cache->begin();
        if ($eligible) {
            $request = $request->withAttribute(PublicPageCache::ATTRIBUTE, true);
        } elseif (!$private) {
            $instruction = $request->getAttribute('frontend.cache.instruction', new CacheInstruction());
            $instruction->disableCache('polski.berlin: publiczny widok z parametrami.');
            $request = $request->withAttribute('frontend.cache.instruction', $instruction);
        }
        $state = $this->policy->forRequest($request, $site, $page);
        try {
            $response = $handler->handle($request->withAttribute(SeoState::ATTRIBUTE, $state));
        } catch (PropagateResponseException $error) {
            $response = $error->getResponse();
        }

        $response = $response->withHeader('Cache-Control', 'private, no-store');
        if ($slug === '/szukaj' && isset($request->getQueryParams()['api'])) {
            return $response->withHeader('X-Robots-Tag', 'noindex, nofollow');
        }
        if ($private && $response->hasHeader('X-Robots-Tag')) {
            return $response;
        }
        if ($response->getStatusCode() >= 400) {
            return $response->withHeader('X-Robots-Tag', 'noindex, follow');
        }
        $status = $eligible && $response->getStatusCode() === 200 ? $this->cache->status() : null;
        if ($status !== null) {
            $response = $response->withAddedHeader('Server-Timing', 'pb-page-cache;desc="' . $status . '"');
        }
        // Po trafieniu TYPO3 przywraca metadane wyrenderowanej strony, także robots ustawione dla konkretnego szczegółu.
        $cachedRobots = $status === 'hit' ? $this->meta->getManagerForProperty('robots')->getProperty('robots') : [];
        return $response->withHeader('X-Robots-Tag', $cachedRobots[0]['content'] ?? $state->robots());
    }
}
