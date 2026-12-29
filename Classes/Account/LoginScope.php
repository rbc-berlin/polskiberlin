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
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Authentication\Event\BeforeRequestTokenProcessedEvent;
use TYPO3\CMS\Core\Security\RequestToken;
use TYPO3\CMS\Frontend\Authentication\ModifyResolvedFrontendGroupsEvent;

final readonly class LoginScope
{
    public function __construct(private AccountScope $scope) {}

    #[AsEventListener(identifier: 'polskiberlin/login-pid')]
    public function __invoke(BeforeRequestTokenProcessedEvent $event): void
    {
        $token = $event->getRequestToken();
        if ($event->getUser()->loginType !== 'FE' || !$token instanceof RequestToken) {
            return;
        }
        $site = $event->getRequest()->getAttribute('site')?->getIdentifier();
        if ($site === PortalScope::SITE) {
            $pid = $this->scope->pid();
            if (($token->params['pbSite'] ?? '') !== PortalScope::SITE || (string)($token->params['pid'] ?? '') !== (string)$pid) {
                $event->setRequestToken(false);
                return;
            }
            $event->getUser()->checkPid = true;
            $event->getUser()->checkPid_value = $pid;
        } elseif (($token->params['pbSite'] ?? '') === PortalScope::SITE) {
            $event->setRequestToken(false);
        }
    }

    #[AsEventListener(identifier: 'polskiberlin/session-site')]
    public function checkSession(ModifyResolvedFrontendGroupsEvent $event): void
    {
        $user = $event->getUser();
        if (empty($user->user['uid'])) {
            return;
        }
        $site = $event->getRequest()->getAttribute('site');
        $onPortal = $site?->getIdentifier() === PortalScope::SITE;
        $portalAccount = !empty($user->user[AccountScope::EMAIL]);
        if (!$onPortal && !$portalAccount) {
            return;
        }
        // Odrzucenie przed utworzeniem aspektu FE zapobiega odziedziczeniu uprawnień.
        $expires = (int)$user->getSessionData('pb-account-expires');
        if (!$onPortal || !$portalAccount || (int)$user->user['pid'] !== (int)$site->getSettings()->get('polskiberlin.account.usersPid')
            || !AccountScope::permitsToken($user->user, 'reset')
            || ($expires > 0 && $expires <= time())) {
            $user->logoff();
            $event->setGroups([]);
            return;
        }
        $permanent = $user->getSession()->isPermanent();
        if (!$expires || !$permanent) {
            $lifetime = $permanent ? 2592000 : max(1, (int)$GLOBALS['TYPO3_CONF_VARS']['FE']['sessionTimeout']);
            $user->setAndSaveSessionData('pb-account-expires', time() + $lifetime);
        }
    }

}
