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

use Rbc\Polskiberlin\Backend\PortalScope;
use Rbc\Polskiberlin\Domain\Location\PlaceLocation;
use TYPO3\CMS\Extbase\Domain\Model\Category;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

class Place extends CatalogRecord
{
    protected ?Category $primaryPlaceType = null;

    /** @var ObjectStorage<Category> */
    protected ObjectStorage $additionalPlaceTypes;

    protected string $street = '';

    protected string $houseNumber = '';

    protected string $addressExtra = '';

    protected string $postalCode = '';

    protected string $city = 'Berlin';

    protected string $countryCode = 'DE';

    protected string $stateRegion = '';

    protected string $district = '';

    protected string $neighborhood = '';

    protected ?string $latitude = null;

    protected ?string $longitude = null;

    protected string $geoPrecision = 'unknown';

    protected string $addressVisibility = 'hidden';

    protected string $accessNote = '';

    protected string $websiteUrl = '';

    protected string $publicEmail = '';

    protected string $publicPhone = '';

    /** @var ObjectStorage<PlaceSocialLink> */
    protected ObjectStorage $socialLinks;

    protected string $openingHoursNote = '';

    protected string $wheelchairAccess = 'unknown';

    protected string $accessibilityNote = '';

    protected string $rentalAvailable = 'unknown';

    protected string $rentalInfoUrl = '';

    protected string $polishConnection = '';

    protected string $osmObjectType = '';

    protected string $osmObjectId = '';

    public function initializeObject(): void
    {
        parent::initializeObject();
        $this->additionalPlaceTypes ??= new ObjectStorage();
        $this->socialLinks ??= new ObjectStorage();
    }

    public function getPrimaryPlaceType(): ?Category
    {
        return $this->primaryPlaceType;
    }

    /** @return ObjectStorage<Category> */
    public function getAdditionalPlaceTypes(): ObjectStorage
    {
        return $this->additionalPlaceTypes;
    }

    public function getWebsiteUrl(): string
    {
        return $this->websiteUrl;
    }

    public function getPublicEmail(): string
    {
        return $this->publicEmail;
    }

    public function getPublicPhone(): string
    {
        return $this->publicPhone;
    }

    /** @return ObjectStorage<PlaceSocialLink> */
    public function getSocialLinks(): ObjectStorage
    {
        return $this->socialLinks;
    }

    public function getOpeningHoursNote(): string
    {
        return $this->openingHoursNote;
    }

    public function getWheelchairAccess(): string
    {
        return $this->wheelchairAccess;
    }

    public function getAccessibilityNote(): string
    {
        return $this->accessibilityNote;
    }

    public function getRentalAvailable(): string
    {
        return $this->rentalAvailable;
    }

    public function getRentalInfoUrl(): string
    {
        return $this->rentalInfoUrl;
    }

    public function getPolishConnection(): string
    {
        return $this->polishConnection;
    }

    public function getDistrictForActivity(): ?string
    {
        return $this->isPublicAt() && isset(PortalScope::DISTRICTS[$this->district]) ? $this->district : null;
    }

    public function allowsPublicAddress(): bool
    {
        return $this->isPublicAt() && $this->addressVisibility === 'public';
    }

    public function getPublicLocation(): PlaceLocation
    {
        if (!$this->isPublicAt()) {
            return new PlaceLocation();
        }

        return PlaceLocation::fromEditorialData(
            $this->addressVisibility,
            $this->geoPrecision,
            $this->latitude,
            $this->longitude,
            $this->district,
            [
                'street' => $this->street,
                'houseNumber' => $this->houseNumber,
                'addressExtra' => $this->addressExtra,
                'postalCode' => $this->postalCode,
                'city' => $this->city,
                'countryCode' => $this->countryCode,
                'stateRegion' => $this->stateRegion,
                'neighborhood' => $this->neighborhood,
                'accessNote' => $this->accessNote,
            ],
        );
    }
}
