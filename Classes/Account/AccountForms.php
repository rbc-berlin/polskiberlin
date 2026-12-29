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

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Rbc\Polskiberlin\Backend\PortalScope;
use Rbc\Polskiberlin\Frontend\PortalPages;
use Rbc\Polskiberlin\Submission\FormGuard;
use Rbc\Polskiberlin\Submission\SubmissionInput;
use TYPO3\CMS\Core\Context\{Context,SecurityAspect};
use TYPO3\CMS\Core\Security\RequestToken;

final readonly class AccountForms
{
    public function __construct(private AccountScope $scope, private AccountLifecycle $accounts, private PrivateInteractions $interactions,
        private DashboardQuery $dashboard, private FormGuard $guard, private PortalPages $pages, private Context $context,
        private LoggerInterface $logger) {}

    public function view(ServerRequestInterface $request, string $slug): array
    {
        $site = $request->getAttribute('site');
        $session = $request->getAttribute('frontend.user');
        $owner = $this->scope->current($request);
        $view = ['slug' => $slug, 'url' => $this->pages->url($site, $slug), 'logged' => $owner > 0];
        $view['passwordPattern'] = AccountPassword::PATTERN;
        $view['passwordRequirements'] = AccountPassword::REQUIREMENTS;
        $post = array_filter((array)$request->getParsedBody(), 'is_string');
        $action = $post['pb_action'] ?? '';
        $publicMail = ($slug === '/rejestracja' && in_array($action, ['resend', 'register'], true))
            || ($slug === '/login' && $action === 'recover');
        try {
            if ($request->getMethod() === 'POST' && $action !== '') {
                $bucket = match (true) {
                    $slug === '/konto' && $owner > 0 && $action === 'interaction' => 'interactions-' . $owner,
                    $slug === '/konto' && $owner > 0 => 'settings-' . $owner,
                    $action === 'confirm' => 'account-confirm',
                    default => 'account-mail',
                };
                $this->guard->verify($request, $post, $slug, $bucket, $action === 'interaction' && $owner ? 120 : 12);
                if ($publicMail) {
                    $this->accounts->requestPublic($site, $action, $post);
                    $view['message'] = AccountLifecycle::GENERIC;
                } elseif ($slug === '/login' && $action === 'confirm') {
                    $purpose = $post['purpose'] ?? '';
                    $id = $this->accounts->confirm($purpose, $post['proof'] ?? '', $post);
                    $view['confirmed'] = $purpose;
                    $view['message'] = match ($purpose) {
                        'activate' => 'Konto jest aktywne. Możesz się zalogować.', 'reset' => 'Hasło zostało zmienione.',
                        'email' => 'Nowy adres e-mail został potwierdzony.', 'delete' => 'Twoje konto i prywatne interakcje zostały trwale usunięte.',
                    };
                    if ($owner === $id) {
                        $session->logoff();
                        $owner = 0;
                    }
                } elseif ($slug === '/konto' && $owner) {
                    if ($action === 'interaction' && in_array($post['on'] ?? '', ['0','1'], true)) {
                        $kind = $post['kind'] ?? '';
                        $target = (int)($post['target'] ?? 0);
                        $result = $this->interactions->save($owner, $kind, $target, $post['flag'] ?? '', $post['on'] === '1');
                        $view['result'] = json_encode($result, JSON_THROW_ON_ERROR);
                        $view['message'] = 'Zapisano zmianę.';
                    } elseif ($action === 'logout') {
                        $session->logoff();
                        $owner = 0;
                        $view['message'] = 'Wylogowano.';
                    } elseif (in_array($action, ['profile','password','email','delete'], true)) {
                        $this->accounts->settings($site, $owner, $action, $post);
                        $view['message'] = match ($action) {
                            'profile' => 'Zapisano dane.', 'password' => 'Hasło zmienione. Zaloguj się ponownie.',
                            'email' => AccountLifecycle::GENERIC, 'delete' => 'Wysłaliśmy link do końcowego potwierdzenia.',
                        };
                        if ($action === 'password') {
                            $session->logoff();
                            $owner = 0;
                        }
                    } else {
                        throw new \DomainException('Nieznana operacja konta.');
                    }
                } else {
                    throw new \DomainException('Zaloguj się, aby kontynuować.');
                }
            } elseif ($slug === '/login' && ($post['logintype'] ?? '') === 'login' && !$owner) {
                $view['error'] = 'Nie udało się zalogować. Sprawdź adres e-mail, hasło i aktywację konta.';
            }
        } catch (\DomainException $e) {
            $view['error'] = $e->getMessage();
        } catch (UniqueConstraintViolationException) {
            $view['error'] = 'Nie można użyć tego adresu.';
        } catch (\Throwable $e) {
            $this->logger->error('Operacja konta polski.berlin nie powiodła się.', ['type' => $e::class, 'code' => $e->getCode()]);
            if ($publicMail) {
                $view['message'] = AccountLifecycle::GENERIC;
            } else {
                $view['error'] = 'Operacja jest chwilowo niedostępna. Spróbuj ponownie.';
            }
        }
        $view['logged'] = $owner > 0;
        $view['token'] = $this->guard->token($session, $slug);
        if ($slug === '/login') {
            $submissionIntent = $post['intent'] ?? $request->getQueryParams()['submission'] ?? null;
            $context = SubmissionInput::returnContext($submissionIntent);
            if ($context !== null) {
                $view['intent'] = $submissionIntent;
                $view['submissionReturn'] = $this->pages->url($site, '/dodaj', $context);
            }
            $view['loginToken'] = RequestToken::create('core/user-auth/fe')->withParams(['pbSite' => PortalScope::SITE, 'pid' => (string)$this->scope->pid()])
                ->toHashSignedJwt(SecurityAspect::provideIn($this->context)->provideNonce());
        }
        if ($slug === '/konto' && $owner) {
            $params = $request->getQueryParams();
            if ($request->getHeaderLine('X-PolskiBerlin-Interaction') !== '1' || $action !== 'interaction' || $request->getMethod() !== 'POST') {
                $view += $this->dashboard->view($site, $owner, DashboardQuery::tab($params['tab'] ?? null), $params);
            } else {
                $view['resultOnly'] = true;
            }
        }
        return $view;
    }

    public function detail(ServerRequestInterface $request, string $kind, int $id): array
    {
        $site = $request->getAttribute('site');
        $owner = $this->scope->current($request);
        return ['logged' => $owner > 0, 'kind' => $kind, 'id' => $id, 'login' => $this->pages->url($site, '/login'),
            'url' => $this->pages->url($site, '/konto'), 'state' => $owner ? $this->interactions->state($owner, $kind, $id) : [],
            'counts' => $this->interactions->counts($kind, $id),
            'token' => $owner ? $this->guard->token($request->getAttribute('frontend.user'), '/konto') : ''];
    }
}
