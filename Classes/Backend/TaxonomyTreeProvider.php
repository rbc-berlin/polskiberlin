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

namespace Rbc\Polskiberlin\Backend;

use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Tree\TableConfiguration\DatabaseTreeDataProvider;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class TaxonomyTreeProvider extends DatabaseTreeDataProvider
{
    public function __construct(
        array $configuration,
        string $table,
        string $field,
        array $record,
        EventDispatcherInterface $eventDispatcher,
    ) {
        parent::__construct($eventDispatcher);

        $scope = GeneralUtility::makeInstance(PortalScope::class);
        $root = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('sys_category')
            ->select(['uid'], 'sys_category', [
                'pid' => $scope->taxonomyPid(),
                PortalScope::CATEGORY_FIELD => $configuration['polskiberlinBranch'],
                'deleted' => 0,
                'hidden' => 0,
            ])->fetchOne();
        $this->setStartingPoints([$root ? (int)$root : 0]);
    }
}
