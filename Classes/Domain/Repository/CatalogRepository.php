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

use Rbc\Polskiberlin\Backend\PortalScope;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;
use TYPO3\CMS\Extbase\Persistence\Repository;

abstract class CatalogRepository extends Repository
{
    protected const STORAGE = '';

    public function injectPortalScope(PortalScope $scope): void
    {
        $this->scope = $scope;
    }

    private PortalScope $scope;

    public function createQuery(): QueryInterface
    {
        $query = parent::createQuery();
        $query->getQuerySettings()
            ->setRespectStoragePage(true)
            ->setStoragePageIds([$this->scope->catalogPid(static::STORAGE) ?: -1])
            ->setIgnoreEnableFields(false)
            ->setIncludeDeleted(false);

        return $query;
    }

    public function findByIdentifier($identifier)
    {
        // Standardowe findByUid Extbase może pominąć PID przez Identity Map.
        $query = $this->createQuery();
        return $query->matching($query->equals('uid', (int)$identifier))->execute()->getFirst();
    }
}
