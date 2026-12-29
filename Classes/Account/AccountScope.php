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

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Rbc\Polskiberlin\Backend\PortalScope;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\SiteFinder;

final readonly class AccountScope
{
    public const EMAIL = 'tx_polskiberlin_email';
    public const TOKENS = 'tx_polskiberlin_accounttoken';
    public const SESSIONS = 'tx_polskiberlin_session';
    public const INTERACTIONS = [
        'event' => 'tx_polskiberlin_domain_model_usereventinteraction',
        'organization' => 'tx_polskiberlin_domain_model_userorganizationfavorite',
        'place' => 'tx_polskiberlin_domain_model_userplacefavorite',
    ];

    public function __construct(private ConnectionPool $pool, private SiteFinder $sites, private PortalScope $portal) {}

    public function db(): Connection
    {
        return $this->pool->getConnectionForTable('fe_users');
    }

    public function pid(string $key = 'usersPid'): int
    {
        $site = $this->sites->getSiteByIdentifier(PortalScope::SITE);
        $pid = (int)$site->getSettings()->get('polskiberlin.account.' . $key, 0);
        if (!$this->portal->containsPage($pid) || !$this->db()->select(['uid'], 'pages',
            ['uid' => $pid, 'doktype' => 254, 'deleted' => 0, 't3ver_wsid' => 0])->fetchOne()) {
            throw new \RuntimeException('Sprawdź konfigurację magazynu kont portalu.');
        }
        return $pid;
    }

    public function current(ServerRequestInterface $request): int
    {
        $user = $request->getAttribute('frontend.user')->user ?? [];
        return $request->getAttribute('site')?->getIdentifier() === PortalScope::SITE
            && !empty($user[self::EMAIL]) && (int)$user['pid'] === $this->pid()
            && self::permitsToken($user, 'reset') ? (int)$user['uid'] : 0;
    }

    public static function permitsToken(array $row, string $purpose): bool
    {
        $now = time();
        if ((int)($row['starttime'] ?? 0) > $now
            || ((int)($row['endtime'] ?? 0) !== 0 && (int)$row['endtime'] <= $now)) {
            return false;
        }
        $verified = (int)($row['activated_on'] ?? 0) > 0;
        return $purpose === 'activate' ? !$verified && !empty($row['disable']) : $verified && empty($row['disable']);
    }

    public function lock(int $id, string $purpose = 'reset'): array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM fe_users WHERE uid=? AND pid=? AND deleted=0 AND tx_polskiberlin_email IS NOT NULL FOR UPDATE', [$id, $this->pid()]);
        if (!$row || !self::permitsToken($row, $purpose)) {
            throw new \DomainException('Konto jest niedostępne. Zaloguj się ponownie.');
        }
        return $row;
    }

    /** Blokada obejmuje także tworzenie i rotację sesji przez natywny login. */
    public function withLoginLock(string $email, callable $login): ResponseInterface
    {
        return $this->db()->transactional(function (Connection $db) use ($email, $login): ResponseInterface {
            $db->fetchAssociative('SELECT uid FROM fe_users WHERE pid=? AND username=? AND deleted=0 FOR UPDATE',
                [$this->pid(), $email]);
            return $login();
        });
    }

    public static function deleteCredentials(\Doctrine\DBAL\Connection $db, int $id): void
    {
        $db->delete(self::TOKENS, ['fe_user' => $id]);
        $db->delete(self::SESSIONS, ['ses_userid' => $id]);
        $db->delete('fe_sessions', ['ses_userid' => $id]);
    }

    public function setBackendDisabled(int $id, bool $disabled): bool
    {
        $db = $this->db();
        $entry = $db->select(['pid', self::EMAIL], 'fe_users', ['uid' => $id, 'deleted' => 0])->fetchAssociative();
        if (!$entry || empty($entry[self::EMAIL]) || (int)$entry['pid'] !== $this->pid()) {
            return false;
        }
        return $db->transactional(function (Connection $db) use ($id, $disabled, $entry): bool {
            $key = ['uid' => $id, 'pid' => (int)$entry['pid'], 'deleted' => 0];
            $row = $db->fetchAssociative('SELECT disable,activated_on,tx_polskiberlin_email FROM fe_users WHERE uid=? AND pid=? AND deleted=0 FOR UPDATE',
                [$id, $key['pid']]);
            if (!$row || empty($row[self::EMAIL])) {
                return true;
            }
            if (!$disabled && (int)$row['activated_on'] === 0) {
                // Konto bez potwierdzonego adresu nadal wymaga pierwszej aktywacji.
                return true;
            }
            $db->update('fe_users', ['disable' => (int)$disabled, 'felogin_forgotHash' => ''], $key);
            self::deleteCredentials($db, $id);
            return true;
        });
    }
}
