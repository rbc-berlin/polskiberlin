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

use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;

class OrganizationPlace extends AbstractEntity
{
    protected ?Organization $organization = null;

    protected ?Place $place = null;

    protected string $relationRole = 'other';

    protected bool $isPrimary = false;

    protected string $note = '';

    protected int $sorting = 0;

    public function getRelationRole(): string
    {
        return $this->relationRole;
    }

    public function getIsPrimary(): bool
    {
        return $this->isPrimary;
    }

    public function getSorting(): int
    {
        return $this->sorting;
    }

    public function getPublicPlace(): ?Place
    {
        return $this->place?->isPublicAt() ? $this->place : null;
    }
}
