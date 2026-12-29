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

namespace Rbc\Polskiberlin\Domain\Repository;

use Rbc\Polskiberlin\Domain\Model\Event;

/** Odczyt szczegółu uwzględnia publiczny komunikat o przełożeniu. */
class EventRepository extends CatalogRepository
{
    protected const STORAGE = 'event';

    public function findByIdentifier($identifier): ?Event
    {
        $event = parent::findByIdentifier($identifier);

        return $event instanceof Event && $event->isPublicDetailAt() ? $event : null;
    }

    public function findDiscoverableByIdentifier(int $identifier): ?Event
    {
        $event = $this->findByIdentifier($identifier);

        return $event !== null && $event->getActiveOccurrences() !== [] ? $event : null;
    }

    public function findAll()
    {
        $query = $this->createQuery();
        return $query->matching($query->logicalAnd(
            $query->equals('cancellationStatus', 'scheduled'),
            $query->equals('occurrences.occurrenceStatus', 'scheduled'),
            $query->equals('occurrences.hidden', 0),
            $query->equals('occurrences.pid', $query->getQuerySettings()->getStoragePageIds()[0]),
            $query->logicalNot($query->equals('occurrences.startsAt', null)),
        ))->execute();
    }
}
