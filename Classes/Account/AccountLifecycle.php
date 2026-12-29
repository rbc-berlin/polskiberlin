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

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Evoweb\SfRegister\Domain\Model\FrontendUser;
use Evoweb\SfRegister\Domain\Repository\FrontendUserRepository;
use Rbc\Polskiberlin\Domain\Model\ContentSubmission;
use Rbc\Polskiberlin\Frontend\PortalPages;
use Rbc\Polskiberlin\Submission\{PortalMail,SubmissionQueue};
use TYPO3\CMS\Core\Crypto\HashAlgo;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\RateLimiter\RateLimiterFactory;
use TYPO3\CMS\Core\Crypto\PasswordHashing\PasswordHashFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;

final readonly class AccountLifecycle
{
    public const GENERIC = 'Jeśli adres kwalifikuje się do tej operacji, otrzymasz wiadomość z dalszymi instrukcjami.';

    public function __construct(private AccountScope $scope, private PasswordHashFactory $hashes,
        private FrontendUserRepository $users, private PersistenceManagerInterface $persistence, private PortalMail $mail,
        private PortalPages $pages, private SubmissionQueue $queue, private RateLimiterFactory $limits, private HashService $hashService, private DefaultFrontendGroup $group) {}

    private function email(string $value): string
    {
        $value = strtolower(trim($value));
        if (strlen($value) > 254 || !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw new \DomainException('Wpisz poprawny adres e-mail.');
        }
        return $value;
    }

    private function acceptsRecipient(string $email): bool
    {
        $key = $this->hashService->hmac($email, 'polskiberlin-account-recipient', HashAlgo::SHA256);
        return $this->limits->createLimiter([
            'id' => 'polskiberlin-account-recipient', 'policy' => 'sliding_window', 'limit' => 6, 'interval' => '15 minutes',
        ], $key)->consume()->isAccepted();
    }

    private function password(array $input): string
    {
        $password = $input['password'] ?? '';
        AccountPassword::validate($password, $input['repeat'] ?? '');
        return $this->hashes->getDefaultHashInstance('FE')->getHashedPassword($password);
    }

    private function reauthenticate(array $user, string $password): void
    {
        if ($password === '' || strlen($password) > 1024 || !$this->hashes->get($user['password'], 'FE')->checkPassword($password, $user['password'])) {
            throw new \DomainException('Sprawdź aktualne hasło i spróbuj ponownie.');
        }
    }

    public function requestPublic(Site $site, string $action, array $input): void
    {
        $email = $this->email($input['email'] ?? '');
        if (!$this->acceptsRecipient($email)) {
            return;
        }
        $pid = $this->scope->pid();
        $db = $this->scope->db();
        try {
            $db->transactional(function () use ($site, $action, $input, $email, $pid, $db) {
                if ($action === 'register') {
                    if (($input['terms'] ?? '') !== '1') {
                        throw new \DomainException('Aby utworzyć konto, zaakceptuj regulamin.');
                    }
                    $hash = $this->password($input);
                    if ($db->select(['uid'], 'fe_users', ['pid' => $pid, 'username' => $email, 'deleted' => 0])->fetchOne()) {
                        return;
                    }
                    $user = new FrontendUser();
                    $user->setPid($pid);
                    $user->setUsername($email);
                    $user->setEmail($email);
                    $user->setPassword($hash);
                    $user->setDisable(true);
                    $user->setGtc(true);
                    $this->users->add($user);
                    $this->persistence->persistAll();
                    $id = (int)$user->getUid();
                    $db->update('fe_users', [AccountScope::EMAIL => $email], ['pid' => $pid, 'uid' => $id]);
                    $this->issue($site, $id, 'activate', $email);
                    return;
                }
                $purpose = $action === 'resend' ? 'activate' : 'reset';
                $row = $db->fetchAssociative('SELECT * FROM fe_users WHERE pid=? AND tx_polskiberlin_email=? AND deleted=0 FOR UPDATE',
                    [$pid, $email]);
                if ($row && $row['email'] === $email && AccountScope::permitsToken($row, $purpose)) {
                    $this->issue($site, (int)$row['uid'], $purpose, $email);
                }
            });
        } catch (UniqueConstraintViolationException) {
            // Równoczesna rejestracja otrzymuje ten sam komunikat.
        }
    }

    private function issue(Site $site, int $id, string $purpose, string $recipient): void
    {
        $token = bin2hex(random_bytes(32));
        $minutes = $purpose === 'activate' ? 60 : 20;
        $db = $this->scope->db();
        $key = ['fe_user' => $id, 'purpose' => $purpose];
        $db->delete(AccountScope::TOKENS, $key);
        $db->insert(AccountScope::TOKENS, $key + ['digest' => hash('sha256', $token), 'expires' => time() + $minutes * 60,
            'pending_email' => $purpose === 'email' ? $recipient : '']);
        // Fragment nie trafia do logu dostępowego Apache ani nagłówka Referer.
        $link = $this->pages->url($site, '/login', [], true) . '#potwierdz=' . $purpose . '.' . $token;
        $this->mail->account($recipient, $purpose, $link, $minutes);
    }

    public function settings(Site $site, int $id, string $action, array $input): void
    {
        $this->scope->db()->transactional(function () use ($site, $id, $action, $input) {
            $user = $this->scope->lock($id);
            $db = $this->scope->db();
            $key = ['uid' => $id, 'pid' => $this->scope->pid()];
            if ($action === 'profile') {
                $fields = [];
                foreach (['first_name', 'last_name'] as $field) {
                    $value = trim($input[$field] ?? '');
                    if (mb_strlen($value) > 50 || preg_match('/[[:cntrl:]]/u', $value)) {
                        throw new \DomainException('Wpisz imię i nazwisko w osobnych polach, maksymalnie po 50 znaków.');
                    }
                    $fields[$field] = $value;
                }
                $db->update('fe_users', $fields + ['tstamp' => time()], $key);
                return;
            }
            $this->reauthenticate($user, $input['current'] ?? '');
            if ($action === 'password') {
                $db->update('fe_users', ['password' => $this->password($input), 'tstamp' => time(), 'felogin_forgotHash' => ''], $key);
                self::revoke($db, $id);
            } elseif ($action === 'email') {
                $email = $this->email($input['email'] ?? '');
                if ($this->acceptsRecipient($email) && !$db->select(['uid'], 'fe_users', ['pid' => $key['pid'], 'deleted' => 0, 'username' => $email])->fetchOne()) {
                    $this->issue($site, $id, 'email', $email);
                }
            } elseif ($action === 'delete' && ($input['accept_delete'] ?? '') === '1') {
                $this->issue($site, $id, 'delete', $user['email']);
            } else {
                throw new \DomainException('Potwierdź, że rozumiesz skutki trwałego usunięcia konta.');
            }
        });
    }

    public function confirm(string $purpose, string $token, array $input): int
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token) || !in_array($purpose, ['activate','reset','delete','email'], true)) {
            throw new \DomainException('Link jest nieprawidłowy.');
        }
        $db = $this->scope->db();
        return $db->transactional(function () use ($db, $purpose, $token, $input) {
            $key = ['digest' => hash('sha256', $token), 'purpose' => $purpose];
            $id = (int)$db->select(['fe_user'], AccountScope::TOKENS, $key)->fetchOne();
            if (!$id) {
                throw new \DomainException('Link wygasł lub został już użyty.');
            }
            $user = $this->scope->lock($id, $purpose);
            $row = $db->fetchAssociative('SELECT * FROM tx_polskiberlin_accounttoken WHERE digest=? AND purpose=? AND fe_user=? FOR UPDATE',
                [$key['digest'], $purpose, $id]);
            if (!$row || (int)$row['expires'] <= time()) {
                throw new \DomainException('Link wygasł lub został już użyty.');
            }
            $owner = ['uid' => $id, 'pid' => $this->scope->pid()];
            if ($purpose === 'delete') {
                if (($input['final_delete'] ?? '') !== '1') {
                    throw new \DomainException('Zaznacz końcowe potwierdzenie usunięcia.');
                }
                self::eraseConfirmedAccount($db, $id, $owner['pid'], $this->scope->pid('interactionsPid'), $this->queue->pid());
            } else {
                $fields = match ($purpose) {
                    'activate' => ['disable' => 0, 'activated_on' => time()],
                    'reset' => ['password' => $this->password($input)],
                    'email' => ['email' => $row['pending_email'], 'username' => $row['pending_email'], AccountScope::EMAIL => $row['pending_email']],
                };
                if ($purpose === 'activate') {
                    if (($input['activate_new'] ?? '') === '1') {
                        $fields['password'] = $this->password([
                                'password' => $input['activation_password'] ?? '',
                            'repeat' => $input['activation_repeat'] ?? '',
                        ]);
                    } else {
                        $this->reauthenticate($user, $input['current'] ?? '');
                    }
                }
                if ($purpose === 'activate') {
                    $fields['usergroup'] = $this->group->append($user['usergroup'], $this->group->configuredUid());
                }
                $db->update('fe_users', $fields + ['tstamp' => time(), 'felogin_forgotHash' => ''], $owner);
                self::revoke($db, $id);
            }
            return $id;
        });
    }

    /** Wywoływane po sprawdzeniu tokenu i zablokowaniu konta w tej samej transakcji. */
    private static function eraseConfirmedAccount(Connection $db, int $id, int $usersPid, int $interactionsPid, int $submissionsPid): void
    {
        foreach (AccountScope::INTERACTIONS as $table) {
            $db->delete($table, ['fe_user' => $id, 'pid' => $interactionsPid]);
        }
        $db->update(ContentSubmission::TABLE, ['submitted_by_fe_user' => 0], ['submitted_by_fe_user' => $id, 'pid' => $submissionsPid]);
        $db->delete('sys_history', ['tablename' => 'fe_users', 'recuid' => $id]);
        $db->delete('sys_history', ['usertype' => 'FE', 'userid' => $id]);
        $db->delete('sys_log', ['tablename' => 'fe_users', 'recuid' => $id]);
        $db->delete('sys_refindex', ['tablename' => 'fe_users', 'recuid' => $id]);
        $db->delete('sys_refindex', ['ref_table' => 'fe_users', 'ref_uid' => $id]);
        self::revoke($db, $id);
        $db->delete('fe_users', ['uid' => $id, 'pid' => $usersPid]);
    }

    private static function revoke(Connection $db, int $id): void
    {
        AccountScope::deleteCredentials($db, $id);
    }
}
