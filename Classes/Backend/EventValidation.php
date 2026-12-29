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

final readonly class EventValidation
{
    public const MODES = ['catalog' => 'Miejsce z katalogu polski.berlin', 'custom' => 'Lokalizacja niestandardowa'];
    public const TERM_MODES = ['inherit' => 'Dziedzicz lokalizację wydarzenia'] + self::MODES;
    public const FORMATS = ['' => 'Wybierz format', 'onsite' => 'Stacjonarny', 'online' => 'Online', 'hybrid' => 'Hybrydowy'];
    public const LOCATION_STATUSES = ['' => 'Wybierz status', 'known' => 'Znana', 'tba' => 'Do ustalenia', 'undisclosed' => 'Nieujawniona'];
    public const PRICES = ['unknown' => 'Nieustalona', 'free' => 'Bezpłatne', 'paid' => 'Płatne', 'donation' => 'Dobrowolna wpłata'];
    public const STATUSES = ['scheduled' => 'Zaplanowane', 'cancelled' => 'Odwołane', 'postponed' => 'Przełożone'];

    public function __construct(private CatalogValidation $common) {}

    public function normalizeEvent(array $fields, array $previous): array
    {
        $fields = $this->normalizeLocation($fields, $previous, false);
        $fields = $this->normalizeStatus($fields, $previous, 'cancellation_status');
        if (array_key_exists('price_currency', $fields)) {
            $fields['price_currency'] = strtoupper(trim((string)$fields['price_currency']));
        }
        if (array_key_exists('price_amount', $fields)) {
            $amount = str_replace(',', '.', trim((string)$fields['price_amount']));
            $fields['price_amount'] = $amount === '' ? null : $amount;
        }
        if ((array_key_exists('price_amount', $fields) || array_key_exists('price_policy', $fields))
            && ($fields['price_policy'] ?? $previous['price_policy'] ?? 'unknown') !== 'paid') {
            $fields['price_amount'] = null;
        }
        foreach (['age_min', 'age_max'] as $field) {
            if (($fields[$field] ?? null) === '') {
                $fields[$field] = null;
            }
        }

        return $fields;
    }

    public function normalizeOccurrence(array $fields, array $previous): array
    {
        $fields = $this->normalizeLocation($fields, $previous, true);
        $fields = $this->normalizeStatus($fields, $previous, 'occurrence_status');
        $allDay = (bool)($fields['is_all_day'] ?? $previous['is_all_day'] ?? false);
        foreach (['starts_at', 'ends_at'] as $field) {
            $fields = BerlinDatetimeFields::normalize($fields, $previous, $field, $allDay);
            if (array_key_exists($field, $fields)) {
                $value = $fields[$field];
                if ($allDay && is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', trim($value))) {
                    $value = trim($value) . ' 00:00';
                }
                $fields[$field] = EventTime::parse($value);
            }
        }

        return $fields;
    }

    private function normalizeLocation(array $fields, array $previous, bool $term): array
    {
        // Starsze importy przekazują samo place_override.
        if ($term && !isset($fields['location_mode']) && array_key_exists('place_override', $fields)) {
            $fields['location_mode'] = empty($fields['place_override']) ? 'inherit' : 'catalog';
        }
        $mode = $fields['location_mode'] ?? $previous['location_mode'] ?? ($term ? 'inherit' : 'catalog');
        $this->common->checkOption((string)$mode, $term ? self::TERM_MODES : self::MODES, 'rodzaj lokalizacji');
        if ($term && $mode === 'inherit' && (!empty($previous['place_override']) || !empty($fields['place_override']))) {
            $fields['place_override'] = 0;
        }
        foreach (['latitude', 'longitude'] as $key) {
            if (array_key_exists($key, $fields)) {
                $value = trim((string)$fields[$key]);
                $fields[$key] = $value === '' ? null : $value;
            }
        }
        $row = array_replace($previous, $fields);
        $this->common->checkLocation($row, $previous, false);
        if (($row['address_visibility'] ?? '') === 'approximate' && ($row['geo_precision'] ?? '') === 'exact') {
            throw new \DomainException('Przybliżony adres nie może mieć dokładnej pinezki.');
        }
        return $fields;
    }

    private function normalizeStatus(array $fields, array $previous, string $field): array
    {
        $status = (string)($fields[$field] ?? $previous[$field] ?? 'scheduled');
        $this->common->checkOption($status, self::STATUSES, 'status');
        if ($status === 'cancelled') {
            if (($previous[$field] ?? '') === 'cancelled' && isset($fields['hidden']) && (int)$fields['hidden'] === 0) {
                throw new \DomainException('Aby opublikować odwołany rekord, najpierw zmień jego status.');
            }
            $fields['hidden'] = 1;
        }

        return $fields;
    }

    public function checkEvent(array $row): void
    {
        $published = (int)$row['hidden'] === 0;
        $this->common->checkPublicationFields($row, 'title');
        $format = (string)($row['format'] ?? '');
        $location = (string)($row['location_status'] ?? '');
        $this->common->checkOption($format, self::FORMATS, 'format wydarzenia');
        $this->common->checkOption($location, self::LOCATION_STATUSES, 'status lokalizacji');
        if ($published && ($format === '' || $location === '')) {
            throw new \DomainException('Przed publikacją wybierz format i status lokalizacji.');
        }
        $this->common->checkOption((string)($row['price_policy'] ?? 'unknown'), self::PRICES, 'odpłatność');
        $currency = (string)($row['price_currency'] ?? 'EUR');
        $currencies = (new \ResourceBundle('en', 'ICUDATA-curr'))->get('Currencies');
        if (!preg_match('/^[A-Z]{3}$/D', $currency) || $currencies?->get($currency) === null) {
            throw new \DomainException('Podaj prawidłowy kod waluty (np. EUR).');
        }
        $amount = (string)($row['price_amount'] ?? '');
        if ($amount !== '' && !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $amount)) {
            throw new \DomainException('Podaj nieujemną kwotę z maksymalnie dwoma miejscami po przecinku.');
        }
        $ages = [];
        foreach (['age_min', 'age_max'] as $field) {
            $age = (string)($row[$field] ?? '');
            if ($age !== '' && (!preg_match('/^\d{1,3}$/D', $age) || (int)$age > 120)) {
                throw new \DomainException('Podaj wiek od 0 do 120 lat albo pozostaw pole puste.');
            }
            $ages[$field] = $age === '' ? null : (int)$age;
        }
        if ($ages['age_min'] !== null && $ages['age_max'] !== null && $ages['age_min'] > $ages['age_max']) {
            throw new \DomainException('Maksymalny wiek musi być co najmniej równy minimalnemu.');
        }
        $this->common->checkUrl($row['online_url'] ?? '', 'link do udziału online');
        $this->common->checkUrl($row['external_url'] ?? '', 'oficjalna strona wydarzenia');
        $this->common->checkLanguages($row['event_languages'] ?? '');
    }

    public function checkOccurrence(array $row): void
    {
        $start = $row['starts_at'] ?? null;
        $end = $row['ends_at'] ?? null;
        if ($start === null) {
            throw new \DomainException('Uzupełnij początek terminu.');
        }
        if ($end !== null && (int)$end <= (int)$start) {
            throw new \DomainException('Koniec terminu musi być późniejszy od początku.');
        }
        if (!empty($row['is_all_day'])
            && (($start !== null && !EventTime::isMidnight((int)$start))
                || ($end !== null && !EventTime::isMidnight((int)$end)))) {
            throw new \DomainException('Termin całodniowy zaczyna się o 00:00 i kończy o 00:00 dnia następującego po wydarzeniu.');
        }
        $this->common->checkUrl($row['online_url_override'] ?? '', 'link do udziału w tym terminie');
    }

    public function checkSchedule(array $event, array $occurrences, bool $mayKeepPostponedDetail): void
    {
        if ((int)$event['hidden'] !== 0) {
            return;
        }
        $status = $event['cancellation_status'] ?? 'scheduled';
        if ($status === 'postponed' && $mayKeepPostponedDetail) {
            return;
        }
        $hasActive = false;
        foreach ($occurrences as $row) {
            if (!empty($row['hidden']) || ($row['occurrence_status'] ?? 'scheduled') !== 'scheduled') {
                continue;
            }
            $this->checkOccurrence($row);
            if (in_array($event['format'], ['onsite', 'hybrid'], true) && $event['location_status'] === 'known') {
                $mode = $row['location_mode'] ?? (empty($row['place_override']) ? 'inherit' : 'catalog');
                $source = $mode === 'inherit' ? $event : $row;
                $sourceMode = $mode === 'inherit' ? ($event['location_mode'] ?? 'catalog') : $mode;
                if ($sourceMode === 'custom') {
                    if (trim(($source['location_name'] ?? '') . ($source['street'] ?? '') . ($source['access_note'] ?? '')) === ''
                        && !isset($source['latitude'], $source['longitude'])) {
                        throw new \DomainException('Podaj nazwę, ulicę, opis miejsca spotkania lub współrzędne.');
                    }
                } elseif ($sourceMode !== 'catalog' || empty($source[$mode === 'inherit' ? 'default_place' : 'place_override'])) {
                    throw new \DomainException('Wskaż miejsce każdego aktywnego terminu lub jedno miejsce domyślne.');
                }
            }
            $hasActive = true;
        }
        if (!$hasActive || $status !== 'scheduled') {
            throw new \DomainException('Publiczne wydarzenie zaplanowane wymaga widocznego terminu ze statusem „Zaplanowane”. Dodaj lub wznów termin w tym samym zapisie albo zapisz wydarzenie jako ukryty szkic.');
        }
    }
}
