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

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\SysLog\Action\Database as DatabaseAction;
use TYPO3\CMS\Core\SysLog\Error as LogError;

final readonly class EditorialPages
{
    private const SYSTEM_FIELDS = [
        'pid', 'doktype', 'is_siteroot', 'tsconfig', 'storage_pid', 'editlock', 'l18n_cfg', 'module',
    ];
    private const ACCESS_FIELDS = ['perms_userid', 'perms_groupid', 'perms_user', 'perms_group', 'perms_everybody'];
    private const REQUIRED_ROUTES = [
        '/dzielnica', '/szukaj', '/wydarzenia', '/organizacje', '/miejsca', '/mapa', '/kalendarz',
        '/login', '/rejestracja', '/konto', '/dodaj', '/kontakt',
    ];

    public function __construct(private SiteFinder $sites, private PortalScope $scope, private ConnectionPool $pool) {}

    public function isProtected(array $page, Site $site): bool
    {
        $uid = (int)(($page['l10n_parent'] ?? 0) ?: $page['uid']);
        if ($uid === $site->getRootPageId() || (int)$page['doktype'] === 254
            || !empty($page[PortalScope::DISTRICT_FIELD]) || in_array($page['slug'], self::REQUIRED_ROUTES, true)) {
            return true;
        }
        foreach ($site->getConfiguration()['routeEnhancers'] ?? [] as $name => $enhancer) {
            if (str_starts_with($name, 'Polskiberlin') && in_array($uid, array_map('intval', $enhancer['limitToPages'] ?? []), true)) {
                return true;
            }
        }
        return false;
    }

    public function processCmdmap_beforeStart(DataHandler $handler): void
    {
        if ($handler->BE_USER->isAdmin() || empty($handler->cmdmap['pages'])) {
            return;
        }
        $site = $this->sites->getSiteByIdentifier(PortalScope::SITE);
        foreach ($handler->cmdmap['pages'] as $uid => $commands) {
            if (!array_intersect_key($commands, ['copy' => true, 'delete' => true, 'move' => true])
                || !$this->scope->containsPage((int)$uid)) {
                continue;
            }
            $page = $this->page((int)$uid);
            if ($page && $this->isProtected($page, $site)) {
                unset($handler->cmdmap['pages'][$uid]);
                $handler->log('pages', (int)$uid, DatabaseAction::UPDATE, null, LogError::USER_ERROR,
                    'Ta strona pełni funkcję techniczną. Możesz edytować jej treść, lecz nie możesz jej przenieść, skopiować ani usunąć.');
            }
        }
    }

    public function processDatamap_beforeStart(DataHandler $handler): void
    {
        if ($handler->BE_USER->isAdmin() || empty($handler->datamap['pages'])) {
            return;
        }
        foreach ($handler->datamap['pages'] as $uid => &$fields) {
            $page = $this->page((int)$uid);
            $pid = (int)($fields['pid'] ?? 0);
            if (!$page && $pid < 0) {
                $pid = (int)($this->page(-$pid)['pid'] ?? 0);
            }
            if (!$this->scope->containsPage($page ? (int)$uid : $pid)) {
                continue;
            }
            $blocked = self::ACCESS_FIELDS;
            if ($page) {
                $blocked = [...$blocked, ...self::SYSTEM_FIELDS];
                if ($this->isProtected($page, $this->sites->getSiteByIdentifier(PortalScope::SITE))) {
                    $blocked[] = 'slug';
                }
            } else {
                $blocked = [...$blocked, ...array_diff(self::SYSTEM_FIELDS, ['pid', 'doktype'])];
            }
            $fields = array_diff_key($fields, array_fill_keys($blocked, true));
        }
        unset($fields);
    }

    private function page(int $uid): array
    {
        return $uid > 0 ? ($this->pool->getConnectionForTable('pages')
            ->select(['*'], 'pages', ['uid' => $uid, 'deleted' => 0])->fetchAssociative() ?: []) : [];
    }
}
