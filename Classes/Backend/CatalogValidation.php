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

use Rbc\Polskiberlin\Domain\Location\PlaceLocation;
use TYPO3\CMS\Core\Country\CountryProvider;

final readonly class CatalogValidation
{
    public function __construct(private CountryProvider $countries) {}

    public function checkParent(string $table, array $record, array $previous): void
    {
        $published = (int)$record['hidden'] === 0;
        $this->checkPublicationFields($record);

        $this->checkUrl($record['website_url'] ?? '', 'strona WWW');
        $email = trim((string)($record['public_email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \DomainException('Podaj prawidłowy publiczny adres e-mail.');
        }
        $phone = trim((string)($record['public_phone'] ?? ''));
        if ($phone !== '' && (!preg_match('/^\+?[\d(). \/-]+(?:(?:\s*(?:ext\.?|wew\.?|x)\s*|;ext=)\d{1,10})?$/Di', $phone)
            || !preg_match('/\d(?:[^\d]*\d){2}/', $phone)
        )) {
            throw new \DomainException('Podaj prawidłowy publiczny numer telefonu.');
        }

        if ($table === CatalogTca::PLACE) {
            $this->checkPlace($record, $previous, $published);
        } else {
            $this->checkOrganization($record);
        }
    }

    public function checkPublicationFields(array $record, string $name = 'name'): void
    {
        $label = $name === 'title' ? 'tytuł' : 'nazwę';
        if ((int)$record['hidden'] === 0 && (trim((string)($record[$name] ?? '')) === ''
            || trim((string)($record['summary'] ?? '')) === ''
            || preg_match('/[^\p{Z}\p{C}\s]/u', html_entity_decode(strip_tags((string)($record['description'] ?? '')), ENT_QUOTES | ENT_HTML5)) !== 1
        )) {
            throw new \DomainException('Uzupełnij ' . $label . ', krótki opis i opis przed publikacją.');
        }
        if ((int)($record['endtime'] ?? 0) !== 0 && (int)$record['endtime'] <= (int)($record['starttime'] ?? 0)) {
            throw new \DomainException('Koniec widoczności musi być późniejszy od jej początku.');
        }
    }

    public function checkSocialLink(array $record): void
    {
        $this->checkOption((string)($record['platform'] ?? 'other'), CatalogTca::PLATFORMS, 'platformę społecznościową');
        $this->checkUrl($record['url'] ?? '', 'adres profilu społecznościowego', true);
        $label = (string)($record['label'] ?? '');
        if (mb_strlen($label) > 255 || preg_match('/[\p{Cc}<>]/u', $label)) {
            throw new \DomainException('Etykieta linku musi być krótkim tekstem bez znaczników.');
        }
    }

    public function checkOption(string $value, array $options, string $label): void
    {
        if (!array_key_exists($value, $options)) {
            throw new \DomainException('Wybierz prawidłową wartość dla pola: ' . $label . '.');
        }
    }

    public function checkLocation(array $row, array $previous, bool $published): void
    {
        $city = trim((string)($row['city'] ?? 'Berlin'));
        $country = (string)($row['country_code'] ?? 'DE');
        $this->checkCountry($country);
        if ($published && ($city === '' || $country === '')) {
            throw new \DomainException('Uzupełnij miejscowość i kraj przed publikacją miejsca.');
        }

        $district = (string)($row['district'] ?? '');
        if ($district !== '' && (!isset(PortalScope::DISTRICTS[$district]) || strcasecmp($city, 'Berlin') !== 0 || $country !== 'DE')) {
            throw new \DomainException('Dzielnicę administracyjną można wskazać wyłącznie dla miejsca w Berlinie.');
        }

        $visibility = (string)($row['address_visibility'] ?? 'hidden');
        $precision = (string)($row['geo_precision'] ?? 'unknown');
        $this->checkOption($visibility, CatalogTca::ADDRESS_VISIBILITY, 'widoczność adresu');
        $this->checkOption($precision, CatalogTca::GEO_PRECISION, 'dokładność pinezki');
        if ($published && $visibility === 'approximate' && $precision === 'exact') {
            throw new \DomainException('Przybliżony adres nie może mieć dokładnej publicznej pinezki.');
        }
        $latitude = (string)($row['latitude'] ?? '');
        $longitude = (string)($row['longitude'] ?? '');
        if (($latitude === '') !== ($longitude === '') || ($latitude !== ''
            && (!PlaceLocation::isCoordinate($latitude, 90) || !PlaceLocation::isCoordinate($longitude, 180))
        )) {
            throw new \DomainException('Podaj poprawną parę współrzędnych WGS84 lub pozostaw oba pola puste.');
        }
        if ($precision === 'approximate' && $latitude !== '') {
            if (!PlaceLocation::isGeneralized($latitude) || !PlaceLocation::isGeneralized($longitude)) {
                throw new \DomainException('Wpisz bezpiecznie uogólnione współrzędne z najwyżej dwoma miejscami po kropce.');
            }
            if (isset($previous['latitude'], $previous['longitude']) && $previous['geo_precision'] !== 'approximate'
                && (float)$previous['latitude'] === (float)$latitude && (float)$previous['longitude'] === (float)$longitude
            ) {
                throw new \DomainException('Po zmianie dokładności wybierz bezpieczny punkt przybliżony albo wyczyść współrzędne.');
            }
        }
    }

    private function checkPlace(array $row, array $previous, bool $published): void
    {
        $this->checkLocation($row, $previous, $published);

        $this->checkOption((string)($row['wheelchair_access'] ?? 'unknown'),
            ['unknown' => true, 'yes' => true, 'partial' => true, 'no' => true], 'dostęp dla wózków');
        $this->checkOption((string)($row['rental_available'] ?? 'unknown'),
            ['unknown' => true, 'yes' => true, 'no' => true], 'możliwość wynajmu');
        $this->checkUrl($row['rental_info_url'] ?? '', 'informacje o wynajmie');

        $osmType = (string)($row['osm_object_type'] ?? '');
        $osmId = (string)($row['osm_object_id'] ?? '');
        $this->checkOption($osmType, ['' => true, 'node' => true, 'way' => true, 'relation' => true], 'typ obiektu OSM');
        if (($osmId === '') !== ($osmType === '') || ($osmId !== '' && !preg_match('/^[1-9]\d{0,23}$/D', $osmId))) {
            throw new \DomainException('Podaj typ i dodatni identyfikator obiektu OpenStreetMap albo pozostaw oba pola puste.');
        }
    }

    private function checkOrganization(array $row): void
    {
        $districts = self::list($row['activity_districts'] ?? '');
        if (array_diff($districts, array_keys(PortalScope::DISTRICTS))
            || count(array_unique($districts)) !== count($districts)
        ) {
            throw new \DomainException('Wybierz różne dzielnice działalności z listy dzielnic Berlina.');
        }
        $this->checkOption((string)($row['legal_form'] ?? ''), CatalogTca::LEGAL_FORMS, 'forma prawna');
        $this->checkCountry((string)($row['registered_country'] ?? ''));
        $year = (string)($row['founded_year'] ?? '');
        if ($year !== '' && (!preg_match('/^[1-9]\d{0,3}$/D', $year) || (int)$year > (int)date('Y'))) {
            throw new \DomainException('Podaj prawidłowy rok założenia.');
        }
        $this->checkLanguages($row['service_languages'] ?? '');
    }

    public function checkLanguages(mixed $languages): void
    {
        foreach (self::list($languages) as $language) {
            if (!preg_match('/^(?:[a-z]{2,8}|[ix])(?:-[a-z0-9]{1,8})*$/Di', $language)
                || in_array(strtolower($language), ['i', 'x'], true)
            ) {
                throw new \DomainException('Wpisz kody języków BCP 47 oddzielone przecinkami.');
            }
        }
    }

    private function checkCountry(string $code): void
    {
        if ($code !== '' && $this->countries->getByAlpha2IsoCode($code) === null) {
            throw new \DomainException('Wybierz prawidłowy kraj.');
        }
    }

    public function checkUrl(mixed $value, string $label, bool $required = false): void
    {
        $value = trim((string)$value);
        if ($value === '' && !$required) {
            return;
        }

        $parts = parse_url($value);
        if (!filter_var($value, FILTER_VALIDATE_URL) || !$parts || empty($parts['host'])
            || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || str_contains($value, '\\')
        ) {
            throw new \DomainException('Podaj prawidłowy adres https:// lub http:// dla pola: ' . $label . '.');
        }
    }

    /** @return list<string> */
    public static function list(mixed $value): array
    {
        $list = is_array($value) ? $value : explode(',', (string)$value);

        return array_values(array_filter(array_map(
            static fn(mixed $item): string => is_scalar($item) ? trim((string)$item) : '?',
            $list,
        ), static fn(string $item): bool => $item !== ''));
    }
}
