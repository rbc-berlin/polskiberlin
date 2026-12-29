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

use TYPO3\CMS\Core\Schema\{FieldTypeFactory, RelationMapBuilder, TcaSchemaBuilder, TcaSchemaFactory};
use Doctrine\DBAL\DriverManager;
use Rbc\Polskiberlin\Backend\{CatalogTca as T, PortalScope};
use Rbc\Polskiberlin\Domain\Event\EventTime;
use Rbc\Polskiberlin\Domain\Repository\CatalogSelection;
use TYPO3\CMS\Core\Database\{Connection, ConnectionPool};
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

if (PHP_SAPI !== 'cli') {
    exit;
}
$loader = require $argv[1] ?? throw new RuntimeException('Podaj ścieżkę do vendor/autoload.php testowego TYPO3.');
$loader->addPsr4('Rbc\\Polskiberlin\\', dirname(__DIR__, 2) . '/Classes');

final class EventFixtureConnection extends Connection
{
    public int $reads = 0;

    public function executeQuery(
        string $sql, array $params = [], array $types = [], ?\Doctrine\DBAL\Cache\QueryCacheProfile $qcp = null
    ): \Doctrine\DBAL\Result {
        ++$this->reads;
        return parent::executeQuery($sql, $params, $types, $qcp);
    }

    public function select(array $columns, string $tableName, array $identifiers = [], array $groupBy = [], array $orderBy = [], int $limit = 0, int $offset = 0)
    {
        return $this->executeQuery('SELECT uid FROM pages WHERE uid=?', [$identifiers['uid']]);
    }
}
readonly class EventFixtureSites extends SiteFinder
{
    public function __construct(private Site $site) {}
    public function getSiteByIdentifier(string $identifier): Site { return $this->site; }
    public function getSiteByPageId(int $pageId, ?array $rootLine = null, ?string $mountPointParameter = null): Site { return $this->site; }
}

$db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => EventFixtureConnection::class]);
$pool = new class ($db) extends ConnectionPool {
    public function __construct(private Connection $fixture) {}
    public function getConnectionForTable(string $tableName): Connection { return $this->fixture; }
};
$site = new Site(PortalScope::SITE, 1644, ['base' => 'https://example.invalid/', 'settings' => [
    'polskiberlin' => ['catalog' => ['eventPid' => 679, 'placePid' => 1681]],
]]);
$scope = new PortalScope(new EventFixtureSites($site), $pool);
$selection = (new ReflectionClass(CatalogSelection::class))->newInstanceWithoutConstructor();
foreach (['pool' => $pool, 'scope' => $scope] as $key => $service) {
    (new ReflectionProperty($selection, $key))->setValue($selection, $service);
}
$db->executeStatement('CREATE TABLE pages (uid INTEGER PRIMARY KEY)');
$db->executeStatement('INSERT INTO pages VALUES (679), (1681)');
$common = "uid INTEGER PRIMARY KEY, pid INTEGER, sys_language_uid INTEGER DEFAULT 0, hidden INTEGER DEFAULT 0,
    deleted INTEGER DEFAULT 0, district TEXT, address_visibility TEXT DEFAULT 'public', geo_precision TEXT DEFAULT 'exact'";
foreach ([T::EVENT, T::EVENT_OCCURRENCE, T::PLACE] as $table) {
    $GLOBALS['TCA'][$table]['columns'] = [
        'hidden' => ['config' => ['type' => 'check']], 'deleted' => ['config' => ['type' => 'check']],
    ];
    $GLOBALS['TCA'][$table]['ctrl'] = ['delete' => 'deleted', 'enablecolumns' => ['disabled' => 'hidden']];
}
$empty = static fn(string $class) => (new ReflectionClass($class))->newInstanceWithoutConstructor();
$schemas = new TcaSchemaFactory(new TcaSchemaBuilder($empty(RelationMapBuilder::class), new FieldTypeFactory()),
    'fixture', $empty(\TYPO3\CMS\Core\Cache\Frontend\PhpFrontend::class));
$schemas->rebuild($GLOBALS['TCA']);
$container = new \Symfony\Component\DependencyInjection\Container();
$container->set(TcaSchemaFactory::class, $schemas);
\TYPO3\CMS\Core\Utility\GeneralUtility::setContainer($container);
$db->executeStatement('CREATE TABLE ' . T::EVENT . " ($common, location_mode TEXT, default_place INTEGER,
    cancellation_status TEXT DEFAULT 'scheduled', format TEXT DEFAULT 'onsite', location_status TEXT DEFAULT 'known')");
$db->executeStatement('CREATE TABLE ' . T::EVENT_OCCURRENCE . " ($common, event INTEGER, starts_at INTEGER, ends_at INTEGER,
    location_mode TEXT, place_override INTEGER, occurrence_status TEXT DEFAULT 'scheduled')");
