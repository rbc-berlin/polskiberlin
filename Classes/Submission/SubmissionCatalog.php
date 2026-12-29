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

use Rbc\Polskiberlin\Domain\Repository\{PlaceRepository, OrganizationRepository, EventRepository};

final readonly class SubmissionCatalog
{
    public function __construct(private EventRepository $events, private OrganizationRepository $organizations, private PlaceRepository $places) {}

    public function title(string $kind, int $uid): string
    {
        $repository = match ($kind) {
            'event' => $this->events, 'place' => $this->places, 'organization' => $this->organizations,
            default => throw new \DomainException('Nieznany rodzaj wpisu.'),
        };
        $record = $repository->findByIdentifier($uid);
        if ($record === null) {
            throw new \DomainException('Wskazany wpis nie jest dostępny w katalogu polski.berlin.');
        }
        return $record->getName();
    }
}
