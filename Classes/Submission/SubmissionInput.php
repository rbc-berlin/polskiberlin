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

namespace Rbc\Polskiberlin\Submission;

use Rbc\Polskiberlin\Backend\CatalogValidation;
use Rbc\Polskiberlin\Backend\PortalScope;
use Rbc\Polskiberlin\Domain\Event\EventTime;
use Rbc\Polskiberlin\Domain\Model\ContentSubmission;

final class SubmissionInput
{
    public static function returnContext(mixed $intent): ?array
    {
        if (!is_string($intent) || !preg_match('/^submit:(event|organization|place):(create|correction):(0|[1-9][0-9]{0,8})$/D', $intent, $parts)) {
            return null;
        }
        return ['kind' => $parts[1], 'action' => $parts[2]] + ($parts[2] === 'correction' && $parts[3] !== '0' ? ['target' => (int)$parts[3]] : []);
    }

    public static function field(array $input, string $key, string $label, int $max, bool $required = false): string
    {
        $value = $input[$key] ?? '';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $max
            || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $value)) {
            throw new \DomainException('Sprawdź pole „' . $label . '” (maks. ' . $max . ' znaków).');
        }
        $value = trim($value);
        if ($required && $value === '') {
            throw new \DomainException('Uzupełnij pole „' . $label . '”.');
        }
        return $value;
    }

    public static function email(array $input, string $key, string $label, bool $required = true): string
    {
        $value = self::field($input, $key, $label, 254, $required);
        if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw new \DomainException('Podaj poprawny adres w polu „' . $label . '”.');
        }
        return $value;
    }

    private static function url(array $in, string $key, string $label, bool $required = false): string
    {
        $url = self::field($in, $key, $label, 2000, $required);
        if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL)
            || !in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true) || parse_url($url, PHP_URL_USER) !== null)) {
            throw new \DomainException('W polu „' . $label . '” podaj pełny adres http lub https.');
        }
        return $url;
    }

    public static function parse(array $in, CatalogValidation $validation): array
    {
        $kind = self::field($in, 'kind', 'Rodzaj wpisu', 16, true);
        $action = self::field($in, 'action', 'Rodzaj zgłoszenia', 16, true);
        if (!isset(ContentSubmission::TYPES[$kind], ContentSubmission::ACTIONS[$action])) {
            throw new \DomainException('Wybierz rodzaj zgłoszenia i wpisu.');
        }
        $email = self::email($in, 'email', 'Prywatny e-mail');
        $id = self::field($in, 'target', 'Numer wpisu', 10);
        $target = (int)$id;
        if ($action === 'correction' ? !preg_match('/^[1-9][0-9]{0,8}$/D', $id) : $id !== '') {
            throw new \DomainException('Wybierz wpis do korekty. Nowe zgłoszenie nie ma numeru istniejącego wpisu.');
        }
        $data = ['description' => self::field($in, 'description', $action === 'correction' ? 'Opis zmiany' : 'Opis', 6000, true)];
        if ($action === 'create') {
            $data['name'] = self::field($in, 'name', 'Tytuł lub nazwa', 200, true);
            $data['website_url'] = self::url($in, 'website_url', 'Strona WWW');
            if ($kind === 'event') {
                $format = self::field($in, 'format', 'Format', 10);
                if (!in_array($format, ['onsite', 'online', 'hybrid'], true)) {
                    throw new \DomainException('Wybierz format wydarzenia.');
                }
                $physical = $format !== 'online';
                $note = $physical ? self::field($in, 'location', 'Miejsce', 500) : '';
                $venue = $physical ? self::venue($in['venue'] ?? [], $note, $validation) : [];
                $terms = self::terms($in['terms'] ?? null, $physical, $validation);
                if ($physical && !$venue && count(array_filter(array_column($terms, 'venue'))) < count($terms)) {
                    throw new \DomainException('Opisz miejsce wydarzenia lub wskaż lokalizację dla każdego terminu.');
                }
                $data += [
                    'format' => $format, 'organizer' => self::field($in, 'organizer', 'Organizator', 255, true),
                    'location' => $note, 'venue' => $venue,
                    'online_url' => self::url($in, 'online_url', 'Link online', $format !== 'onsite'),
                    'terms' => $terms,
                    'price' => self::field($in, 'price', 'Cena', 250),
                    'topic' => self::field($in, 'topic', 'Tematyka', 250),
                    'audience' => self::field($in, 'audience', 'Dla kogo', 250),
                ];
            } else {
                $data['type_hint'] = self::field($in, 'type_hint', 'Typ', 200);
                if ($kind === 'place') {
                    $data['location'] = self::field($in, 'location', 'Wskazówki lokalizacyjne', 500, true);
                    $data['street'] = self::field($in, 'street', 'Ulica', 200);
                    $data['accessibility_note'] = self::field($in, 'accessibility_note', 'Dostępność', 1000);
                } else {
                    $districts = $in['districts'] ?? [];
                    if (!is_array($districts) || count($districts) > 12) {
                        throw new \DomainException('Sprawdź wybrane dzielnice.');
                    }
                    foreach ($districts as $code) {
                        if (!is_string($code) || !isset(PortalScope::DISTRICTS[$code])) {
                            throw new \DomainException('Wybierz dzielnicę Berlina z listy.');
                        }
                    }
                    $data['activity_districts'] = array_values(array_unique($districts));
                    $data['public_email'] = self::email($in, 'public_email', 'Publiczny e-mail organizacji', false);
                    $data['public_phone'] = self::field($in, 'public_phone', 'Publiczny telefon', 50);
                }
            }
        }
        return ['submission_type' => $kind, 'action' => $action, 'target_uid' => $target,
            'contact_email' => $email, 'contact_name' => self::field($in, 'contact_name', 'Imię', 120), 'payload' => $data];
    }

    /** Tylko dane adresowe. O jawności i rodzaju pinezki decyduje redakcja. */
    private static function venue(mixed $input, string $note, CatalogValidation $validation): array
    {
        if (!is_array($input)) {
            throw new \DomainException('Sprawdź dane miejsca spotkania.');
        }
        $venue = ['access_note' => $note];
        foreach (['location_name' => 255, 'street' => 255, 'house_number' => 32, 'postal_code' => 32,
            'city' => 255, 'country_code' => 2, 'district' => 32, 'latitude' => 12, 'longitude' => 12] as $key => $limit) {
            $venue[$key] = self::field($input, $key, 'Lokalizacja', $limit);
        }
        $venue['city'] = $venue['city'] ?: 'Berlin';
        $venue['country_code'] = strtoupper($venue['country_code'] ?: 'DE');
        $validation->checkLocation($venue, [], false);
        if ($note === '' && $venue['location_name'] === '' && $venue['street'] === '' && $venue['latitude'] === '') {
            if ($venue['district'] !== '' || $venue['postal_code'] !== '' || $venue['house_number'] !== ''
                || $venue['city'] !== 'Berlin' || $venue['country_code'] !== 'DE') {
                throw new \DomainException('Uzupełnij opis, nazwę, ulicę lub współrzędne miejsca.');
            }
            return [];
        }
        return $venue;
    }

    private static function terms(mixed $rows, bool $physical, CatalogValidation $validation): array
    {
        if (!is_array($rows) || !$rows || count($rows) > 50) {
            throw new \DomainException('Podaj od 1 do 50 terminów wydarzenia.');
        }
        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new \DomainException('Sprawdź dane terminu.');
            }
            $allDay = ($row['all_day'] ?? '') === '1';
            $end = null;
            foreach (['start', 'end'] as $side) {
                if ($side === 'end' && ($row['end_date'] ?? '') === '' && ($allDay || ($row['end_time'] ?? '') === '')) {
                    continue;
                }
                $day = self::field($row, $side . '_date', 'Data terminu', 10, true);
                $clock = $allDay ? '00:00' : self::field($row, $side . '_time', 'Godzina terminu', 5, true);
                $stamp = EventTime::parse($day . ' ' . $clock, self::field($row, $side . '_fold', 'Wystąpienie godziny', 7));
                if ($side === 'start') {
                    $start = $stamp;
                } else {
                    $end = $allDay ? EventTime::filterEnd($stamp, null) : $stamp;
                }
            }
            if ($end !== null && $end <= $start) {
                throw new \DomainException('Koniec terminu musi przypadać po początku.');
            }
            $venue = $physical && ($row['own_venue'] ?? '') === '1'
                ? self::venue($row['venue'] ?? [], self::field($row, 'location', 'Miejsce terminu', 500), $validation)
                : [];
            if ($physical && ($row['own_venue'] ?? '') === '1' && !$venue) {
                throw new \DomainException('Uzupełnij indywidualną lokalizację terminu.');
            }
            $result[] = ['starts_at' => $start, 'ends_at' => $end, 'all_day' => (int)$allDay, 'venue' => $venue];
        }
        return $result;
    }
}
