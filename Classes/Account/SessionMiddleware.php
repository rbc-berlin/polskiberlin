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

use Psr\Http\Message\{ResponseInterface,ServerRequestInterface};
use Psr\Http\Server\{MiddlewareInterface,RequestHandlerInterface};
use Rbc\Polskiberlin\Backend\PortalScope;
use TYPO3\CMS\Core\Site\Entity\Site;

final class SessionMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly AccountScope $scope) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site || $site->getIdentifier() !== PortalScope::SITE) {
            return $handler->handle($request);
        }
        // TYPO3 odczytuje te opcje przy tworzeniu sesji, uwierzytelnianiu i zapisie cookie.
        $conf = &$GLOBALS['TYPO3_CONF_VARS'];
        $previous = $conf['FE'];
        $backend = $conf['SYS']['session']['FE'];
        $conf['FE'] = array_replace($previous, ['cookieName' => 'pb_fe_session', 'cookieSameSite' => 'lax',
            'checkFeUserPid' => true, 'permalogin' => 0, 'lifetime' => 2592000]);
        $conf['SYS']['session']['FE']['options']['table'] = AccountScope::SESSIONS;
        try {
            $post = (array)$request->getParsedBody();
            $query = $request->getQueryParams();
            unset($query['logintype']);
            // Wylogowanie odbywa się w ustawieniach po weryfikacji tokenu CSRF.
            if ($request->getMethod() !== 'POST' || ($post['logintype'] ?? '') !== 'login'
                || rtrim($request->getUri()->getPath(), '/') !== rtrim($site->getBase()->getPath(), '/') . '/login') {
                unset($post['logintype']);
            } elseif (is_string($post['user'] ?? null)) {
                $post['user'] = strtolower(trim($post['user']));
            }
            $request = $request->withParsedBody($post)->withQueryParams($query);
            $login = $post['user'] ?? null;
            $response = isset($post['logintype']) && is_string($login) && strlen($login) <= 254
                && filter_var($login, FILTER_VALIDATE_EMAIL)
                ? $this->scope->withLoginLock($login, static fn() => $handler->handle($request))
                : $handler->handle($request);
            if (isset($request->getCookieParams()['pb_fe_session']) || isset($post['logintype'])) {
                return $response->withHeader('Cache-Control', 'private, no-store');
            }
            return $response;
        } finally {
            $conf['FE'] = $previous;
            $conf['SYS']['session']['FE'] = $backend;
        }
    }
}
