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

namespace Rbc\Polskiberlin\Domain\Model;

use Rbc\Polskiberlin\Domain\Location\EventLocation;
use Rbc\Polskiberlin\Domain\Location\PlaceLocation;

trait CustomEventLocation
{
    protected string $locationName = '';
    protected string $street = '';
    protected string $houseNumber = '';
    protected string $postalCode = '';
    protected string $city = 'Berlin';
    protected string $countryCode = 'DE';
    protected string $district = '';
    protected ?string $latitude = null;
    protected ?string $longitude = null;
    protected string $addressVisibility = 'hidden';
    protected string $geoPrecision = 'unknown';
    protected ?string $accessNote = null;

    protected function customLocation(): EventLocation
    {
        $location = PlaceLocation::fromEditorialData(
            $this->addressVisibility, $this->geoPrecision, $this->latitude, $this->longitude, $this->district,
            ['street' => $this->street, 'houseNumber' => $this->houseNumber, 'postalCode' => $this->postalCode,
                'city' => $this->city, 'countryCode' => $this->countryCode],
        );
        return $location->visibility === 'public'
            ? new EventLocation($location, $this->locationName, $this->accessNote ?? '')
            : new EventLocation($location);
    }
}
