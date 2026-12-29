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
use TYPO3\CMS\Extbase\Domain\Model\Category;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

class Organization extends CatalogRecord
{
    protected string $officialName = '';

    protected string $shortName = '';

    protected ?Category $primaryOrganizationType = null;

    /** @var ObjectStorage<Category> */
    protected ObjectStorage $additionalOrganizationTypes;

    protected string $legalForm = '';

    protected string $legalFormOther = '';

    protected string $registrationNumber = '';

    protected ?int $foundedYear = null;

    protected string $websiteUrl = '';

    protected string $publicEmail = '';

    protected string $publicPhone = '';

    /** @var ObjectStorage<OrganizationSocialLink> */
    protected ObjectStorage $socialLinks;

    /** @var ObjectStorage<OrganizationPlace> */
    protected ObjectStorage $organizationPlaces;

    protected string $activityDistricts = '';

    protected ?string $registeredAddressLine = null;

    protected ?string $registeredPostalCode = null;

    protected ?string $registeredCity = null;

    protected ?string $registeredCountry = null;

    protected string $mission = '';

    protected string $services = '';

    protected string $serviceLanguages = '';

    protected string $contactHoursNote = '';

    protected string $membershipInfo = '';

    protected string $polishConnection = '';

    protected bool $verifiedProfile = false;

    public function initializeObject(): void
    {
        parent::initializeObject();
        $this->additionalOrganizationTypes ??= new ObjectStorage();
        $this->socialLinks ??= new ObjectStorage();
        $this->organizationPlaces ??= new ObjectStorage();
    }

    public function getOfficialName(): string
    {
        return $this->officialName;
    }

    public function getShortName(): string
    {
        return $this->shortName;
    }

    public function getPrimaryOrganizationType(): ?Category
    {
        return $this->primaryOrganizationType;
    }

    /** @return ObjectStorage<Category> */
    public function getAdditionalOrganizationTypes(): ObjectStorage
    {
        return $this->additionalOrganizationTypes;
    }

    public function getLegalForm(): string
    {
        return $this->legalForm;
    }

    public function getLegalFormOther(): string
    {
        return $this->legalFormOther;
    }

    public function getRegistrationNumber(): string
    {
        return $this->registrationNumber;
    }

    public function getFoundedYear(): ?int
    {
        return $this->foundedYear;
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

    /** @return ObjectStorage<OrganizationSocialLink> */
    public function getSocialLinks(): ObjectStorage
    {
        return $this->socialLinks;
    }

    public function getMission(): string
    {
        return $this->mission;
    }

    public function getServices(): string
    {
        return $this->services;
    }

    public function getServiceLanguages(): string
    {
        return $this->serviceLanguages;
    }

    public function getContactHoursNote(): string
    {
        return $this->contactHoursNote;
    }

    public function getMembershipInfo(): string
    {
        return $this->membershipInfo;
    }

    public function getPolishConnection(): string
    {
        return $this->polishConnection;
    }

    public function getVerifiedProfile(): bool
    {
        return $this->verifiedProfile;
    }

    /** @return list<string> */
    public function getPublicActivityDistricts(?int $publicPlacePid = null, ?array $relations = null): array
    {
        if (!$this->isPublicAt()) {
            return [];
        }

        $districts = array_intersect(explode(',', $this->activityDistricts), array_keys(PortalScope::DISTRICTS));
        foreach ($relations ?? $this->getPublicOrganizationPlaces() as $relation) {
            $place = $relation->getPublicPlace();
            if ($relation->getPid() !== $this->getPid() || ($publicPlacePid !== null && $place?->getPid() !== $publicPlacePid)) {
                continue;
            }
            $district = $place?->getDistrictForActivity();
            if ($district !== null) {
                $districts[] = $district;
            }
        }

        return array_values(array_unique($districts));
    }

    /** @return list<OrganizationPlace> */
    public function getPublicOrganizationPlaces(): array
    {
        if (!$this->isPublicAt()) {
            return [];
        }

        return array_values(array_filter(
            $this->organizationPlaces->toArray(),
            static fn(OrganizationPlace $relation): bool => $relation->getPublicPlace() !== null,
        ));
    }

    public function getPrimaryPublicPlace(): ?Place
    {
        foreach ($this->getPublicOrganizationPlaces() as $relation) {
            if ($relation->getIsPrimary()) {
                return $relation->getPublicPlace();
            }
        }

        return null;
    }
}
