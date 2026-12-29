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

use Rbc\Polskiberlin\Frontend\PortalPages;
use Rbc\Polskiberlin\Search\SearchScope;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

final readonly class IndexDependencies
{
    private const TABLES = [
        CatalogTca::EVENT => 'event',
        CatalogTca::ORGANIZATION => 'organization',
        CatalogTca::PLACE => 'place',
    ];

    public function __construct(private ConnectionPool $pool, private PortalScope $portal, private SearchScope $scope) {}

    /** @return array<string, list<int>> */
    public function documents(string $table, int $uid, bool $descendants = false): array
    {
        if ($uid <= 0) {
            return [];
        }
        $kind = self::TABLES[$table] ?? null;
        if ($kind !== null) {
            return $this->catalog($table, $kind, $uid);
        }

        return match ($table) {
            'pages' => $this->pages($uid, $descendants),
            'tt_content' => $this->pages((int)($this->row($table, $uid, ['pid'])['pid'] ?? 0), false),
            'sys_category' => $this->category($uid),
            CatalogTca::EVENT_OCCURRENCE => $this->owner($table, $uid, 'event'),
            CatalogTca::ORGANIZATION_PLACE => $this->owner($table, $uid, 'organization'),
            default => [],
        };
    }

    private function catalog(string $table, string $kind, int $uid): array
    {
        $pid = $this->portal->catalogPid($kind);
        if ($pid <= 0 || (int)($this->row($table, $uid, ['pid'])['pid'] ?? 0) !== $pid) {
            return [];
        }

        $ids = [$kind => [$uid]];
        if ($kind === 'place') {
            $orgPid = $this->portal->catalogPid('organization') ?: -1;
            $eventPid = $this->portal->catalogPid('event') ?: -1;
            $ids['organization'] = $this->column(CatalogTca::ORGANIZATION_PLACE, 'organization', ['pid' => $orgPid, 'place' => $uid]);
            $ids['event'] = array_values(array_unique([
                ...$this->column(CatalogTca::EVENT, 'uid', ['pid' => $eventPid, 'default_place' => $uid]),
                ...$this->column(CatalogTca::EVENT_OCCURRENCE, 'event', ['pid' => $eventPid, 'place_override' => $uid]),
            ]));
        } elseif ($kind === 'organization') {
            $db = $this->pool->getConnectionForTable(CatalogTca::EVENT_ORGANIZERS);
            $sql = 'SELECT e.uid FROM ' . CatalogTca::EVENT_ORGANIZERS . ' m JOIN ' . CatalogTca::EVENT
                . ' e ON e.uid = m.uid_local WHERE m.uid_foreign = ? AND e.pid = ?';
            $ids['event'] = array_map('intval', $db->fetchFirstColumn($sql, [$uid, $this->portal->catalogPid('event') ?: -1]));
        }
        return $ids;
    }

    private function owner(string $table, int $uid, string $kind): array
    {
        $row = $this->row($table, $uid, ['pid', $kind]);
        $pid = $this->portal->catalogPid($kind);
        $ownerTable = array_search($kind, self::TABLES, true);
        $owner = (int)($row[$kind] ?? 0);
        if ($pid <= 0 || (int)($row['pid'] ?? 0) !== $pid || $owner <= 0
            || (int)($this->row($ownerTable, $owner, ['pid'])['pid'] ?? 0) !== $pid
        ) {
            return [];
        }
        return [$kind => [$owner]];
    }

    private function pages(int $uid, bool $descendants): array
    {
        if (!$this->belongsToSite($uid)) {
            return [];
        }
        $targets = ['page' => [$uid]];
        if ($descendants) {
            $queue = [$uid];
            $visited = [$uid => true];
            $db = $this->pool->getConnectionForTable('pages');
            while ($queue !== []) {
                $next = [];
                foreach (array_chunk($queue, 250) as $batch) {
                    $rows = $db->executeQuery(
                        'SELECT uid FROM pages WHERE pid IN (?) AND sys_language_uid = 0 AND t3ver_wsid = 0',
                        [$batch], [Connection::PARAM_INT_ARRAY],
                    )->fetchFirstColumn();
                    foreach (array_map('intval', $rows) as $child) {
                        if (!isset($visited[$child]) && $this->belongsToSite($child)) {
                            $visited[$child] = true;
                            $next[] = $child;
                        }
                    }
                }
                $queue = $next;
            }
            $targets['page'] = array_keys($visited);
        }
        $slug = $this->row('pages', $uid, ['slug'])['slug'] ?? '';
        foreach (PortalPages::SECTIONS as $kind => $section) {
            if ($section['detail'] === $slug) {
                $table = array_search($kind, self::TABLES, true);
                $targets[$kind] = $this->column($table, 'uid', ['pid' => $this->portal->catalogPid($kind) ?: -1]);
            }
        }
        return $targets;
    }

    private function belongsToSite(int $uid): bool
    {
        $root = $this->scope->site()->getRootPageId();
        $seen = [];
        while ($uid > 0 && !isset($seen[$uid])) {
            if ($uid === $root) {
                return true;
            }
            $row = $this->row('pages', $uid, ['pid', 'is_siteroot']);
            if ($row === [] || (int)$row['is_siteroot'] !== 0) {
                return false;
            }
            $seen[$uid] = true;
            $uid = (int)$row['pid'];
        }
        return false;
    }

    private function category(int $uid): array
    {
        $pid = $this->portal->taxonomyPid();
        if ($pid <= 0 || !$this->portal->containsPage($pid) || (int)($this->row('sys_category', $uid, ['pid'])['pid'] ?? 0) !== $pid) {
            return [];
        }
        $map = 'sys_category_record_mm';
        $db = $this->pool->getConnectionForTable($map);
        $tables = self::TABLES + ['pages' => 'page'];
        $targets = [];
        foreach ($db->executeQuery(
            'SELECT uid_foreign, tablenames FROM ' . $map . ' WHERE uid_local = ? AND tablenames IN (?)',
            [$uid, array_keys($tables)], [Connection::PARAM_INT, Connection::PARAM_STR_ARRAY],
        )->iterateAssociative() as $row) {
            $id = (int)$row['uid_foreign'];
            $table = $row['tablenames'];
            $kind = $tables[$table];
            if ($kind === 'page' ? $this->belongsToSite($id)
                : (int)($this->row($table, $id, ['pid'])['pid'] ?? 0) === ($this->portal->catalogPid($kind) ?: -1)) {
                $targets[$kind][] = $id;
            }
        }
        foreach (self::TABLES as $table => $kind) {
            $field = $kind === 'event' ? 'event_type' : 'primary_' . $kind . '_type';
            $targets[$kind] = array_values(array_unique([
                ...($targets[$kind] ?? []),
                ...$this->column($table, 'uid', ['pid' => $this->portal->catalogPid($kind) ?: -1, $field => $uid]),
            ]));
        }
        return $targets;
    }

    private function row(string $table, int $uid, array $fields): array
    {
        return $this->pool->getConnectionForTable($table)->select($fields, $table, ['uid' => $uid])->fetchAssociative() ?: [];
    }

    private function column(string $table, string $field, array $where): array
    {
        return array_map('intval', $this->pool->getConnectionForTable($table)->select([$field], $table, $where)->fetchFirstColumn());
    }
}
