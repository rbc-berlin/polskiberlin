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

namespace Rbc\Polskiberlin\Backend;

use Rbc\Polskiberlin\Domain\Event\EventTime;

final class BerlinDatetimeFields
{
    public static function normalize(array $fields, array $current, string $field, bool $dateOnly = false): array
    {
        $dateKey = $field . '_pb_date';
        $timeKey = $field . '_pb_time';
        $foldKey = $field . '_pb_fold';
        if (!array_key_exists($dateKey, $fields)) {
            return $fields;
        }

        $date = $fields[$dateKey];
        $time = $fields[$timeKey] ?? '';
        $fold = $fields[$foldKey] ?? '';
        unset($fields[$dateKey], $fields[$timeKey], $fields[$foldKey]);
        if ($date === '' || $date === null) {
            $fields[$field] = null;
            return $fields;
        }
        if (!is_string($date) || !preg_match('/^(\d{4}-\d{2}-\d{2})(?:T\d{2}:\d{2}(?::\d{2})?)?$/D', $date, $calendar)) {
            throw new \DomainException('Wybierz prawidłową datę w kalendarzu.');
        }
        if ($dateOnly) {
            $midnight = EventTime::parse($calendar[1] . ' 00:00');
            $fields[$field] = $field === 'ends_at' ? EventTime::filterEnd($midnight, null) : $midnight;
            return $fields;
        }
        if (!is_string($time) || !preg_match('/^(?:\d{4}-\d{2}-\d{2}T)?(\d{2}:\d{2})(?::\d{2})?$/D', $time, $clock)) {
            throw new \DomainException('Wybierz prawidłową godzinę i minutę.');
        }
        if (!in_array($fold, ['', 'earlier', 'later'], true)) {
            throw new \DomainException('Wybierz wystąpienie powtarzającej się godziny.');
        }

        $wallMinute = $calendar[1] . ' ' . $clock[1];
        $previous = $current[$field] ?? null;
        if ($previous !== null && (int)$previous !== 0) {
            $local = EventTime::berlin(new \DateTimeImmutable('@' . (int)$previous));
            if ($local->format('Y-m-d H:i') === $wallMinute && EventTime::occurrenceChoice($local) === $fold) {
                // Picker wyświetla minuty. Ponowny zapis formularza nie zmienia starych sekund.
                $fields[$field] = (int)$previous;
                return $fields;
            }
        }

        $fields[$field] = EventTime::parse($wallMinute, $fold);
        return $fields;
    }
}
