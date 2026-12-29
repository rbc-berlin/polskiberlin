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

namespace Rbc\Polskiberlin\Domain\Location;

final readonly class PlaceLocation
{
    /**
     * @param array<string, string> $address
     * @param array{latitude: float, longitude: float}|null $coordinates
     */
    public function __construct(
        public array $address = [],
        public ?string $district = null,
        public ?array $coordinates = null,
        public string $visibility = 'hidden',
        public string $precision = 'unknown',
    ) {}

    /** @param array<string, string> $address */
    public static function fromEditorialData(
        string $visibility,
        string $precision,
        ?string $latitude,
        ?string $longitude,
        string $district,
        array $address,
    ): self {
        if (!in_array($visibility, ['public', 'approximate'], true)
            || ($visibility === 'approximate' && $precision === 'exact')
        ) {
            return new self();
        }
        if ($visibility === 'approximate') {
            $address = array_intersect_key($address, array_flip(['city', 'countryCode', 'stateRegion']));
        }
        $address = array_filter($address, static fn(string $part): bool => trim($part) !== '');
        $coordinates = null;
        if (in_array($precision, ['exact', 'approximate'], true)
            && $latitude !== null && $longitude !== null
            && self::isCoordinate($latitude, 90) && self::isCoordinate($longitude, 180)
            && ($precision !== 'approximate' || (self::isGeneralized($latitude) && self::isGeneralized($longitude)))
        ) {
            $coordinates = ['latitude' => (float)$latitude, 'longitude' => (float)$longitude];
        }

        return new self($address, $district === '' ? null : $district, $coordinates, $visibility, $precision);
    }

    public static function isCoordinate(string $value, int $limit): bool
    {
        return preg_match('/^-?\d{1,3}(?:\.\d{1,7})?$/D', $value) === 1 && abs((float)$value) <= $limit;
    }

    public static function isGeneralized(string $value): bool
    {
        return preg_match('/^-?\d{1,3}(?:\.\d{1,2})?$/D', (str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value)) === 1;
    }

    public function formattedAddress(): string
    {
        $street = trim(($this->address['street'] ?? '') . ' ' . ($this->address['houseNumber'] ?? ''));
        $city = trim(($this->address['postalCode'] ?? '') . ' ' . ($this->address['city'] ?? ''));

        return implode(', ', array_filter([$street, $this->address['addressExtra'] ?? '', $city]));
    }
}
