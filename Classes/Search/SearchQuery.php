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

final class SearchQuery
{
    public const VIEWS = ['/szukaj' => 'search', '/mapa' => 'map', '/kalendarz' => 'calendar'];
    public const FIELDS = ['q', 'kinds', 'district', 'topic', 'categoryType', 'audience', 'format', 'price', 'access', 'sort',
        'range', 'from', 'to', 'bbox', 'p', 'view', 'anchor', 'panel'];
    public const LABELS = ['event' => 'Wydarzenia', 'organization' => 'Organizacje', 'place' => 'Miejsca', 'page' => 'Strony'];

    public static function parse(array $raw, string $mode): array
    {
        // Starsi klienci API używali nazwy zastrzeżonej przez routing TYPO3.
        if (array_key_exists('type', $raw)) {
            $raw['categoryType'] ??= $raw['type'];
            unset($raw['type']);
        }
        $state = [];
        foreach ($raw as $key => $value) {
            if (!in_array($key, self::FIELDS, true) || !is_scalar($value) || mb_strlen((string)$value) > 120) {
                throw new \DomainException('Nieprawidłowy parametr wyszukiwania.');
            }
            if (trim((string)$value) !== '') {
                $state[$key] = trim((string)$value);
            }
        }
        $filters = [];
        foreach (['district' => array_keys(PortalScope::DISTRICTS), 'range' => ['upcoming', 'archive', 'all'],
            'format' => ['onsite', 'online', 'hybrid'], 'price' => ['free', 'paid', 'donation'], 'access' => ['yes', 'partial', 'no'],
            'sort' => ['auto', 'name', 'featured'], 'view' => ['month', 'day', 'year'], 'panel' => ['list', 'map', 'calendar'],
        ] as $key => $allowed) {
            if (isset($state[$key])) {
                if (!in_array($state[$key], $allowed, true)) {
                    throw new \DomainException('Nieznana wartość filtra.');
                }
                $filters[$key] = $state[$key];
            }
        }
        foreach (['categoryType', 'topic', 'audience', 'p'] as $key) {
            if (isset($state[$key])) {
                if (!preg_match('/^[1-9]\d{0,8}$/D', $state[$key])) {
                    throw new \DomainException('Nieprawidłowy numer strony lub kategorii.');
                }
                $filters[$key === 'categoryType' ? 'type' : $key] = (int)$state[$key];
            }
        }
        if (isset($state['panel']) && ($mode === 'map' && $state['panel'] === 'calendar' || $mode === 'calendar' && $state['panel'] === 'map')) {
            throw new \DomainException('Ta zakładka jest niedostępna w tym widoku.');
        }
        $filters['topics'] = isset($filters['topic']) ? [$filters['topic']] : [];
        $allowed = array_keys(self::LABELS);
        $kinds = isset($state['kinds']) ? explode(',', $state['kinds']) : $allowed;
        if (array_diff($kinds, $allowed)) {
            throw new \DomainException('Nieznany rodzaj wyniku.');
        }
        $filters['kinds'] = array_values(array_intersect($allowed, $kinds));
        if ($mode === 'map') {
            $filters['kinds'] = array_values(array_diff($filters['kinds'], ['page']));
        }

        $zone = new \DateTimeZone(EventTime::ZONE);
        $today = new \DateTimeImmutable('today', $zone);
        $anchor = isset($state['anchor']) ? self::day($state['anchor'], $zone) : $today;
        if ($mode === 'calendar') {
            $start = match ($state['view'] ?? 'month') {
                'year' => $anchor->setDate((int)$anchor->format('Y'), 1, 1),
                'day' => $anchor,
                default => $anchor->modify('first day of this month'),
            };
            $end = $start->modify(match ($state['view'] ?? 'month') {
                'year' => '+1 year', 'day' => '+1 day', default => '+1 month',
            });
            $filters['range'] = 'all';
        } elseif ($mode === 'month') {
            $start = $anchor->modify('first day of this month');
            $end = $start->modify('+1 month');
        } elseif (isset($state['from']) || isset($state['to'])) {
            $start = self::day($state['from'] ?? $state['to'], $zone);
            $end = self::day($state['to'] ?? $state['from'], $zone)->modify('+1 day');
            if ($end <= $start || $start->diff($end)->days > 366) {
                throw new \DomainException('Wybierz zakres od 1 do 366 dni.');
            }
        }
        if (isset($start, $end)) {
            $filters['date'] = [$start->getTimestamp(), $end->getTimestamp()];
            if ($mode === 'month') {
                $filters['kinds'] = array_values(array_intersect($filters['kinds'], ['event']));
            } else {
                $filters['kinds'] = ['event'];
                $state['kinds'] = 'event';
            }
        }
        if (isset($state['bbox'])) {
            $box = explode(',', $state['bbox']);
            if (count($box) !== 4 || count(array_filter($box, 'is_numeric')) !== 4) {
                throw new \DomainException('Nieprawidłowy obszar mapy.');
            }
            [$w, $s, $e, $n] = array_map('floatval', $box);
            if ($w < -180 || $e > 180 || $s < -90 || $n > 90 || $w >= $e || $s >= $n) {
                throw new \DomainException('Nieprawidłowe granice mapy.');
            }
            $filters['bbox'] = [$w, $s, $e, $n];
        }
        return ['state' => $state, 'filters' => $filters, 'today' => $today->format('Y-m-d')];
    }

    private static function day(string $value, \DateTimeZone $zone): \DateTimeImmutable
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone);
        if (!$day || $day->format('Y-m-d') !== $value || $value < '1900-01-01' || $value > '2199-12-31') {
            throw new \DomainException('Podaj prawidłową datę.');
        }
        return $day;
    }
}
