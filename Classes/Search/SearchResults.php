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

use Rbc\Polskiberlin\Backend\PortalScope;
use Rbc\Polskiberlin\Domain\Event\EventTime;
use Rbc\Polskiberlin\Domain\Repository\CatalogSelection;
use Rbc\Polskiberlin\Frontend\PublicImages;
use TYPO3\CMS\Core\Site\Entity\Site;

final readonly class SearchResults
{
    public const PAGE_SIZE = 12;
    public const OVERLAY_PAGE_SIZE = 1000;

    public function __construct(
        private PortalSearch $search,
        private SearchTaxonomy $taxonomy,
        private CatalogSelection $catalog,
        private PublicImages $publicImages,
    ) {}

    public function get(Site $site, array $query, string $projection = 'both', ?array $month = null, int $offset = 0): array
    {
        $views = ['results' => $query['filters']];
        if ($month !== null) {
            $views['month'] = $month['filters'];
        }
        $records = $this->search->searchViews($site, $query['state']['q'] ?? '', $views);
        $data = self::project($records['results'], $query, $offset === 0 ? $this->taxonomy->facetMatches() : [],
            $projection, $offset, $this->cardImages(...));
        if ($month !== null) {
            $data['monthSummary'] = self::monthSummary($records['month'], ...$month['filters']['date']);
        }
        return $data;
    }

    /** Miesiąc zależy od filtrów wspólnych, bez przedziału i paginacji listy. */
    public static function monthQuery(array $query, string $anchor): array
    {
        $state = array_diff_key($query['state'], array_flip(['from', 'to', 'p', 'sort', 'view', 'panel']));
        $state['anchor'] = $anchor;
        return SearchQuery::parse($state, 'month');
    }

    public function month(Site $site, array $query): array
    {
        $records = $this->search->searchViews($site, $query['state']['q'] ?? '', ['month' => $query['filters']]);
        return self::monthSummary($records['month'], ...$query['filters']['date']);
    }

    /** Liczniki różnicowe i agenda czterech terminów nie rosną wraz z liczbą pokrytych dób. */
    public static function monthSummary(array $records, int $start, int $end): array
    {
        $changes = $agenda = $dayStarts = $dayKeys = $starts = [];
        for ($day = EventTime::berlin(new \DateTimeImmutable('@' . $start))->setTime(0, 0);
            $day->getTimestamp() < $end; $day = $day->modify('+1 day')) {
            $dayStarts[] = $day->getTimestamp();
            $dayKeys[] = $day->format('Y-m-d');
        }
        $order = static fn(array $a, array $b): int => ($a['startsAt'] <=> $b['startsAt']) ?: ($a['title'] <=> $b['title'])
            ?: ($b['rank'] <=> $a['rank']) ?: ($b['score'] <=> $a['score']) ?: ($a['dateOrder'] <=> $b['dateOrder'])
            ?: ($a['uid'] <=> $b['uid']);
        $last = null;
        foreach ($records as $record) {
            foreach ($record['occurrences'] as $term) {
                $first = max($start, $term['start']);
                $stop = min($end, EventTime::filterEnd($term['start'], $term['end']));
                if ($first >= $stop) {
                    continue;
                }
                $day = self::dayIndex($dayStarts, $first);
                $after = self::dayIndex($dayStarts, $stop - 1) + 1;
                $changes[$day] = ($changes[$day] ?? 0) + 1;
                $changes[$after] = ($changes[$after] ?? 0) - 1;

                $startsAt = $starts[(int)$term['allDay']][$term['start']] ??= self::iso($term['start'], $term['allDay']);
                $entry = ['startsAt' => $startsAt, 'title' => $record['title'], 'url' => $record['url'],
                    'rank' => $record['rank'] ?? 0, 'score' => $record['score'] ?? 0.0,
                    'dateOrder' => $record['dateOrder'] ?? 0, 'uid' => $record['uid'] ?? 0];
                if ($last === null || count($agenda) < 4 || $order($entry, $last) < 0) {
                    $agenda[] = $entry;
                    usort($agenda, $order);
                    if (count($agenda) > 4) {
                        array_pop($agenda);
                    }
                    $last = end($agenda);
                }
            }
        }
        $counts = [];
        $active = 0;
        foreach ($dayKeys as $index => $key) {
            $active += $changes[$index] ?? 0;
            if ($active > 0) {
                $counts[$key] = $active;
            }
        }
        $agenda = array_map(static fn(array $entry): array => array_intersect_key($entry, array_flip(['startsAt', 'title', 'url'])), $agenda);
        return ['days' => (object)$counts, 'agenda' => $agenda];
    }

    private static function dayIndex(array $starts, int $timestamp): int
    {
        $low = 0;
        $high = count($starts) - 1;
        while ($low < $high) {
            $middle = intdiv($low + $high + 1, 2);
            if ($starts[$middle] <= $timestamp) {
                $low = $middle;
            } else {
                $high = $middle - 1;
            }
        }
        return $low;
    }

    public static function project(
        array $records,
        array $query,
        array $facetMatches = [],
        string $projection = 'both',
        int $offset = 0,
        ?callable $images = null,
    ): array {
        $count = count($records);
        $pages = max(1, (int)ceil($count / self::PAGE_SIZE));
        $page = min($pages, (int)($query['filters']['p'] ?? 1));
        $totals = array_fill_keys(['events', 'organizations', 'places', 'pages'], 0);
        $facets = ['districts' => [], 'topics' => [], 'audiences' => [], 'types' => []];
        $features = $terms = [];
        $max = $offset + self::OVERLAY_PAGE_SIZE;
        $featureCount = $termCount = 0;
        $map = in_array($projection, ['map', 'both'], true);
        $calendar = in_array($projection, ['calendar', 'both'], true);
        foreach ($records as $index => $record) {
            $kind = $record['kind'];
            ++$totals[$kind . 's'];
            if ($offset === 0) {
                self::addFacets($facets, $record, $facetMatches);
            }
            $size = count($record['occurrences']);
            $common = null;
            if ($calendar && $termCount < $max && $termCount + $size > $offset) {
                $common = self::overlayLink($record, $index);
                $slice = array_slice($record['occurrences'], max(0, $offset - $termCount), $max - max($termCount, $offset));
                foreach ($slice as $term) {
                    $terms[] = $common + ['occurrenceId' => $term['uid'], 'startsAt' => self::iso($term['start'], $term['allDay']),
                        'endsAt' => $term['end'] === null ? null : self::iso($term['end'], $term['allDay']), 'allDay' => $term['allDay']];
                }
            }
            $termCount += $size;
            $locations = $kind === 'event' ? $record['occurrences'] : $record['locations'];
            foreach ($locations as $location) {
                if ($location['coordinates'] !== null && ++$featureCount > $offset && $featureCount <= $max && $map) {
                    $common ??= self::overlayLink($record, $index);
                    $prefix = match ($kind) { 'event' => 'eventOccurrence', 'organization' => 'organizationPlace', default => 'place' };
                    $features[] = $common + ['featureId' => $prefix . ':' . $location['uid']] + $location['coordinates'];
                }
            }
        }
        $items = $offset === 0
            ? self::cards(array_slice($records, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE), $query['filters'], $images)
            : [];
        return ['version' => 1, 'query' => $query['state'], 'today' => $query['today'],
            'totals' => ['items' => $count, 'locations' => $featureCount, 'occurrences' => $termCount] + $totals,
            'facets' => $facets, 'items' => $items,
            'limited' => ['map' => $map && $featureCount > $max, 'calendar' => $calendar && $termCount > $max],
            'mapFeatures' => $features, 'calendarOccurrences' => $terms,
            'overlayOffset' => $offset,
            'overlayNext' => ['map' => $map && $featureCount > $max ? $max : null,
                'calendar' => $calendar && $termCount > $max ? $max : null],
            'pagination' => ['page' => $page, 'pages' => $pages, 'pageSize' => self::PAGE_SIZE]];
    }

    private static function overlayLink(array $record, int $index): array
    {
        return ['itemId' => $record['id'], 'title' => $record['title'], 'url' => $record['url'], 'type' => $record['kind'],
            'page' => intdiv($index, self::PAGE_SIZE) + 1];
    }

    private static function addFacets(array &$facets, array $record, array $facetMatches): void
    {
        foreach (array_keys($facets) as $key) {
            $values = [];
            foreach ($record[$key] as $assigned) {
                foreach ($facetMatches[$key][$assigned] ?? [$assigned] as $value) {
                    $values[$value] = true;
                }
            }
            foreach (array_keys($values) as $value) {
                $facets[$key][$value] = ($facets[$key][$value] ?? 0) + 1;
            }
        }
    }

    private static function cards(array $records, array $filters, ?callable $images): array
    {
        $thumbnails = $images === null ? [] : $images($records);
        $items = [];
        foreach ($records as $record) {
            $kind = $record['kind'];
            $dates = array_map(static fn(array $term): string => self::iso($term['start'], $term['allDay']), $record['occurrences']);
            sort($dates);
            $picture = $thumbnails[$record['id']] ?? [];
            $item = ['id' => $record['id'], 'title' => $record['title'], 'type' => $kind,
                'image' => $picture['src'] ?? null,
                'label' => SearchQuery::LABELS[$kind], 'url' => $record['url'], 'summary' => $record['summary'],
                'nextOccurrence' => ($filters['range'] ?? '') === 'archive' ? (end($dates) ?: null) : ($dates[0] ?? null),
                'district' => implode(', ', array_intersect_key(PortalScope::DISTRICTS, array_flip($record['districts'])))];
            if ($picture !== []) {
                $item['imageVariants'] = array_intersect_key($picture, array_flip(['srcset', 'sizes', 'width', 'height']));
            }
            $items[] = $item;
        }
        return $items;
    }

    private function cardImages(array $records): array
    {
        $ids = $images = [];
        foreach ($records as $record) {
            if ($record['kind'] !== 'page') {
                $ids[$record['kind']][] = $record['uid'];
            }
        }
        foreach ($ids as $kind => $uids) {
            foreach ($this->catalog->recordsByIds($kind, $uids) as $record) {
                $images[$kind . ':' . $record->getUid()] = $this->publicImages->image($record->getMainImage(), 'thumb');
            }
        }
        return $images;
    }

    private static function iso(int $timestamp, bool $allDay): string
    {
        return EventTime::berlin(new \DateTimeImmutable('@' . $timestamp))->format($allDay ? 'Y-m-d' : DATE_ATOM);
    }
}
