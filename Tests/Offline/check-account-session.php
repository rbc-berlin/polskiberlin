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

use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Psr\Http\Server\RequestHandlerInterface;
use Rbc\Polskiberlin\Account\{AccountScope, LoginScope, SessionMiddleware};
use TYPO3\CMS\Core\Http\{Response, ServerRequest};
use TYPO3\CMS\Core\Session\UserSession;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Frontend\Authentication\{FrontendUserAuthentication, ModifyResolvedFrontendGroupsEvent};

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require $argv[1] ?? throw new RuntimeException('Podaj ścieżkę do vendor/autoload.php testowego TYPO3.');
foreach (['Backend/PortalScope', 'Account/AccountScope', 'Account/LoginScope', 'Account/SessionMiddleware'] as $class) {
    require_once __DIR__ . '/../../Classes/' . $class . '.php';
}

// Test korzysta z obiektów request, event i sesji TYPO3. Stan pozostaje w pamięci procesu CLI.
final class TrialUser extends FrontendUserAuthentication
{
    public function __construct(array $record, bool $remember, int $expires)
    {
        $this->user = $record;
        $this->userSession = UserSession::createFromRecord('test', ['ses_userid' => $record['uid'], 'ses_permanent' => $remember]);
        $this->userSession->set('pb-account-expires', $expires);
    }

    public function setAndSaveSessionData($key, $data)
    {
        $this->userSession->set($key, $data);
    }

    public function logoff()
    {
        $this->user = null;
    }
}

$count = 0;
$check = static function (bool $condition, string $label) use (&$count): void {
    if (!$condition) {
        throw new RuntimeException($label);
    }
    ++$count;
};

$portal = new Site('polskiberlin', 1, ['base' => 'https://example.invalid/portal/', 'settings' => ['polskiberlin' => ['account' => ['usersPid' => 1684]]]]);
$other = new Site('test-other', 2, ['base' => 'https://example.invalid/other/']);
$conf = ['FE' => ['cookieName' => 'test_fe', 'sessionTimeout' => 900], 'SYS' => ['session' => ['FE' => ['options' => ['table' => 'fe_sessions']]]]];
$GLOBALS['TYPO3_CONF_VARS'] = $conf;
$portalUser = ['uid' => 1, 'pid' => 1684, AccountScope::EMAIL => 'fixture@example.invalid', 'activated_on' => time()];
$otherUser = ['uid' => 2, 'pid' => 11];
$request = new ServerRequest('https://example.invalid/portal/login', 'POST');
$listener = (new ReflectionClass(LoginScope::class))->newInstanceWithoutConstructor();

$session = static function (Site $site, array $record, bool $remember, int $expires) use ($request, $listener): array {
    $user = new TrialUser($record, $remember, $expires);
    $event = new ModifyResolvedFrontendGroupsEvent($user, [['uid' => 7]], $request->withAttribute('site', $site));
    $listener->checkSession($event);
    return [$user->user, $event->getGroups(), (int)$user->getSessionData('pb-account-expires')];
};
$now = time();
foreach ([[$portal, $otherUser], [$other, $portalUser], [$portal, array_replace($portalUser, ['pid' => 11])]] as [$site, $record]) {
    [$user, $groups] = $session($site, $record, false, 0);
    $check($user === null && $groups === [], 'Odrzucenie konta i grup spoza zakresu');
}
[$user, $groups, $expires] = $session($other, $otherUser, false, 0);
$check($user === $otherUser && count($groups) === 1 && $expires === 0, 'Obsługa własnego użytkownika innej witryny');
[$user, , $expires] = $session($portal, $portalUser, true, 0);
$check($user === $portalUser && $expires >= $now + 2592000 && $expires <= time() + 2592000, 'Pierwszy zapis 30 dni');
[, , $expires] = $session($portal, $portalUser, true, $now + 300);
$check($expires === $now + 300, 'Stała data wygaśnięcia zapamiętanej sesji');
[, , $expires] = $session($portal, $portalUser, false, $now + 300);
$check($expires >= $now + 900 && $expires <= time() + 900, 'Odnowienie zwykłej sesji');
[$user, $groups] = $session($portal, $portalUser, true, $now - 1);
$check($user === null && $groups === [], 'Wygaśnięcie sesji przed ustaleniem uprawnień FE');

$middleware = new SessionMiddleware((new ReflectionClass(AccountScope::class))->newInstanceWithoutConstructor());
$handler = new class implements RequestHandlerInterface {
    public bool $fail = false;
    public array $seen = [];
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $conf = $GLOBALS['TYPO3_CONF_VARS'];
        $this->seen = [$conf['FE']['cookieName'], $conf['SYS']['session']['FE']['options']['table']];
        if ($this->fail) {
            throw new RuntimeException('Próba wyjątku');
        }
        return new Response();
    }
};
foreach ([[$other, ['test_fe', 'fe_sessions']], [$portal, ['pb_fe_session', AccountScope::SESSIONS]]] as [$site, $expected]) {
    $middleware->process($request->withAttribute('site', $site), $handler);
    $check($handler->seen === $expected && $GLOBALS['TYPO3_CONF_VARS'] === $conf, 'Izolacja nazwy cookie i magazynu sesji');
}
$handler->fail = true;
try {
    $middleware->process($request->withAttribute('site', $portal), $handler);
    throw new LogicException('Oczekiwano wyjątku z obsługi żądania');
} catch (RuntimeException $error) {
    $check($error->getMessage() === 'Próba wyjątku' && $GLOBALS['TYPO3_CONF_VARS'] === $conf, 'Przywrócenie konfiguracji po błędzie');
}
echo "PASS: $count prób sesji FE i izolacji witryn.\n";
