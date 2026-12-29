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

use Rbc\Polskiberlin\Domain\Event\EventTime;
use Rbc\Polskiberlin\Domain\Location\EventLocation;
use Rbc\Polskiberlin\Domain\Location\PlaceLocation;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;

class EventOccurrence extends AbstractEntity
{
    use CustomEventLocation;

    protected string $locationMode = 'inherit';
    protected ?Event $event = null;
    protected ?\DateTimeImmutable $startsAt = null;
    protected ?\DateTimeImmutable $endsAt = null;
    protected bool $isAllDay = false;
    protected ?Place $placeOverride = null;
    protected string $onlineUrlOverride = '';
    protected string $occurrenceNote = '';
    protected string $occurrenceStatus = 'scheduled';
    protected bool $hidden = false;
    protected int $sorting = 0;

    public function getStartsAt(): ?\DateTimeImmutable
    {
        return $this->startsAt === null ? null : EventTime::berlin($this->startsAt);
    }

    public function getEndsAt(): ?\DateTimeImmutable
    {
        return $this->endsAt === null ? null : EventTime::berlin($this->endsAt);
    }

    public function filterEnd(): int
    {
        return EventTime::filterEnd($this->startsAt->getTimestamp(), $this->endsAt?->getTimestamp());
    }

    public function getIsAllDay(): bool
    {
        return $this->isAllDay;
    }

    public function getOccurrenceNote(): string
    {
        return $this->occurrenceNote;
    }

    public function getOccurrenceStatus(): string
    {
        return $this->occurrenceStatus;
    }

    public function getSorting(): int
    {
        return $this->sorting;
    }

    public function isActiveForItsEvent(?int $timestamp = null): bool
    {
        return !$this->hidden && $this->occurrenceStatus === 'scheduled'
            && $this->startsAt !== null && ($this->endsAt === null || $this->endsAt > $this->startsAt)
            && $this->event?->allowsActiveOccurrences($timestamp) === true;
    }

    public function resolveLocation(): EventLocation
    {
        if (!$this->isActiveForItsEvent() || !$this->event->allowsPhysicalLocation()) {
            return new EventLocation();
        }
        return match ($this->locationMode) {
            'custom' => $this->customLocation(),
            'catalog' => $this->event->catalogOverride($this->placeOverride),
            'inherit' => $this->event->defaultLocation(),
            default => new EventLocation(),
        };
    }

    public function getPublicPlace(): ?Place
    {
        return $this->resolveLocation()->place;
    }

    public function getPublicLocation(): PlaceLocation
    {
        return $this->resolveLocation()->location;
    }

    public function getPublicLocationNote(): string
    {
        return $this->resolveLocation()->note;
    }

    public function getPublicOnlineUrl(): string
    {
        return $this->isActiveForItsEvent()
            ? ($this->event?->publicOnlineUrlFor($this->onlineUrlOverride) ?? '')
            : '';
    }
}
