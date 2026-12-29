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

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception;
use Rbc\Polskiberlin\Account\{AccountLifecycle, AccountScope, InteractionCounts};
use Rbc\Polskiberlin\Backend\CatalogTca;
use Rbc\Polskiberlin\Domain\Model\ContentSubmission;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require $argv[1] ?? throw new RuntimeException('Podaj ścieżkę do vendor/autoload.php testowego TYPO3.');
foreach (['Backend/CatalogTca', 'Domain/Model/ContentSubmission', 'Account/AccountScope', 'Account/AccountLifecycle', 'Account/InteractionCounts'] as $class) {
    require_once __DIR__ . '/../../Classes/' . $class . '.php';
}

// Wyłącznie SQLite w pamięci. Wszystkie identyfikatory i wartości pochodzą z tej próby.
$db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
$tables = [
    'fe_users' => 'uid INTEGER PRIMARY KEY, pid INTEGER, deleted INTEGER DEFAULT 0, disable INTEGER DEFAULT 0, starttime INTEGER DEFAULT 0, endtime INTEGER DEFAULT 0, tx_polskiberlin_email TEXT',
    ContentSubmission::TABLE => 'pid INTEGER, submitted_by_fe_user INTEGER, contact TEXT, status TEXT, payload TEXT',
    'sys_history' => 'tablename TEXT, recuid INTEGER, usertype TEXT, userid INTEGER',
    'sys_log' => 'tablename TEXT, recuid INTEGER',
    'sys_refindex' => 'tablename TEXT, recuid INTEGER, ref_table TEXT, ref_uid INTEGER',
    AccountScope::TOKENS => 'fe_user INTEGER',
    AccountScope::SESSIONS => 'ses_userid INTEGER',
    'fe_sessions' => 'ses_userid INTEGER',
];
foreach (AccountScope::INTERACTIONS as $kind => $table) {
    $tables[$table] = "pid INTEGER, fe_user INTEGER, $kind INTEGER, PRIMARY KEY (fe_user,$kind)";
}
$tables[AccountScope::INTERACTIONS['event']] = 'pid INTEGER, fe_user INTEGER, event INTEGER, is_liked INTEGER, is_attending INTEGER, PRIMARY KEY (fe_user,event)';
foreach ([CatalogTca::EVENT, CatalogTca::ORGANIZATION, CatalogTca::PLACE, 'sys_file_reference'] as $table) {
    $tables[$table] = 'uid INTEGER PRIMARY KEY';
}
foreach ($tables as $table => $columns) {
    $db->executeStatement("CREATE TABLE $table ($columns)");
}
foreach ([1, 2] as $id) {
    $db->insert('fe_users', ['uid' => $id, 'pid' => 1684, AccountScope::EMAIL => "test-$id@example.invalid"]);
    foreach (AccountScope::INTERACTIONS as $kind => $table) {
        $flags = $kind === 'event' ? ['is_liked' => 1, 'is_attending' => 1] : [];
        $db->insert($table, ['pid' => 1685, 'fe_user' => $id, $kind => 1] + $flags);
    }
    $db->insert(ContentSubmission::TABLE, ['pid' => 1683, 'submitted_by_fe_user' => $id, 'contact' => 'fixture', 'status' => 'accepted',
        'payload' => json_encode([ContentSubmission::SOURCE_KEY => 'account'], JSON_THROW_ON_ERROR)]);
    $db->insert(AccountScope::TOKENS, ['fe_user' => $id]);
    foreach ([AccountScope::SESSIONS, 'fe_sessions'] as $table) {
        $db->insert($table, ['ses_userid' => $id]);
    }
    $db->insert('sys_history', ['tablename' => 'fe_users', 'recuid' => $id, 'usertype' => 'BE', 'userid' => 9]);
    $db->insert('sys_history', ['tablename' => 'pages', 'recuid' => 10, 'usertype' => 'FE', 'userid' => $id]);
    $db->insert('sys_log', ['tablename' => 'fe_users', 'recuid' => $id]);
    $db->insert('sys_refindex', ['tablename' => 'fe_users', 'recuid' => $id, 'ref_table' => 'pages', 'ref_uid' => 10]);
    $db->insert('sys_refindex', ['tablename' => 'pages', 'recuid' => 10, 'ref_table' => 'fe_users', 'ref_uid' => $id]);
}
foreach ([['disable' => 1], ['deleted' => 1], ['starttime' => 101], ['endtime' => 100], ['pid' => 999],
    [AccountScope::EMAIL => null], [AccountScope::EMAIL => ''], []] as $index => $fields) {
    $id = $index + 3;
    $db->insert('fe_users', $fields + ['uid' => $id, 'pid' => 1684, AccountScope::EMAIL => "test-$id@example.invalid"]);
    foreach (AccountScope::INTERACTIONS as $kind => $table) {
        $flags = $kind === 'event' ? ['is_liked' => 1, 'is_attending' => 1] : [];
        $db->insert($table, ['pid' => $fields === [] ? 999 : 1685, 'fe_user' => $id, $kind => 1] + $flags);
    }
}
$counts = static fn(string $kind, int $id = 1): array => InteractionCounts::forRecord($db, 1684, 1685, $kind, $id, 100);
foreach (AccountScope::INTERACTIONS as $kind => $table) {
    if ($counts($kind)['like'] !== '2 polubienia' || $counts($kind, 2)['like'] !== '0 polubień') {
        throw new RuntimeException('Agregat musi obejmować wyłącznie dwa aktywne konta i właściwy rekord.');
    }
}
$eventTable = AccountScope::INTERACTIONS['event'];
$db->update($eventTable, ['is_attending' => 0], ['fe_user' => 1, 'event' => 1]);
if ($counts('event') !== ['like' => '2 polubienia', 'attend' => '1 deklaracja udziału']) {
    throw new RuntimeException('Cofnięcie udziału nie może zmienić liczby polubień.');
}
$db->insert(ContentSubmission::TABLE, ['pid' => 999, 'submitted_by_fe_user' => 1, 'contact' => 'foreign', 'status' => 'accepted']);
foreach ([CatalogTca::EVENT, CatalogTca::ORGANIZATION, CatalogTca::PLACE, 'sys_file_reference'] as $table) {
    $db->insert($table, ['uid' => 1]);
}

