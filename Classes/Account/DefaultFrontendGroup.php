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

namespace Rbc\Polskiberlin\Account;

use Rbc\Polskiberlin\Backend\PortalScope;
use TYPO3\CMS\Core\Site\SiteFinder;

final readonly class DefaultFrontendGroup
{
    public const SETTING = 'polskiberlin.account.defaultGroupUid';

    public function __construct(private AccountScope $scope, private SiteFinder $sites) {}

    public function configuredUid(): int
    {
        $uid = (int)$this->sites->getSiteByIdentifier(PortalScope::SITE)->getSettings()->get(self::SETTING, 0);
        // Instalacja bez skonfigurowanej grupy zachowuje dotychczasową aktywację.
        return $uid === 0 ? 0 : $this->requireLocalGroup($uid);
    }

    private function requireLocalGroup(int $uid): int
    {
        if (!$this->scope->db()->select(['uid'], 'fe_groups', [
            'uid' => $uid, 'pid' => $this->scope->pid(), 'deleted' => 0, 'hidden' => 0,
        ])->fetchOne()) {
            throw new \RuntimeException('Domyślna grupa FE musi być aktywna i należeć do magazynu kont polski.berlin.');
        }
        return $uid;
    }

    public function append(string $groups, int $uid): string
    {
        if ($uid === 0 || in_array($uid, array_map('intval', explode(',', $groups)), true)) {
            return $groups;
        }
        $groups = trim($groups, ',');
        $result = $groups === '' ? (string)$uid : $groups . ',' . $uid;
        if (strlen($result) > 512) {
            throw new \DomainException('Nie ma miejsca na zapis dodatkowej grupy użytkownika.');
        }
        return $result;
    }

    public function assignToVerifiedAccounts(int $uid): int
    {
        $uid = $this->requireLocalGroup($uid);
        $db = $this->scope->db();
        $pid = $this->scope->pid();
        return $db->transactional(function () use ($db, $uid, $pid): int {
            $count = 0;
            $now = time();
            $accounts = $db->fetchAllAssociative(
                'SELECT uid, usergroup FROM fe_users WHERE pid=? AND deleted=0 AND disable=0 AND activated_on>0'
                . ' AND tx_polskiberlin_email IS NOT NULL AND starttime<=? AND (endtime=0 OR endtime>?) FOR UPDATE',
                [$pid, $now, $now],
            );
            foreach ($accounts as $account) {
                $groups = $this->append($account['usergroup'], $uid);
                if ($groups !== $account['usergroup']) {
                    $db->update('fe_users', ['usergroup' => $groups, 'tstamp' => $now], [
                        'uid' => (int)$account['uid'], 'pid' => $pid,
                    ]);
                    ++$count;
                }
            }
            return $count;
        });
    }
}
