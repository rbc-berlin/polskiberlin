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

use Psr\Http\Message\ServerRequestInterface;
use Rbc\Polskiberlin\Backend\PortalScope;
use Rbc\Polskiberlin\Domain\Repository\CatalogSelection;
use Rbc\Polskiberlin\Frontend\PortalPages;
use Rbc\Polskiberlin\Search\SearchQuery;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Site\Entity\Site;

final class SeoPolicy
{
    public const ACCOUNTS = ['/login', '/rejestracja', '/konto'];
    private const NOINDEX = ['/szukaj', '/dodaj'];

    private array $recordAvailability = [];

    public function __construct(
        private readonly CatalogSelection $catalog,
        private readonly ConnectionPool $pool,
    ) {}

    public function forRequest(ServerRequestInterface $request, Site $site, array $page): SeoState
    {
        $slug = (string)($page['slug'] ?? '');
        $follow = empty($page['no_follow']) && !in_array($slug, self::ACCOUNTS, true);
        $state = new SeoState($this->isPageIndexable($page), $follow);
        $args = $this->contentArguments($request->getQueryParams());
        $listKind = self::kindFor($slug, 'list');
        $filterKeys = match (true) {
            $listKind !== null => ['q', 'district', 'categoryType', 'topic', 'range', 'format', 'access', 'sort', 'p'],
            isset(SearchQuery::VIEWS[$slug]) => [...SearchQuery::FIELDS, 'kind', 'api', 'mode'],
            $slug === '/kontakt' => ['kind', 'action', 'target', 'url', 'status', 'result'],
            default => [],
        };
        $filters = array_filter(array_intersect_key($args, array_flip($filterKeys)), static fn($v): bool => $v !== '');
        if ($listKind !== null && isset($filters['p']) && is_scalar($filters['p'])
            && preg_match('/^[1-9][0-9]{0,8}$/D', (string)$filters['p'])) {
            $state->pageNumber = (int)$filters['p'];
            unset($filters['p']);
        }
        $hasWidgetPage = str_starts_with($slug, '/dzielnica/')
            && array_filter(array_keys($args), static fn($key): bool => preg_match('/^pbWidget[1-9][0-9]*$/D', (string)$key) === 1) !== [];
        if (!$state->index || $filters !== [] || $hasWidgetPage || !in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            $state->exclude();
            return $state;
        }
        $router = $request->getAttribute('language') ?? $site->getDefaultLanguage();
        $arguments = ['_language' => $router];
        $address = (string)$site->getRouter()->generateUri((int)$page['uid'], $arguments, '', RouterInterface::ABSOLUTE_URL);
        $state->canonical = $address . ($state->pageNumber > 1 ? '?p=' . $state->pageNumber : '');
        return $state;
    }

    public function isPageIndexable(array $page): bool
    {
        $slug = (string)($page['slug'] ?? '');
        if ($slug === '' || (int)($page['doktype'] ?? 0) !== 1 || !empty($page['no_index'])
            || !empty($page['fe_group']) && $page['fe_group'] !== '0'
            || in_array($slug, [...self::ACCOUNTS, ...self::NOINDEX], true)
            || self::kindFor($slug, 'detail') !== null) {
            return false;
        }
        $district = (string)($page[PortalScope::DISTRICT_FIELD] ?? '');
        if (isset(PortalScope::DISTRICTS[$district])) {
            return trim((string)($page['abstract'] ?? '')) !== ''
                && ($this->hasEditorialContent((int)$page['uid'])
                    || $this->hasRecords('event', $district) || $this->hasRecords('organization', $district)
                    || $this->hasRecords('place', $district));
        }
        $kind = self::kindFor($slug, 'list');
        if ($kind !== null || $slug === '/kalendarz') {
            return $this->hasRecords($kind ?? 'event');
        }
        if ($slug === '/mapa') {
            return $this->hasRecords('event', '', true) || $this->hasRecords('place', '', true)
                || $this->hasRecords('organization', '', true);
        }
        return true;
    }

    public static function kindFor(string $slug, string $view): ?string
    {
        foreach (PortalPages::SECTIONS as $kind => $section) {
            if ($section[$view] === $slug) {
                return $kind;
            }
        }
        return null;
    }

    public static function isDemo(string $slug, string $name): bool
    {
        return preg_match('/^demo(?:[-_]|$)/iD', ltrim($slug, '/')) === 1
            || preg_match('/^demo(?:\s|[-_:]|$)/iuD', trim($name)) === 1;
    }

    private function hasRecords(string $kind, string $district = '', bool $mapped = false): bool
    {
        $key = $kind . ':' . $district . ':' . (int)$mapped;
        if (array_key_exists($key, $this->recordAvailability)) {
            return $this->recordAvailability[$key];
        }
        $batch = 50;
        $filters = array_filter(['district' => $district, 'range' => $mapped ? 'all' : 'upcoming']) + ['excludeDemo' => true];
        for ($offset = 0; ; $offset += $batch) {
            $records = $this->catalog->records($kind, $filters, $batch, $offset);
            foreach ($records as $record) {
                if (CatalogMetadata::isIndexable($record) && (!$mapped || CatalogMetadata::hasMapLocation($record))) {
                    return $this->recordAvailability[$key] = true;
                }
            }
            if (count($records) < $batch) {
                return $this->recordAvailability[$key] = false;
            }
        }
    }

    private function hasEditorialContent(int $uid): bool
    {
        $query = $this->pool->getQueryBuilderForTable('tt_content');
        $query->setRestrictions(new FrontendRestrictionContainer());
        foreach ($query->select('bodytext', 'fe_group')->from('tt_content')
            ->where($query->expr()->eq('pid', $uid), $query->expr()->eq('colPos', 0), $query->expr()->eq('sys_language_uid', 0))
            ->executeQuery()->iterateAssociative() as $row) {
            if (empty($row['fe_group']) && mb_strlen(SeoText::plain((string)$row['bodytext'])) >= 140) {
                return true;
            }
        }
        return false;
    }

    private function contentArguments(array $arguments): array
    {
        return array_filter($arguments, static fn($key): bool => preg_match('/^(?:utm_|gclid$|fbclid$|msclkid$|cHash$|id$)/i', (string)$key) !== 1, ARRAY_FILTER_USE_KEY);
    }
}
