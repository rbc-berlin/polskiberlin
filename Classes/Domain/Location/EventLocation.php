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

use Rbc\Polskiberlin\Domain\Model\Place;

/** Publiczne dane jednego źródła. Nie uzupełniamy braków danymi z innego miejsca. */
final readonly class EventLocation
{
    public function __construct(
        public PlaceLocation $location = new PlaceLocation(),
        public string $name = '',
        public string $note = '',
        public ?Place $place = null,
    ) {}

    public static function catalog(?Place $place, string $note = ''): self
    {
        if (!$place?->isPublicAt()) {
            return new self();
        }
        $location = $place->getPublicLocation();
        if ($location->visibility === 'hidden') {
            return new self();
        }
        return new self($location, $place->getName(),
            $place->allowsPublicAddress() && $location->address !== [] ? $note : '', $place);
    }
}