$db->executeStatement('CREATE TABLE ' . T::PLACE . " ($common)");
$db->executeStatement('INSERT INTO ' . T::PLACE . " (uid,pid,district) VALUES (4,1681,'pankow')");
$db->executeStatement('INSERT INTO ' . T::EVENT . " (uid,pid,district,location_mode,default_place) VALUES (1,679,'mitte','custom',4)");
$day = EventTime::parse('2027-03-28 00:00');
$next = EventTime::parse('2027-03-29 00:00');
$start = EventTime::parse('2027-03-28 18:00');
$db->executeStatement('INSERT INTO ' . T::EVENT_OCCURRENCE . " (uid,pid,event,starts_at,ends_at,location_mode,place_override,district)
    VALUES (7,679,1,$start,NULL,'inherit',0,''), (8,679,1,$next,$next+7200,'catalog',4,''), (9,679,1,$next+8000,NULL,'custom',4,'spandau')");
$checks = 0;
$test = static function (array $filters, int $expected) use ($selection, &$checks): void {
    $actual = $selection->count('event', $filters + ['range' => 'all']);
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode($filters) . " oczekiwano $expected, jest $actual");
    }
    ++$checks;
};
$first = ['date' => [$day, $next]];
$test($first + ['district' => 'mitte'], 1);
$test($first + ['district' => 'pankow'], 0);
$test($first + ['place' => 4], 0);
$test(['district' => 'pankow', 'place' => 4], 1);
$test(['district' => 'spandau', 'place' => 4], 0);
$test(['district' => 'spandau'], 1);
$test(['range' => 'upcoming', 'visibilityTime' => $next - 1] + $first, 1);
$test(['range' => 'upcoming', 'visibilityTime' => $next] + $first, 0);
$test(['range' => 'archive', 'visibilityTime' => $next] + $first, 1);
$test(['range' => 'archive', 'visibilityTime' => $next - 1] + $first, 0);
// Kontrola liczby odczytów dla tego samego filtra z większą liczbą terminów.
$db->reads = 0;
$test($first + ['district' => 'mitte'], 1);
$before = $db->reads;
for ($i = 1; $i <= 100; ++$i) {
    $db->executeStatement('INSERT INTO ' . T::EVENT_OCCURRENCE . " (uid,pid,event,starts_at,ends_at,location_mode,place_override,district)
        VALUES (?,679,1,?,NULL,'inherit',0,'')", [100 + $i, $start + $i]);
}
$db->reads = 0;
$test($first + ['district' => 'mitte'], 1);
if ($before < 1 || $db->reads !== $before) {
    throw new RuntimeException("Liczba odczytów przy 3 i 103 terminach: $before / $db->reads");
}
echo "Odczyty dla licznika dzielnicy z datą przy 3 i 103 terminach: $before / $db->reads.\n";
$db->executeStatement('UPDATE ' . T::PLACE . ' SET hidden=1');
$test(['district' => 'spandau'], 1);
$test(['district' => 'pankow'], 0);
$db->executeStatement('UPDATE ' . T::EVENT . " SET address_visibility='hidden'");
$test(['district' => 'mitte'], 0);
$db->executeStatement('UPDATE ' . T::EVENT . " SET format='online'");
$test(['district' => 'spandau'], 0);
$test([], 1);
// Testujemy właściwe UPDATE z pliku migracji, podstawiając PID zamiast zmiennej sesji MySQL.
$db->executeStatement('INSERT INTO ' . T::EVENT_OCCURRENCE . " (uid,pid,event,starts_at,ends_at,location_mode,place_override,district)
    VALUES (301,679,1,$start,NULL,'inherit',4,''), (302,679,999,$start,NULL,'inherit',4,''), (303,888,1,$start,NULL,'inherit',4,'')");
$script = file_get_contents(dirname(__DIR__, 2) . '/Configuration/Migrations/migrate-event-locations.sql');
if (!preg_match('/^UPDATE [^;]+;/m', $script, $matches)) {
    throw new RuntimeException('Brak zapytania migracyjnego');
}
foreach ([['NULL', 0], ['679', 1], ['679', 0]] as [$pid, $expected]) {
    if ($db->executeStatement(str_replace('@pb_event_pid', $pid, $matches[0])) !== $expected) {
        throw new RuntimeException('Zakres lub powtarzalność migracji');
    }
    ++$checks;
}
if ($db->fetchFirstColumn('SELECT uid FROM ' . T::EVENT_OCCURRENCE . " WHERE location_mode='catalog' ORDER BY uid") !== [8, 301]) {
    throw new RuntimeException('Niewłaściwe rekordy po migracji');
}
++$checks;
echo "PASS: $checks prób SQL katalogu na SQLite w pamięci.\n";
