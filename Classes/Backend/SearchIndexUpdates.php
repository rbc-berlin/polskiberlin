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

use Psr\Log\LoggerInterface;
use Rbc\Polskiberlin\Search\IndexJournal;
use Rbc\Polskiberlin\Search\SearchScope;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;

final class SearchIndexUpdates
{
    private const PAGE_TREE_FIELDS = [
        'pid', 'slug', 'hidden', 'deleted', 'doktype', 'starttime', 'endtime', 'fe_group', 'is_siteroot',
        'tx_polskiberlin_district_code', 'tx_polskiberlin_district_assignment',
    ];

    private const PARENT_RECORDS = [
        CatalogTca::EVENT_OCCURRENCE, CatalogTca::ORGANIZATION_PLACE, 'tt_content',
    ];

    private array $targets = [];
    private bool $registered = false;

    public function __construct(
        private readonly IndexDependencies $dependencies,
        private readonly SearchScope $scope,
        private readonly IndexJournal $journal,
        private readonly PersistenceManagerInterface $persistence,
        private readonly LoggerInterface $logger,
    ) {}

    public function processDatamap_beforeStart(DataHandler $handler): void
    {
        if (!$this->enabled($handler)) {
            return;
        }
        foreach ($handler->datamap as $table => $records) {
            foreach ($records as $uid => $fields) {
                if (isset($fields['pid']) || $this->affectsTree($table, $fields) || in_array($table, self::PARENT_RECORDS, true)) {
                    $this->collect($table, (int)$uid, $this->affectsTree($table, $fields));
                }
            }
        }
        $this->remember();
    }

    public function processDatamap_afterAllOperations(DataHandler $handler): void
    {
        if (!$this->enabled($handler)) {
            return;
        }
        foreach ($handler->datamap as $table => $records) {
            foreach ($records as $id => $fields) {
                $this->collect($table, (int)($handler->substNEWwithIDs[$id] ?? $id), $this->affectsTree($table, $fields));
            }
        }
        $this->remember();
    }

    public function processCmdmap_beforeStart(DataHandler $handler): void
    {
        if (!$this->enabled($handler)) {
            return;
        }
        foreach ($handler->cmdmap as $table => $records) {
            foreach ($records as $uid => $commands) {
                if (array_intersect_key($commands, ['move' => true, 'delete' => true, 'undelete' => true, 'version' => true])) {
                    $this->collect($table, (int)$uid, $table === 'pages');
                }
            }
        }
        $this->remember();
    }

    public function processCmdmap_afterFinish(DataHandler $handler): void
    {
        if (!$this->enabled($handler)) {
            return;
        }
        foreach ($handler->cmdmap as $table => $records) {
            foreach ($records as $uid => $commands) {
                if (array_intersect_key($commands, ['move' => true, 'delete' => true, 'undelete' => true, 'version' => true])) {
                    $this->collect($table, (int)$uid, $table === 'pages');
                }
            }
        }
        foreach ($handler->copyMappingArray_merged as $table => $mapping) {
            foreach ($mapping as $uid) {
                $this->collect($table, (int)$uid, false);
            }
        }
        $this->remember();
    }

    private function affectsTree(string $table, array $fields): bool
    {
        return $table === 'pages' && array_intersect_key($fields, array_fill_keys(self::PAGE_TREE_FIELDS, true)) !== [];
    }

    private function enabled(DataHandler $handler): bool
    {
        if ($handler->BE_USER->workspace !== 0) {
            return false;
        }
        try {
            return (int)$this->scope->site()->getSettings()->get(SearchScope::SETTING, 0) > 0;
        } catch (SiteNotFoundException) {
            return false;
        }
    }

    private function collect(string $table, int $uid, bool $descendants): void
    {
        foreach ($this->dependencies->documents($table, $uid, $descendants) as $kind => $uids) {
            foreach ($uids as $target) {
                if ($target > 0) {
                    $this->targets[$kind][$target] = $target;
                }
            }
        }
    }

    private function remember(): void
    {
        if ($this->targets === []) {
            return;
        }
        try {
            // Zapis intencji umożliwia wznowienie zmian także po przerwaniu żądania.
            $this->journal->remember(array_map('array_values', $this->targets));
        } catch (\Throwable $error) {
            $this->logger->error('Zapis kolejki indeksu polski.berlin', ['exception' => $error]);
        }
        if ($this->registered) {
            return;
        }
        $this->registered = true;

        // Ponowienie po zapisaniu IRRE, MM i transakcji zewnętrznej, również gdy inny proces czytał starszą intencję.
        register_shutdown_function(function (): void {
            try {
                $this->persistence->clearState();
                $this->journal->remember(array_map('array_values', $this->targets));
                $this->journal->retry();
            } catch (\Throwable $error) {
                $this->logger->error('Automatyczna aktualizacja indeksu polski.berlin', ['exception' => $error]);
            } finally {
                $this->targets = [];
                $this->registered = false;
            }
        });
    }
}

