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
use TYPO3\CMS\Extbase\Domain\Model\Category;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

class Event extends CatalogRecord
{
    use CustomEventLocation;

    protected string $locationMode = 'catalog';
    protected string $title = '';
    protected ?Category $eventType = null;
    protected string $format = '';
    protected string $locationStatus = '';
    /** @var ObjectStorage<EventOccurrence> */
    protected ObjectStorage $occurrences;
    /** @var ObjectStorage<Organization> */
    protected ObjectStorage $organizers;
    protected string $unlistedOrganizerName = '';
    protected ?Place $defaultPlace = null;
    protected string $locationNote = '';
    protected string $onlineUrl = '';
    protected string $externalUrl = '';
    protected string $externalLinkLabel = '';
    protected string $pricePolicy = 'unknown';
    protected ?string $priceAmount = null;
    protected string $priceCurrency = 'EUR';
    protected string $priceNote = '';
    protected string $contributorsNote = '';
    protected string $programNote = '';
    protected string $eventLanguages = '';
    protected ?int $ageMin = null;
    protected ?int $ageMax = null;
    protected string $accessibilityNote = '';
    protected string $participationNote = '';
    protected string $cancellationStatus = 'scheduled';
    protected string $statusNote = '';

    public function initializeObject(): void
    {
        parent::initializeObject();
        $this->occurrences ??= new ObjectStorage();
        $this->organizers ??= new ObjectStorage();
    }

    public function getName(): string
    {
        return $this->title;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getEventType(): ?Category
    {
        return $this->eventType;
    }

    public function getFormat(): string
    {
        return $this->format;
    }

    public function getLocationStatus(): string
    {
        return $this->locationStatus;
    }

    /** @return list<Organization> */
    public function getPublicOrganizers(): array
    {
        return array_values(array_filter(
            $this->organizers->toArray(),
            static fn(Organization $organization): bool => $organization->isPublicAt(),
        ));
    }

    public function getUnlistedOrganizerName(): string
    {
        return $this->unlistedOrganizerName;
    }

    public function getExternalUrl(): string
    {
        return $this->externalUrl;
    }

    public function getExternalLinkLabel(): string
    {
        return $this->externalLinkLabel;
    }

    public function getPricePolicy(): string
    {
        return $this->pricePolicy;
    }

    public function getPriceAmount(): ?string
    {
        return $this->pricePolicy === 'paid' ? $this->priceAmount : null;
    }

    public function getPriceCurrency(): string
    {
        return $this->priceCurrency;
    }

    public function getPriceNote(): string
    {
        return $this->priceNote;
    }

    public function getContributorsNote(): string
    {
        return $this->contributorsNote;
    }

    public function getProgramNote(): string
    {
        return $this->programNote;
    }

    public function getEventLanguages(): string
    {
        return $this->eventLanguages;
    }

    public function getAgeMin(): ?int
    {
        return $this->ageMin;
    }

    public function getAgeMax(): ?int
    {
        return $this->ageMax;
    }

    public function getAccessibilityNote(): string
    {
        return $this->accessibilityNote;
    }

    public function getParticipationNote(): string
    {
        return $this->participationNote;
    }

    public function getCancellationStatus(): string
    {
        return $this->cancellationStatus;
    }

    public function getStatusNote(): string
    {
        return $this->statusNote;
    }

    public function isPublicAt(?int $timestamp = null): bool
    {
        return $this->cancellationStatus !== 'cancelled' && parent::isPublicAt($timestamp);
    }

    public function allowsActiveOccurrences(?int $timestamp = null): bool
    {
        return $this->cancellationStatus === 'scheduled' && $this->isPublicAt($timestamp);
    }

    /** @return list<EventOccurrence> */
    public function getActiveOccurrences(?int $timestamp = null): array
    {
        if (!$this->allowsActiveOccurrences($timestamp)) {
            return [];
        }
        $active = array_values(array_filter($this->occurrences->toArray(),
            static fn(EventOccurrence $occurrence): bool => $occurrence->isActiveForItsEvent($timestamp)));
        usort($active, static fn(EventOccurrence $a, EventOccurrence $b): int
            => [$a->getStartsAt()?->getTimestamp(), $a->getUid()] <=> [$b->getStartsAt()?->getTimestamp(), $b->getUid()]);

        return $active;
    }

    public function isPublicDetailAt(?int $timestamp = null): bool
    {
        return $this->isPublicAt($timestamp)
            && ($this->getActiveOccurrences($timestamp) !== [] || $this->isAwaitingNewDate());
    }

    public function isAwaitingNewDate(): bool
    {
        return $this->cancellationStatus === 'postponed';
    }

    public function hasMultipleOccurrences(): bool
    {
        return $this->occurrences->count() > 1;
    }

    public function getNextOccurrence(?int $timestamp = null): ?EventOccurrence
    {
        $timestamp ??= time();
        foreach ($this->getActiveOccurrences($timestamp) as $occurrence) {
            if ($occurrence->filterEnd() > $timestamp) {
                return $occurrence;
            }
        }

        return null;
    }

    public function allowsPhysicalLocation(): bool
    {
        return $this->allowsActiveOccurrences() && in_array($this->format, ['onsite', 'hybrid'], true)
            && $this->locationStatus === 'known';
    }

    public function defaultLocation(): EventLocation
    {
        if (!$this->allowsPhysicalLocation()) {
            return new EventLocation();
        }
        return match ($this->locationMode) {
            'custom' => $this->customLocation(),
            'catalog' => EventLocation::catalog($this->defaultPlace, $this->locationNote),
            default => new EventLocation(),
        };
    }

    public function catalogOverride(?Place $place): EventLocation
    {
        if (!$this->allowsPhysicalLocation()) {
            return new EventLocation();
        }
        $same = $this->locationMode === 'catalog' && $place?->getUid() === $this->defaultPlace?->getUid();
        return EventLocation::catalog($place, $same ? $this->locationNote : '');
    }

    public function publicOnlineUrlFor(string $override): string
    {
        return $this->allowsActiveOccurrences() && in_array($this->format, ['online', 'hybrid'], true)
            ? ($override !== '' ? $override : $this->onlineUrl)
            : '';
    }
}
