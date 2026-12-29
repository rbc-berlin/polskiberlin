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

use Rbc\Polskiberlin\Domain\Event\EventTime;

final readonly class SearchDocument
{
    public const INDEX_TYPES = [
        'event' => 'polskiberlin_event',
        'organization' => 'polskiberlin_organization',
        'place' => 'polskiberlin_place',
        'page' => 'polskiberlin_page',
    ];

    public function __construct(
        public string $kind,
        public int $uid,
        public int $sourcePid,
        public int $targetPid,
        public string $url,
        public string $title,
        public string $summary,
        public string $body,
        public string $aliases,
        public array $topics,
        public array $districts,
        public array $occurrences = [],
        public array $locations = [],
        public array $attributes = [],
    ) {}

    public function matchingOccurrences(array $filters, int $now): array
    {
        $archive = ($filters['range'] ?? '') === 'archive';
        return array_values(array_filter($this->occurrences, static function (array $term) use ($filters, $now, $archive): bool {
            $end = EventTime::filterEnd($term['start'], $term['end']);
            return (($filters['range'] ?? '') === 'all' || ($archive ? $end <= $now : $end > $now))
                && (!isset($filters['date']) || ($term['start'] < $filters['date'][1] && $end > $filters['date'][0]))
                && (!isset($filters['district']) || $term['district'] === $filters['district'])
                && (!isset($filters['bbox']) || self::inBounds($term['coordinates'], $filters['bbox']));
        }));
    }

    public static function inBounds(?array $point, array $bounds): bool
    {
        return $point !== null && $point['longitude'] >= $bounds[0] && $point['longitude'] <= $bounds[2]
            && $point['latitude'] >= $bounds[1] && $point['latitude'] <= $bounds[3];
    }

    public function key(): string
    {
        return $this->kind . ':' . $this->uid;
    }

    public function signature(): string
    {
        return md5(serialize([
            $this->uid, $this->sourcePid, $this->targetPid, $this->url, $this->title, $this->summary,
            $this->body, $this->aliases, $this->topics, $this->districts, $this->occurrences, $this->locations,
        ]));
    }
}

