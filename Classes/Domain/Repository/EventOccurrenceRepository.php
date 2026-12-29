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

use Rbc\Polskiberlin\Domain\Model\EventOccurrence;

class EventOccurrenceRepository extends CatalogRepository
{
    protected const STORAGE = 'event';

    public function findByIdentifier($identifier): ?EventOccurrence
    {
        $occurrence = parent::findByIdentifier($identifier);

        return $occurrence instanceof EventOccurrence && $occurrence->isActiveForItsEvent() ? $occurrence : null;
    }

    public function findAll()
    {
        $query = $this->createQuery();
        return $query->matching($query->logicalAnd(
            $query->equals('occurrenceStatus', 'scheduled'),
            $query->equals('event.cancellationStatus', 'scheduled'),
            $query->equals('event.hidden', 0),
            $query->equals('event.pid', $query->getQuerySettings()->getStoragePageIds()[0]),
            $query->lessThanOrEqual('event.starttime', time()),
            $query->logicalOr($query->equals('event.endtime', 0), $query->greaterThan('event.endtime', time())),
            $query->logicalNot($query->equals('startsAt', null)),
        ))->execute();
    }
}
