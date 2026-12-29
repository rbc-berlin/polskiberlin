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

use Rbc\Polskiberlin\Frontend\PublicPageCache;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Resource\Event\AfterFileContentsSetEvent;
use TYPO3\CMS\Core\Resource\Event\AfterFileDeletedEvent;
use TYPO3\CMS\Core\Resource\Event\AfterFileMarkedAsMissingEvent;
use TYPO3\CMS\Core\Resource\Event\AfterFileMetaDataUpdatedEvent;
use TYPO3\CMS\Core\Resource\Event\AfterFileMovedEvent;
use TYPO3\CMS\Core\Resource\Event\AfterFileRenamedEvent;
use TYPO3\CMS\Core\Resource\Event\AfterFileReplacedEvent;
use TYPO3\CMS\Core\Site\SiteFinder;

final class InvalidatePublicPages
{
    private const CATALOG = [
        CatalogTca::EVENT => 'event', CatalogTca::EVENT_OCCURRENCE => 'event',
        CatalogTca::PLACE => 'place', CatalogTca::PLACE_SOCIAL_LINK => 'place',
        CatalogTca::ORGANIZATION => 'organization', CatalogTca::ORGANIZATION_PLACE => 'organization',
        CatalogTca::ORGANIZATION_SOCIAL_LINK => 'organization',
    ];
    private const TABLES = ['pages', 'tt_content', 'sys_category', 'sys_file_reference', 'sys_file_metadata', 'sys_file_storage'];
    private bool $wasInPortal = false;

    public function __construct(private readonly ConnectionPool $pool, private readonly PortalScope $scope,
        private readonly SiteFinder $sites, private readonly PublicPageCache $cache) {}

    public function processDatamap_beforeStart(DataHandler $handler): void
    {
        $this->wasInPortal = $this->touchesPortal($handler->datamap);
    }

    public function processDatamap_afterAllOperations(DataHandler $handler): void
    {
        if ($this->wasInPortal || $this->touchesPortal($handler->datamap, $handler->substNEWwithIDs)) {
            $this->invalidate();
        }
        $this->wasInPortal = false;
    }

    public function processCmdmap_beforeStart(DataHandler $handler): void
    {
        $this->wasInPortal = $this->touchesPortal($handler->cmdmap);
    }

    public function processCmdmap_afterFinish(DataHandler $handler): void
    {
        $copied = array_map(static fn(array $ids): array => array_fill_keys($ids, true), $handler->copyMappingArray_merged);
        if ($this->wasInPortal || $this->touchesPortal($handler->cmdmap) || $this->touchesPortal($copied)) {
            $this->invalidate();
        }
        $this->wasInPortal = false;
    }

    #[AsEventListener(event: AfterFileContentsSetEvent::class)]
    #[AsEventListener(event: AfterFileDeletedEvent::class)]
    #[AsEventListener(event: AfterFileMovedEvent::class)]
    #[AsEventListener(event: AfterFileRenamedEvent::class)]
    #[AsEventListener(event: AfterFileReplacedEvent::class)]
    public function fileChanged(AfterFileContentsSetEvent|AfterFileDeletedEvent|AfterFileMovedEvent
        |AfterFileRenamedEvent|AfterFileReplacedEvent $event): void
    {
        if ($this->fileIsReferenced((int)$event->getFile()->getUid())) {
            $this->invalidate();
        }
    }

    #[AsEventListener(event: AfterFileMetaDataUpdatedEvent::class)]
    #[AsEventListener(event: AfterFileMarkedAsMissingEvent::class)]
    public function metadataChanged(AfterFileMetaDataUpdatedEvent|AfterFileMarkedAsMissingEvent $event): void
    {
        if ($this->fileIsReferenced($event->getFileUid())) {
            $this->invalidate();
        }
    }

    private function touchesPortal(array $changes, array $newIds = []): bool
    {
        foreach (array_intersect_key($changes, self::CATALOG + array_fill_keys(self::TABLES, true)) as $table => $records) {
            foreach (array_keys($records) as $key) {
                $uid = (int)($newIds[$key] ?? $key);
                if ($uid > 0 && $this->inPortal($table, $uid)) {
                    return true;
                }
            }
        }
        return false;
    }

    private function inPortal(string $table, int $uid): bool
    {
        $db = $this->pool->getConnectionForTable($table);
        if ($table === 'sys_file_reference') {
            $row = $db->select(['pid', 'tablenames', 'uid_foreign'], $table, ['uid' => $uid])->fetchAssociative();
            return $row && $this->referenceInPortal($row);
        }
        if ($table === 'sys_file_metadata') {
            return $this->fileIsReferenced((int)$db->select(['file'], $table, ['uid' => $uid])->fetchOne());
        }
        if ($table === 'sys_file_storage') {
            $files = $this->pool->getConnectionForTable('sys_file');
            foreach ($files->select(['uid'], 'sys_file', ['storage' => $uid])->iterateColumn() as $file) {
                if ($this->fileIsReferenced((int)$file)) {
                    return true;
                }
            }
            return false;
        }
        $pid = (int)$db->select(['pid'], $table, ['uid' => $uid])->fetchOne();
        if (isset(self::CATALOG[$table])) {
            return $pid > 0 && $pid === $this->scope->catalogPid(self::CATALOG[$table]);
        }
        if ($table === 'sys_category') {
            return $pid > 0 && $pid === $this->scope->taxonomyPid();
        }
        return $this->scope->containsPage($table === 'pages' ? $uid : $pid);
    }

    private function fileIsReferenced(int $uid): bool
    {
        if ($uid <= 0) {
            return false;
        }
        $db = $this->pool->getConnectionForTable('sys_file_reference');
        foreach ($db->select(['pid', 'tablenames', 'uid_foreign'], 'sys_file_reference', ['uid_local' => $uid])->iterateAssociative() as $row) {
            if ($this->referenceInPortal($row)) {
                return true;
            }
        }
        return false;
    }

    private function referenceInPortal(array $row): bool
    {
        return $this->scope->containsPage((int)$row['pid'])
            || (in_array($row['tablenames'], [...array_keys(self::CATALOG), 'pages', 'tt_content'], true)
                && $this->inPortal($row['tablenames'], (int)$row['uid_foreign']));
    }

    private function invalidate(): void
    {
        try {
            $this->cache->invalidate($this->sites->getSiteByIdentifier(PortalScope::SITE));
        } catch (SiteNotFoundException) {
        }
    }
}
