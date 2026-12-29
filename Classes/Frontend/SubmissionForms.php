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

namespace Rbc\Polskiberlin\Frontend;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Rbc\Polskiberlin\Backend\CatalogValidation;
use Rbc\Polskiberlin\Backend\PortalScope;
use Rbc\Polskiberlin\Domain\Model\ContentSubmission as S;
use Rbc\Polskiberlin\Account\AccountScope;
use Rbc\Polskiberlin\Submission\{FormGuard, PortalMail, SubmissionCatalog, SubmissionInput, SubmissionQueue, SubmissionSettings};
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Locking\LockFactory;

final readonly class SubmissionForms
{
    public function __construct(private FormGuard $guard, private SubmissionQueue $queue, private SubmissionCatalog $catalog,
        private PortalMail $mail, private PortalPages $pages, private CacheManager $cache, private LockFactory $locks,
        private LoggerInterface $logger, private AccountScope $accountScope, private SubmissionSettings $settings,
        private CatalogValidation $validation) {}

    public function view(ServerRequestInterface $request, string $slug): array
    {
        $session = $request->getAttribute('frontend.user');
        $contact = $slug === '/kontakt';
        $post = $request->getMethod() === 'POST';
        $input = $post ? (array)$request->getParsedBody() : $request->getQueryParams();
        $kind = is_string($input['kind'] ?? null) && isset(S::TYPES[$input['kind']]) ? $input['kind'] : 'event';
        $id = filter_var($input['target'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999999999]]) ?: 0;
        $mode = ($input['action'] ?? '') === 'correction' || $id ? 'correction' : 'create';
        $site = $request->getAttribute('site');
        $owner = !$contact ? $this->accountScope->current($request) : 0;
        if (!$contact && $owner === 0 && $this->settings->requiresLogin()) {
            return [
                'loginRequired' => true,
                'loginUrl' => $this->pages->url($site, '/login', ['submission' => "submit:$kind:$mode:$id"]),
                'registerUrl' => $this->pages->url($site, '/rejestracja'),
            ];
        }
        $view = ['contact' => $contact, 'kind' => $kind, 'action' => $mode, 'types' => S::TYPES, 'districts' => PortalScope::DISTRICTS,
            'url' => $this->pages->url($request->getAttribute('site'), $slug),
            'venue' => $post && is_array($input['venue'] ?? null) ? array_filter($input['venue'], 'is_string') : [],
            'target' => $id ?: '', 'values' => $post ? array_filter($input, 'is_string') : [],
            'terms' => $post && is_array($input['terms'] ?? null) ? array_values(array_filter(array_slice($input['terms'], 0, 50), 'is_array')) : [],
            'selectedDistricts' => $post && is_array($input['districts'] ?? null) ? array_fill_keys(array_filter($input['districts'], 'is_string'), true) : []];
        if (!$post && $owner > 0) {
            $profile = $session->user;
            $view['values']['email'] = $profile['email'] ?? '';
            $view['values']['contact_name'] = trim(($profile['first_name'] ?? '') . ' ' . ($profile['last_name'] ?? ''));
        }
        $view['terms'] = $view['terms'] ?: [[]];
        try {
            $canonical = '';
            if ($post) {
                $key = $this->guard->verify($request, $input, $slug);
                if (($input['privacy_accepted'] ?? '') !== '1') {
                    throw new \DomainException('Aby wysłać formularz, zaakceptuj politykę prywatności serwisu polski.berlin.');
                }
            }
            if ($id) {
                $title = $this->catalog->title($kind, $id);
                $canonical = $this->pages->detail($request->getAttribute('site'), $kind, $id, true);
                $view += ['targetTitle' => $title, 'canonical' => $canonical];
                $view['values']['subject'] ??= 'Zgłoś błąd: ' . $title;
            }
            if ($post && $contact) {
                $name = SubmissionInput::field($input, 'contact_name', 'Twoje imię', 120, true);
                if (strpbrk($name, "\r\n\t") !== false) {
                    throw new \DomainException('Wpisz imię w jednym wierszu.');
                }
                $email = SubmissionInput::email($input, 'email', 'Twój e-mail');
                $subject = SubmissionInput::field($input, 'subject', 'Temat', 250, true);
                if (strpbrk($subject, "\r\n") !== false) {
                    throw new \DomainException('Wpisz temat w jednym wierszu.');
                }
                $message = SubmissionInput::field($input, 'message', 'Wiadomość', 6000, true);
                $lock = $this->locks->createLocker('pb-contact-' . $key);
                $lock->acquire();
                try {
                    $cache = $this->cache->getCache('hash');
                    if (!$cache->has($key)) {
                        $this->mail->contact($name, $email, $subject, $message, $canonical);
                        $cache->set($key, true, [], 7500);
                    }
                } finally {
                    $lock->release();
                }
                $view['success'] = 'Wiadomość została wysłana do redakcji.';
            } elseif ($post) {
                $data = SubmissionInput::parse($input, $this->validation);
                if ($data['action'] === 'correction') {
                    $data['payload']['name'] = $this->catalog->title($data['submission_type'], $data['target_uid']);
                    foreach (['proposed_name' => 200, 'proposed_description' => 6000] as $field => $max) {
                        $data['payload'][$field] = SubmissionInput::field($input, $field, 'Proponowana treść', $max);
                    }
                }
                // PHP usuwa plik tymczasowy przy błędzie uploadu, więc normalizacja PSR-7 pomija go całkowicie.
                $uploadError = $_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE;
                if (!in_array($uploadError, [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE], true)) {
                    throw new \DomainException('Nie udało się przesłać zdjęcia. Maksymalny rozmiar to 5 MB.');
                }
                [$uid, $created] = $this->queue->store($data, $request->getUploadedFiles(), ($input['rights'] ?? '') === '1',
                    $key, $owner);
                if ($created) {
                    try {
                        $this->mail->submission($uid, $data);
                    } catch (\Throwable $e) {
                        $this->logger->error('Nie wysłano powiadomienia o zgłoszeniu.', ['uid' => $uid, 'error' => $e::class]);
                    }
                }
                $view['success'] = 'Redakcja otrzymała zgłoszenie nr ' . $uid . '. Dziękujemy!';
            }
        } catch (\DomainException $e) {
            $view['error'] = $e->getMessage();
        } catch (\Throwable $e) {
            $this->logger->error('Błąd formularza polski.berlin.', ['error' => $e::class, 'code' => $e->getCode()]);
            $view['error'] = 'Nie udało się obsłużyć formularza. Spróbuj ponownie później.';
        }
        $view['token'] = $this->guard->token($session, $slug);
        return $view;
    }
}