// Prywatna operacja wymaga zweryfikowanego właściciela. W aplikacji wywołuje ją wyłącznie confirm().
$erase = new ReflectionMethod(AccountLifecycle::class, 'eraseConfirmedAccount');
$run = static fn() => $db->transactional(static fn() => $erase->invoke(null, $db, 1, 1684, 1685, 1683));
$snapshot = static function () use ($db, $tables): array {
    $rows = [];
    foreach (array_keys($tables) as $table) {
        $rows[$table] = $db->fetchAllAssociative("SELECT * FROM $table ORDER BY rowid");
    }
    return $rows;
};
$before = $snapshot();
$db->executeStatement("CREATE TRIGGER fail_last BEFORE DELETE ON fe_users BEGIN SELECT RAISE(ABORT, 'fixture'); END");
try {
    $run();
    throw new RuntimeException('Oczekiwano przerwania ostatniego zapisu.');
} catch (Exception) {
    if ($snapshot() !== $before) {
        throw new RuntimeException('Niepełne wycofanie usuwania E-07.');
    }
}
$db->executeStatement('DROP TRIGGER fail_last');
$run();
$expected = $before;
foreach (['fe_users', ...array_values(AccountScope::INTERACTIONS), AccountScope::TOKENS, AccountScope::SESSIONS, 'fe_sessions', 'sys_log'] as $table) {
    $expected[$table] = array_slice($before[$table], 1);
}
foreach (['sys_refindex', 'sys_history'] as $table) {
    $expected[$table] = array_slice($before[$table], 2);
}
$expected[ContentSubmission::TABLE][0]['submitted_by_fe_user'] = 0;
if ($snapshot() !== $expected) {
    throw new RuntimeException('Zakres usunięcia odbiega od E-07 i E-03.');
}
foreach (AccountScope::INTERACTIONS as $kind => $table) {
    if ($counts($kind)['like'] !== '1 polubienie') {
        throw new RuntimeException('Licznik musi uwzględnić usunięcie konta zgodnie z E-07.');
    }
}
$db->executeStatement('CREATE UNIQUE INDEX fixture_email_unique ON fe_users (tx_polskiberlin_email)');
$db->insert('fe_users', ['uid' => 999, 'pid' => 1684, AccountScope::EMAIL => $before['fe_users'][0][AccountScope::EMAIL]]);
if ((int)$db->fetchOne('SELECT COUNT(*) FROM fe_users WHERE tx_polskiberlin_email=?', [$before['fe_users'][0][AccountScope::EMAIL]]) !== 1) {
    throw new RuntimeException('E-07 musi zwolnić poprzedni adres do ponownej rejestracji.');
}
echo "PASS: E-07 i E-03, wycofanie transakcji, zwolnienie adresu oraz agregaty trzech typów.\n";
