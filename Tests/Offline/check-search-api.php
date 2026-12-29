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

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

use Rbc\Polskiberlin\Domain\Event\EventTime;
use Rbc\Polskiberlin\Search\SearchQuery;
use Rbc\Polskiberlin\Search\SearchResults;

foreach (['Backend/PortalScope', 'Domain/Event/EventTime', 'Search/SearchQuery', 'Search/SearchDocument', 'Search/SearchResults'] as $class) {
    require_once __DIR__ . '/../../Classes/' . $class . '.php';
}
$count = 0;
$check = static function (bool $result, string $name) use (&$count): void {
    if (!$result) {
        throw new RuntimeException($name);
    }
    ++$count;
};
foreach (['2026-03-29' => 23, '2026-10-25' => 25, '2026-12-05' => 24] as $day => $hours) {
    $query = SearchQuery::parse(['from' => $day, 'kinds' => 'organization,page'], 'search');
    [$start, $end] = $query['filters']['date'];
    $check($end - $start === $hours * 3600, 'Granica doby w Berlinie');
    $check($query['filters']['kinds'] === ['event'], 'Pierwszeństwo daty');
}
foreach ([['from' => '2026-02-30'], ['from' => '2026-02-02', 'to' => '2025-01-01'],
    ['p' => '0'], ['q' => ['a']], ['bbox' => '13,52,12,51'], ['bbox' => '0,0,181,1'],
    ['topic' => '-1'], ['kinds' => 'unlisted'], ['q' => str_repeat('a', 121)], ['field' => 'private'],
] as $invalid) {
    try {
        SearchQuery::parse($invalid, 'search');
        throw new RuntimeException('Przyjęto nieprawidłowe parametry');
    } catch (DomainException) {
        ++$count;
    }
}
$query = SearchQuery::parse(['view' => 'year', 'anchor' => '2026-05-07'], 'calendar');
$check($query['filters']['range'] === 'all', 'Pełny kalendarz obejmuje archiwum');
$zone = new DateTimeZone(EventTime::ZONE);
$start = (new DateTimeImmutable('2026-03-28', $zone))->getTimestamp();
$end = (new DateTimeImmutable('2026-03-31', $zone))->getTimestamp();
$term = ['uid'=>22, 'start'=>$start, 'end'=>$end, 'allDay'=>true, 'coordinates'=>null, 'district'=>null];
$record = ['id'=>'event:1','kind'=>'event','title'=>'DEMO','url'=>'/wydarzenie/demo','summary'=>'',
    'topics'=>[], 'districts'=>[], 'types'=>[], 'audiences'=>[], 'occurrences'=>[$term], 'locations'=>[]];
$data = SearchResults::project([$record], $query);
$check($data['totals']['items'] === 1 && $data['totals']['occurrences'] === 1 && $data['totals']['locations'] === 0, 'Jednostki wyników');
$check($data['calendarOccurrences'][0]['startsAt'] === '2026-03-28' && $data['calendarOccurrences'][0]['endsAt'] === '2026-03-31', 'Wielodniowy termin całodniowy, wyłączny koniec i DST');
$doc = new \Rbc\Polskiberlin\Search\SearchDocument('event', 1, 1, 1, '/wydarzenie/demo', 'DEMO', '', '', '',
    [], [], [$term, array_replace($term, ['uid'=>23, 'start'=>$end, 'end'=>$end + 3600,
        'coordinates'=>['latitude'=>52.5, 'longitude'=>13.4]])]);
foreach (['2026-03-28'=>1, '2026-03-29'=>1, '2026-03-30'=>1, '2026-03-31'=>1, '2026-04-01'=>0] as $day=>$expected) {
    $filters = SearchQuery::parse(['from'=>$day, 'range'=>'all'], 'search')['filters'];
    $matched = $doc->matchingOccurrences($filters, $start);
    $check(count($matched) === $expected, 'Pokrycie dnia przez termin');
    if ($day === '2026-03-31') {
        $check($matched[0]['uid'] === 23, 'Wyłączny koniec wielodniowego terminu');
    }
    $filters['bbox'] = [13.3,52.4,13.5,52.6];
    $check(count($doc->matchingOccurrences($filters, $start)) === (int)($day === '2026-03-31'), 'Obszar i dzień tego samego terminu');
}
$record['topics'] = [11, 12];
$record['audiences'] = [20];
$facets = SearchResults::project([$record], $query, ['topics'=>[11=>[10,11],12=>[10,12]],'audiences'=>[20=>[20,21,22]]])['facets'];
$check($facets['topics'][10] === 1, 'Jeden rekord dla dwóch podtematów');
$check($facets['audiences'][22] === 1, 'Licznik konkretnej grupy obejmuje wszystkich');
foreach (['categoryType', 'type'] as $key) {
    $parsed = SearchQuery::parse([$key => '130'], 'search');
    $check($parsed['state'] === ['categoryType' => '130'] && $parsed['filters']['type'] === 130, 'Wspólny filtr typu katalogowego');
}
$month = SearchQuery::parse(['anchor'=>'2026-03-16', 'from'=>'2026-03-29', 'to'=>'2026-03-29',
    'p'=>'9', 'district'=>'pankow', 'bbox'=>'13.3,52.4,13.5,52.6', 'range'=>'all'], 'month')['filters'];
[$monthStart, $monthEnd] = $month['date'];
$check($monthStart === EventTime::parse('2026-03-01 00:00') && $monthEnd === EventTime::parse('2026-04-01 00:00'), 'Widoczny miesiąc niezależny od wyboru dnia');
$check($month['range'] === 'all' && $month['district'] === 'pankow' && $month['bbox'] === [13.3,52.4,13.5,52.6], 'Pozostałe filtry miesiąca');
$check(SearchQuery::parse(['kinds'=>'place'], 'month')['filters']['kinds'] === [], 'Wyszukiwanie samych miejsc nie daje terminów');
$record['occurrences'] = [$term, ['uid'=>24, 'start'=>EventTime::parse('2026-03-29 23:45'), 'end'=>EventTime::parse('2026-03-30 00:15'), 'allDay'=>false],
    ['uid'=>25, 'start'=>EventTime::parse('2026-02-27 14:00'), 'end'=>EventTime::parse('2026-03-02 00:00'), 'allDay'=>false],
    ['uid'=>26, 'start'=>EventTime::parse('2026-03-31 23:30'), 'end'=>EventTime::parse('2026-04-02 10:00'), 'allDay'=>false]];
$summary = SearchResults::monthSummary([$record], $monthStart, $monthEnd);
$days = (array)$summary['days'];
ksort($days);
$check($days === ['2026-03-01'=>1,'2026-03-28'=>1,'2026-03-29'=>2,'2026-03-30'=>2,'2026-03-31'=>1], 'Liczenie terminów jednego Event na każdy dzień, DST, północ i granice miesiąca');
$check(count($summary['agenda']) === 4, 'Agenda widocznego miesiąca');
$record['occurrences'] = [['uid'=>27,'start'=>EventTime::parse('2026-10-25 02:30', 'earlier'),'end'=>EventTime::parse('2026-10-25 02:30', 'later'),'allDay'=>false]];
$october = SearchQuery::parse(['anchor'=>'2026-10-01'], 'month')['filters']['date'];
$check((array)SearchResults::monthSummary([$record], ...$october)['days'] === ['2026-10-25'=>1], 'Jeden termin w powtórzonej godzinie jesiennej');
echo "PASS: $count prób kontraktu API.\n";
