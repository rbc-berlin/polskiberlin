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

namespace Rbc\Polskiberlin\Domain\Event;

final class EventTime
{
    public const ZONE = 'Europe/Berlin';

    public static function berlin(\DateTimeInterface $value): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($value)->setTimezone(new \DateTimeZone(self::ZONE));
    }

    public static function midnight(int $stamp): int
    {
        return self::berlin(new \DateTimeImmutable('@' . $stamp))->setTime(0, 0)->getTimestamp();
    }

    /** Granica wyłączna tylko do filtrowania. Doba w Berlinie może mieć 23 lub 25 godzin. */
    public static function filterEnd(int $start, ?int $end): int
    {
        return $end ?? self::berlin(new \DateTimeImmutable('@' . $start))->modify('tomorrow')->getTimestamp();
    }

    public static function parse(mixed $value, string $fold = ''): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->getTimestamp();
        }
        if (is_int($value) || (is_string($value) && preg_match('/^-?\d{1,12}$/D', $value))) {
            return (int)$value;
        }
        if (!is_string($value) || !preg_match(
            '/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})(:\d{2})?(?: ?(Z|[+-](?:0\d|1[0-4]):[0-5]\d))?$/D',
            trim($value), $parts
        )) {
            throw new \DomainException('Wpisz datę i godzinę w formacie RRRR-MM-DD GG:MM.');
        }

        $wallTime = $parts[1] . ' ' . $parts[2] . (($parts[3] ?? '') ?: ':00');
        $offset = $parts[4] ?? '';
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:sP', $wallTime . ($offset ?: '+00:00'));
        if ($date === false || $date->format('Y-m-d H:i:s') !== $wallTime) {
            throw new \DomainException('Wpisz istniejącą datę i prawidłową godzinę.');
        }
        if ($offset !== '') {
            if ($offset !== 'Z' && self::berlin($date)->format('Y-m-d H:i:sP') !== $wallTime . $offset) {
                throw new \DomainException('Podaj przesunięcie UTC zgodne z czasem w Berlinie w tej dacie.');
            }
            return $date->getTimestamp();
        }

        $candidates = self::wallTimeCandidates($date);
        if (count($candidates) === 2 && in_array($fold, ['earlier', 'later'], true)) {
            return $fold === 'earlier' ? $candidates[0] : $candidates[1];
        }
        if (count($candidates) !== 1) {
            throw new \DomainException($candidates === []
                ? 'Ta godzina nie istnieje w Berlinie w dniu zmiany czasu. Wybierz inną godzinę.'
                : 'Ta godzina występuje dwukrotnie. Wybierz pierwsze lub drugie wystąpienie.');
        }

        return $candidates[0];
    }

    public static function occurrenceChoice(\DateTimeInterface $value): string
    {
        $local = self::berlin($value);
        $wallAsUtc = new \DateTimeImmutable($local->format('Y-m-d H:i:s'), new \DateTimeZone('UTC'));
        $candidates = self::wallTimeCandidates($wallAsUtc);
        if (count($candidates) !== 2) {
            return '';
        }
        return $local->getTimestamp() === $candidates[0] ? 'earlier' : 'later';
    }

    /** @return list<int> */
    private static function wallTimeCandidates(\DateTimeImmutable $wallAsUtc): array
    {
        $zone = new \DateTimeZone(self::ZONE);
        $epoch = $wallAsUtc->getTimestamp();
        $wallTime = $wallAsUtc->format('Y-m-d H:i:s');
        $candidates = [];
        foreach ($zone->getTransitions($epoch - 86400, $epoch + 86400) as $transition) {
            $candidate = $epoch - $transition['offset'];
            if (self::berlin(new \DateTimeImmutable('@' . $candidate))->format('Y-m-d H:i:s') === $wallTime) {
                $candidates[$candidate] = true;
            }
        }
        $timestamps = array_keys($candidates);
        sort($timestamps);
        return $timestamps;
    }

    public static function isMidnight(int $timestamp): bool
    {
        return self::berlin(new \DateTimeImmutable('@' . $timestamp))->format('H:i:s') === '00:00:00';
    }
}
