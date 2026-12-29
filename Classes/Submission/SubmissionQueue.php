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

namespace Rbc\Polskiberlin\Submission;

use Rbc\Polskiberlin\Backend\PortalScope;
use Rbc\Polskiberlin\Domain\Model\ContentSubmission as S;
use TYPO3\CMS\Core\Database\{Connection, ConnectionPool};

final readonly class SubmissionQueue
{
    public const LOGIN_REQUIRED = 'Zaloguj się do polski.berlin, aby wysłać zgłoszenie.';

    public function __construct(private ConnectionPool $pool, private PortalScope $scope, private SubmissionPhotos $photos,
        private \Rbc\Polskiberlin\Account\AccountScope $accounts, private SubmissionSettings $settings) {}

    public function db(): Connection
    {
        return $this->pool->getConnectionForTable(S::TABLE);
    }

    public function pid(): int
    {
        return $this->scope->catalogPid('submission') ?: throw new \RuntimeException('Brak magazynu zgłoszeń witryny.');
    }

    public function store(array $data, array $uploads, bool $rights, string $requestKey, int $user): array
    {
        if ($user <= 0 && $this->settings->requiresLogin()) {
            throw new \DomainException(self::LOGIN_REQUIRED);
        }
        $db = $this->db();
        $pid = $this->pid();
        try {
            return $db->transactional(function () use ($db, $pid, $data, $uploads, $rights, $requestKey, $user) {
                if ($user > 0) {
                    // Ta sama blokada co przy E-07 zapobiega odtworzeniu powiązania po usunięciu konta.
                    $this->accounts->lock($user);
                }
                $now = time();
                $data['payload'][S::SOURCE_KEY] = $user > 0 ? 'account' : 'anonymous';
                $data['payload'] = json_encode($data['payload'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                $db->insert(S::TABLE, $data + ['pid' => $pid, 'crdate' => $now, 'tstamp' => $now,
                    'submitted_by_fe_user' => $user, 'request_key' => $requestKey]);
                $uid = (int)$db->lastInsertId();
                $file = $this->photos->receive($uploads, $rights);
                if ($file) {
                    $db->insert('sys_file_reference', ['pid' => $pid, 'uid_local' => $file->getUid(), 'uid_foreign' => $uid,
                        'tablenames' => S::TABLE, 'fieldname' => 'attachment_references', 'crdate' => $now, 'tstamp' => $now]);
                    $db->update(S::TABLE, ['attachment_references' => 1], ['pid' => $pid, 'uid' => $uid]);
                }
                return [$uid, true];
            });
        } catch (\Doctrine\DBAL\Exception\UniqueConstraintViolationException $error) {
            $uid = $db->select(['uid'], S::TABLE, ['pid' => $pid, 'request_key' => $requestKey])->fetchOne();
            if (!$uid) {
                throw $error;
            }
            return [(int)$uid, false];
        }
    }

    public function get(int $uid, bool $lock = false): array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM ' . S::TABLE . ' WHERE pid=? AND uid=?' . ($lock ? ' FOR UPDATE' : ''), [$this->pid(), $uid]);
        if (!$row) {
            throw new \DomainException('Nie znaleziono zgłoszenia w magazynie portalu.');
        }
        return $row;
    }
}
