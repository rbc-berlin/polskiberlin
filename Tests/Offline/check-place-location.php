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

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

use Rbc\Polskiberlin\Domain\Location\PlaceLocation;

require_once __DIR__ . '/../../Classes/Domain/Location/PlaceLocation.php';

$assert = static function (bool $condition, string $label): void {
    if (!$condition) {
        throw new RuntimeException($label);
    }
};

$address = ['street' => 'Ulica testowa', 'houseNumber' => '10', 'postalCode' => '10115',
    'addressExtra' => 'Sala 3', 'neighborhood' => 'Ortsteil', 'accessNote' => 'Wejście od bramy',
    'city' => 'Berlin', 'countryCode' => 'DE'];
$matrix = [
    'public' => ['exact' => [true, true], 'approximate' => [true, true], 'unknown' => [true, false], 'hidden' => [true, false]],
    'approximate' => ['exact' => [false, false], 'approximate' => [true, true], 'unknown' => [true, false], 'hidden' => [true, false]],
    'hidden' => ['exact' => [false, false], 'approximate' => [false, false], 'unknown' => [false, false], 'hidden' => [false, false]],
];

foreach ($matrix as $visibility => $precisions) {
    foreach ($precisions as $precision => [$hasAddress, $hasPoint]) {
        $location = PlaceLocation::fromEditorialData($visibility, $precision, '52.5200000', '13.4000000', 'mitte', $address);
        $label = $visibility . '/' . $precision;
        $assert((bool)$location->address === $hasAddress, $label . ': adres');
        $assert(($location->coordinates !== null) === $hasPoint, $label . ': współrzędne');
        if ($visibility !== 'public') {
            $assert(!isset($location->address['street'], $location->address['houseNumber'])
                && !str_contains($location->formattedAddress(), 'Ulica testowa')
                && !str_contains($location->formattedAddress(), '10115'), $label . ': dane prywatne');
        }
    }
}

$assert(PlaceLocation::fromEditorialData('approximate', 'approximate', '52.5200001', '13.4', 'mitte', $address)->coordinates === null, 'Dokładny punkt nie może udawać przybliżonego.');
$assert(PlaceLocation::fromEditorialData('public', 'exact', '52.52', null, 'mitte', $address)->coordinates === null, 'Niekompletna para nie daje pinezki.');
$assert(PlaceLocation::fromEditorialData('public', 'exact', '90.0000001', '180', '', [])->coordinates === null, 'Para poza WGS84 nie daje pinezki.');
$assert(PlaceLocation::fromEditorialData('public', 'exact', '0', '0', '', [])->coordinates === ['latitude' => 0.0, 'longitude' => 0.0], 'Zero jest poprawną współrzędną.');
$assert(PlaceLocation::fromEditorialData('public', 'exact', '-90', '180.0000000', '', [])->coordinates === ['latitude' => -90.0, 'longitude' => 180.0], 'Granice WGS84.');
echo "PASS: 12 kombinacji prywatności oraz 5 przypadków granicznych.\n";
