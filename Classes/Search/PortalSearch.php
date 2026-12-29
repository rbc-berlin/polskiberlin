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

namespace Rbc\Polskiberlin\Search;

use TYPO3\CMS\Core\Site\Entity\Site;

final readonly class PortalSearch
{
    public function __construct(
        private SearchScope $scope,
        private SearchCandidates $candidates,
        private CatalogSearchSource $catalog,
        private EditorialSearchSource $editorial,
        private SearchTaxonomy $taxonomy,
    ) {}

    /**
     * Wyniki ze sprawdzoną publikacją i kolejnością, przed paginacją i licznikami.
     * date i bbox są zakresami [od, do] w Unix time oraz [west, south, east, north] w WGS84.
     * range: upcoming (domyślne), archive lub all. topics: UID kategorii łączone warunkiem OR.
     */
    public function search(Site $site, string $phrase = '', array $filters = []): array
    {
        return $this->searchViews($site, $phrase, ['results' => $filters])['results'];
    }

    /** Przy kilku projekcjach wspólny dokument i jego podpis są odczytywane tylko raz. */
    public function searchViews(Site $site, string $phrase, array $views): array
    {
        $started = hrtime(true);
        $initialMemory = memory_get_usage();
        $scope = $this->scope->site();
        $results = array_fill_keys(array_keys($views), []);
        if ($site->getIdentifier() !== $scope->getIdentifier() || $site->getRootPageId() !== $scope->getRootPageId()) {
            return $results;
        }

        $words = SearchText::words($phrase);
        if ($words === [] && trim($phrase) !== '') {
            return $results;
        }
        $kinds = [];
        foreach ($views as &$filters) {
            $filters = $this->prepare($filters);
            $kinds += array_fill_keys($filters['kinds'], true);
        }
        unset($filters);
        if ($kinds === []) {
            return $results;
        }

        $pid = $this->scope->indexPid();
        $candidates = $words ? $this->candidates->find($pid, $words, array_keys($kinds)) : null;
        $this->checkBudget($started, $initialMemory);
        $now = time();
        $visited = $terms = 0;
        foreach (array_keys($kinds) as $kind) {
            $relevant = array_filter($views, static fn(array $filters): bool => in_array($kind, $filters['kinds'], true));
            $early = $this->commonFilters($relevant);
            $early['range'] ??= count($relevant) > 1 ? 'all' : 'upcoming';
            $early['visibilityTime'] = $now;
            $uids = $candidates === null ? null : array_keys($candidates[$kind] ?? []);
            $batches = $uids === null ? [null] : array_chunk($uids, 250);
            foreach ($batches as $batch) {
                $documents = $kind === 'page'
                    ? $this->editorial->documents($batch, $words !== [], $early)
                    : $this->catalog->documents($kind, $batch, $early, $words !== []);
                foreach ($documents as $doc) {
                    $terms += count($doc->occurrences) + count($doc->locations);
                    if (++$visited > SearchCandidates::LIMIT || $terms > 120000) {
                        throw new SearchWorkLimit();
                    }
                    $this->checkBudget($started, $initialMemory);
                    $indexed = $candidates[$kind][$doc->uid] ?? [];
                    $matches = [];
                    foreach ($relevant as $view => $filters) {
                        $row = $this->result($doc, $filters, $now);
                        if ($row !== null) {
                            $matches[$view] = $row;
                        }
                    }
                    if ($matches === []) {
                        continue;
                    }
                    $signature = $words ? $doc->signature() : '';
                    if ($words && !isset($indexed[$signature])) {
                        continue;
                    }
                    $rank = $words ? $this->titleRank($doc->title, $words) : 0;
                    foreach ($matches as $view => $row) {
                        $results[$view][$doc->key()] = $row + ['rank' => $rank, 'score' => $indexed[$signature] ?? 0.0];
                    }
                }
            }
        }

        foreach ($results as $view => &$rows) {
            $rows = $view === 'month' ? array_values($rows) : $this->order($rows, $views[$view]);
        }
        unset($rows);
        $this->checkBudget($started, $initialMemory);
        return $results;
    }

    private function checkBudget(int $started, int $initialMemory): void
    {
        if (hrtime(true) - $started > 3_000_000_000 || memory_get_usage() - $initialMemory > 96 * 1024 * 1024) {
            throw new SearchWorkLimit();
        }
    }

    private function prepare(array $filters): array
    {
        $kinds = array_intersect(array_keys(SearchDocument::INDEX_TYPES), $filters['kinds'] ?? array_keys(SearchDocument::INDEX_TYPES));
        if (isset($filters['date']) || isset($filters['format']) || isset($filters['price'])) {
            $kinds = array_intersect($kinds, ['event']);
        }
        if (isset($filters['access'])) {
            $kinds = array_intersect($kinds, ['place']);
        }
        if (isset($filters['bbox']) || isset($filters['type']) || isset($filters['audience'])) {
            $kinds = array_diff($kinds, ['page']);
        }
        $filters['kinds'] = array_values($kinds);
        $filters['topics'] = $this->taxonomy->expandTopics($filters['topics'] ?? []);
        if (isset($filters['audience'])) {
            $filters['audienceIds'] = $this->taxonomy->audienceIds($filters['audience']);
        }
        return $filters;
    }

    /** Zawężenie SQL może wykluczyć wyłącznie rekord zbędny we wszystkich projekcjach. */
    private function commonFilters(array $views): array
    {
        $common = reset($views);
        foreach ($views as $filters) {
            foreach ($common as $key => $value) {
                if (!array_key_exists($key, $filters) || $value !== $filters[$key]) {
                    unset($common[$key]);
                }
            }
        }
        return $common;
    }

    private function order(array $results, array $filters): array
    {
        $collator = new \Collator('pl_PL');
        uasort($results, static function (array $a, array $b) use ($collator, $filters): int {
            if (($filters['sort'] ?? '') === 'name') {
                return $collator->compare($a['title'], $b['title']) ?: strcmp($a['id'], $b['id']);
            }
            if (($filters['sort'] ?? '') === 'featured' && $a['featured'] !== $b['featured']) {
                return $b['featured'] <=> $a['featured'];
            }
            return ($b['rank'] <=> $a['rank']) ?: ($b['score'] <=> $a['score'])
                ?: (($a['kind'] === 'event' && $b['kind'] === 'event') ? ($a['dateOrder'] <=> $b['dateOrder']) : ($a['kind'] <=> $b['kind']))
                ?: ($collator->compare($a['title'], $b['title']) ?: ($a['uid'] <=> $b['uid']));
        });

        return array_values($results);
    }

    private function result(SearchDocument $doc, array $filters, int $now): ?array
    {
        if (($filters['topics'] !== [] && !array_intersect($filters['topics'], $doc->topics))
            || (isset($filters['district']) && !in_array($filters['district'], $doc->districts, true))
        ) {
            return null;
        }
        foreach (['format', 'price', 'access'] as $field) {
            if (isset($filters[$field]) && ($doc->attributes[$field] ?? null) !== $filters[$field]) {
                return null;
            }
        }
        if ((isset($filters['type']) && !in_array($filters['type'], $doc->attributes['type'] ?? [], true))
            || (isset($filters['audienceIds']) && !array_intersect($filters['audienceIds'], $doc->attributes['audience'] ?? []))
        ) {
            return null;
        }
        $occurrences = $doc->occurrences;
        $locations = $doc->locations;
        foreach ($locations as $index => &$location) {
            $location['uid'] = $doc->attributes['locationIds'][$index] ?? $doc->uid;
        }
        unset($location);
        $archive = ($filters['range'] ?? '') === 'archive';
        if ($doc->kind === 'event') {
            $occurrences = $doc->matchingOccurrences($filters, $now);
            if ($occurrences === []) {
                return null;
            }
        } elseif (isset($filters['bbox'])) {
            $locations = array_values(array_filter($locations, static fn(array $location): bool => SearchDocument::inBounds($location['coordinates'], $filters['bbox'])));
            if ($locations === []) {
                return null;
            }
        }
        $starts = array_column($occurrences, 'start');

        return [
            'id' => $doc->key(), 'kind' => $doc->kind, 'uid' => $doc->uid, 'url' => $doc->url,
            'title' => $doc->title, 'summary' => $doc->summary, 'topics' => $doc->topics,
            'districts' => $doc->kind === 'event' ? array_values(array_unique(array_filter(array_column($occurrences, 'district')))) : $doc->districts, 'occurrences' => $occurrences, 'locations' => $locations,
            'audiences' => $doc->attributes['audience'] ?? [], 'types' => $doc->attributes['type'] ?? [],
            'image' => $doc->attributes['image'] ?? null, 'featured' => $doc->attributes['featured'] ?? false,
            'dateOrder' => $starts ? ($archive ? -max($starts) : min($starts)) : 0,
        ];
    }

    private function titleRank(string $title, array $words): int
    {
        $title = SearchText::words($title);
        if ($title === $words) {
            return 3;
        }
        if (array_slice($title, 0, count($words)) === $words) {
            return 2;
        }

        return array_diff($words, $title) === [] ? 1 : 0;
    }
}

