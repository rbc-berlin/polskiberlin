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

use Psr\EventDispatcher\EventDispatcherInterface;
use Rbc\Polskiberlin\Backend\{CatalogValidation, EventValidation, PortalScope};
use Rbc\Polskiberlin\Controller\{CatalogController, SubmissionController};
use Rbc\Polskiberlin\Domain\Event\EventTime;
use Rbc\Polskiberlin\Domain\Model\{Event, EventOccurrence, Place};
use Rbc\Polskiberlin\Search\{CatalogSearchSource, SearchQuery, SearchResults};
use Rbc\Polskiberlin\Submission\{Moderation, SubmissionInput};
use TYPO3\CMS\Core\Country\CountryProvider;

if (PHP_SAPI !== 'cli') {
    exit;
}
$loader = require $argv[1] ?? throw new RuntimeException('Podaj ścieżkę do vendor/autoload.php testowego TYPO3.');
$loader->addPsr4('Rbc\\Polskiberlin\\', dirname(__DIR__, 2) . '/Classes');
$count = 0;
$check = static function (bool $ok, string $test) use (&$count): void {
    if (!$ok) {
        throw new RuntimeException($test);
    }
    ++$count;
};
$reject = static function (callable $call) use ($check): void {
    try {
        $call();
    } catch (DomainException) {
        $check(true, '');
        return;
    }
    throw new RuntimeException('Oczekiwano odmowy zapisu.');
};
$set = static function (object $record, array $fields): void {
    foreach ($fields as $field => $value) {
        (new ReflectionProperty($record, $field))->setValue($record, $value);
    }
};
$instance = static fn(string $class) => (new ReflectionClass($class))->newInstanceWithoutConstructor();
$common = new CatalogValidation(new CountryProvider(new class implements EventDispatcherInterface {
    public function dispatch(object $event): object { return $event; }
}));
$guard = new EventValidation($common);
$known = ['hidden' => 0, 'format' => 'onsite', 'location_status' => 'known', 'default_place' => 4];
$open = $guard->normalizeOccurrence(['starts_at_pb_date' => '2027-03-15', 'starts_at_pb_time' => '18:00',
    'ends_at_pb_date' => '', 'ends_at_pb_time' => '19:00'], ['ends_at' => EventTime::parse('2027-03-15 19:00')]);
$check(array_key_exists('ends_at', $open) && $open['ends_at'] === null, 'Usunięcie końca');
$guard->checkSchedule($known, [$open], false);
$reject(fn() => $guard->checkOccurrence([]));
$reject(fn() => $guard->checkOccurrence(['starts_at' => 2, 'ends_at' => 1]));
$reject(fn() => $guard->checkOccurrence(['starts_at' => 2, 'ends_at' => 2]));
$reject(fn() => $guard->checkSchedule($known, [$open + ['location_mode' => 'custom']], false));
$reject(fn() => $guard->normalizeOccurrence(['location_mode' => 'inne'], []));
$reject(fn() => $guard->normalizeEvent(['latitude' => '52.4'], []));
$reject(fn() => $guard->normalizeOccurrence(['latitude' => '52.123', 'longitude' => '13', 'geo_precision' => 'approximate'], []));
$reject(fn() => $guard->normalizeEvent(['address_visibility' => 'approximate', 'geo_precision' => 'exact'], []));
$reject(fn() => $guard->normalizeEvent(['district' => 'mitte', 'city' => 'Potsdam'], []));
$reject(fn() => $guard->normalizeOccurrence(['starts_at' => '2027-03-28 02:15'], []));
$check($guard->normalizeOccurrence(['place_override' => 5], [])['location_mode'] === 'catalog', 'Starszy import');
$check($guard->normalizeOccurrence(['location_mode' => 'inherit'], ['place_override' => 5])['place_override'] === 0, 'Usunięcie nadpisania');
foreach (['2027-03-28' => 23, '2027-10-31' => 25, '2027-03-15' => 24] as $day => $hours) {
    $row = $guard->normalizeOccurrence(['is_all_day' => 1, 'starts_at_pb_date' => $day, 'ends_at_pb_date' => $day], []);
    $guard->checkOccurrence($row);
    $check($row['ends_at'] - $row['starts_at'] === 3600 * $hours, 'Koniec włącznie i DST');
    $check(EventTime::filterEnd($row['starts_at'], null) === $row['ends_at'], 'Granica bez końca');
}
$check(EventTime::parse('2027-10-31 02:10', 'later') - EventTime::parse('2027-10-31 02:10', 'earlier') === 3600, 'CET i CEST');
$first = ['start_date' => '2027-03-15', 'start_time' => '18:00'];
$input = ['kind' => 'event', 'action' => 'create', 'format' => 'onsite', 'email' => 'a@example.invalid',
    'organizer' => 'Organizator', 'name' => 'Test', 'description' => 'Opis', 'location' => 'Przy fontannie',
    'venue' => ['latitude' => '52.533', 'longitude' => '13.44', 'district' => 'mitte', 'address_visibility' => 'public'],
    'terms' => [$first, ['all_day' => '1', 'start_date' => '2027-03-01', 'end_date' => '2027-03-03',
        'own_venue' => '1', 'venue' => ['street' => 'Parkweg']], ['all_day' => '1', 'start_date' => '2027-03-07'],
        $first + ['end_date' => '2027-03-16', 'end_time' => '19:00']]];
$data = SubmissionInput::parse($input, $common)['payload'];
$check($data['terms'][0]['ends_at'] === null && $data['terms'][2]['ends_at'] === null, 'FE bez końca');
$check($data['terms'][1]['ends_at'] === EventTime::parse('2027-03-04 00:00'), 'FE koniec wyłączny');
$check($data['terms'][3]['ends_at'] === EventTime::parse('2027-03-16 19:00'), 'Wielodniowe z godzinami');
$draft = (new ReflectionMethod(Moderation::class, 'draftLocation'))->invoke(null, $data['venue']);
$check($draft['address_visibility'] === 'hidden' && $draft['geo_precision'] === 'unknown' && $draft['location_mode'] === 'custom', 'Szkic prywatny');
$labels = (new ReflectionMethod(SubmissionController::class, 'payloadFields'))->invoke($instance(SubmissionController::class), $data);
$check(str_contains($labels['Terminy'], '03.03.2027') && str_contains($labels['Terminy'], 'Parkweg'), 'Podgląd moderacji');
foreach ([['end_date' => '2027-03-16'], ['end_time' => '20:00'], ['end_date' => '2027-03-15', 'end_time' => '17:59']] as $invalid) {
    $reject(fn() => SubmissionInput::parse(['terms' => [$first + $invalid]] + $input, $common));
}
$reject(fn() => SubmissionInput::parse(['venue' => ['latitude' => '91', 'longitude' => '13']] + $input, $common));
$check(SubmissionInput::parse(['format' => 'online', 'online_url' => 'https://example.invalid/'] + $input, $common)['payload']['venue'] === [], 'Online');

$zone = new DateTimeZone(EventTime::ZONE);
$event = new Event();
$term = new EventOccurrence();
$place = new Place();
$set($place, ['uid' => 4, 'pid' => 1681, 'name' => 'Klub', 'hidden' => false, 'addressVisibility' => 'public',
    'street' => 'Klubweg', 'houseNumber' => '2', 'district' => 'pankow', 'geoPrecision' => 'exact', 'latitude' => '52.6', 'longitude' => '13.5']);
$set($event, ['uid' => 1, 'pid' => 679, 'title' => 'Test', 'slug' => 'test', 'hidden' => false, 'format' => 'onsite',
    'locationStatus' => 'known', 'defaultPlace' => $place, 'locationNote' => 'Wejście B']);
$set($term, ['event' => $event, 'uid' => 7, 'pid' => 679, 'startsAt' => new DateTimeImmutable('2027-03-15 18:00', $zone)]);
$storage = (new ReflectionProperty($event, 'occurrences'))->getValue($event);
$storage->attach($term);
$check($term->getPublicPlace() === $place && $term->getPublicLocationNote() === 'Wejście B', 'Katalog');
$midnight = EventTime::parse('2027-03-16 00:00');
$check($event->getNextOccurrence($midnight - 1) === $term && $event->getNextOccurrence($midnight) === null, 'Archiwum');
$set($event, ['locationMode' => 'custom', 'addressVisibility' => 'public', 'geoPrecision' => 'exact', 'district' => 'mitte',
    'accessNote' => 'Przy fontannie', 'latitude' => '52.53', 'longitude' => '13.44']);
$check($term->getPublicPlace() === null && $term->resolveLocation()->name === '' && $term->getPublicLocationNote() === 'Przy fontannie', 'Park bez nazwy');
$render = fn() => (new ReflectionMethod(CatalogController::class, 'term'))->invoke($instance(CatalogController::class), $term);
$view = $render();
$check($view['time'] === '18:00' && $view['placeUrl'] === '' && !str_contains($view['address'], 'Klubweg'), 'Bez fikcyjnego końca i linku');
$set($event, ['street' => 'Parkweg', 'houseNumber' => '1', 'locationName' => 'Sala A']);
$source = $instance(CatalogSearchSource::class);
$document = fn() => (new ReflectionMethod($source, 'document'))->invoke($source, 'event', $event, 1668, '/wydarzenie/test',
    [], [], [], [], 1681, 1680, true, false);
$doc = $document();
$check($doc->districts === ['mitte'] && str_contains($doc->body, 'Sala A') && str_contains($doc->body, 'Parkweg'), 'Indeks');
$check($doc->matchingOccurrences([], $midnight) === [] && count($doc->matchingOccurrences(['range' => 'archive'], $midnight)) === 1, 'Archiwum wyszukiwarki');
$set($term, ['locationMode' => 'catalog', 'placeOverride' => $place]);
$check($term->getPublicPlace() === $place && $term->getPublicLocationNote() === '', 'Nadpisanie katalogowe');
$set($term, ['locationMode' => 'custom', 'addressVisibility' => 'public', 'locationName' => 'Sala B', 'district' => 'spandau']);
$check($term->getPublicLocation()->coordinates === null && $term->getPublicPlace() === null, 'Bez pożyczonej pinezki');
$set($term, ['locationMode' => 'inherit']);
$set($event, ['addressVisibility' => 'hidden']);
$check(!str_contains($document()->body, 'Parkweg') && !str_contains($document()->body, 'Sala A')
    && $document()->districts === [] && $term->getPublicLocationNote() === '', 'Prywatność indeksu');
$set($event, ['addressVisibility' => 'approximate', 'geoPrecision' => 'approximate']);
$check(!str_contains($document()->body, 'Sala A') && $term->getPublicLocation()->coordinates !== null && $term->getPublicLocationNote() === '', 'Przybliżony');
$set($event, ['addressVisibility' => 'public', 'geoPrecision' => 'exact']);
foreach (['tba', 'undisclosed'] as $status) {
    $set($event, ['locationStatus' => $status]);
    $check($term->getPublicLocation()->coordinates === null && !str_contains($document()->body, 'Parkweg'), $status);
}
$set($event, ['format' => 'online', 'locationStatus' => 'known']);
$check($term->getPublicLocation()->coordinates === null, 'Brak pinezki online');
$set($event, ['format' => 'hybrid']);
$second = new EventOccurrence();
$set($second, ['event' => $event, 'uid' => 8, 'pid' => 679, 'startsAt' => new DateTimeImmutable('2027-03-01', $zone),
    'endsAt' => new DateTimeImmutable('2027-03-04', $zone), 'isAllDay' => true, 'locationMode' => 'catalog', 'placeOverride' => $place]);
$storage->attach($second);
$doc = $document();
$query = SearchQuery::parse(['view' => 'month', 'anchor' => '2027-03-01'], 'calendar');
$filters = $query['filters'] + ['bbox' => [13.42, 52.51, 13.45, 52.54]];
$check(count($doc->matchingOccurrences($filters + ['district' => 'mitte'], 0)) === 1
    && !$doc->matchingOccurrences($filters + ['district' => 'pankow'], 0), 'Dzielnica i bbox jednego terminu');
$filters['date'] = [EventTime::parse('2027-03-01 00:00'), EventTime::parse('2027-03-04 00:00')];
$check(!$doc->matchingOccurrences($filters, 0), 'Data i bbox tego samego terminu');
$record = ['id' => $doc->key(), 'kind' => 'event', 'title' => 'Test', 'url' => $doc->url, 'summary' => '',
    'topics' => [], 'districts' => $doc->districts, 'types' => [], 'audiences' => [], 'occurrences' => $doc->occurrences, 'locations' => []];
$api = SearchResults::project([$record], $query);
$check($api['calendarOccurrences'][1]['endsAt'] === null && $api['calendarOccurrences'][0]['endsAt'] === '2027-03-04', 'API');
$check($api['totals']['locations'] === 2 && $api['totals']['places'] === 0 && $api['mapFeatures'][1]['featureId'] === 'eventOccurrence:7', 'Pinezki wyłącznie wydarzenia');
$days = SearchResults::monthSummary([$record], ...$query['filters']['date']);
$check(array_keys((array)$days['days']) === ['2027-03-01', '2027-03-02', '2027-03-03', '2027-03-15'], 'Dokładnie cztery dni');
$set($term, ['startsAt' => $second->getStartsAt(), 'endsAt' => $second->getEndsAt(), 'isAllDay' => true]);
$check(!str_contains(implode(' ', array_diff_key($render(), ['coordinates' => true])), '00:00') && str_contains($render()['day'], '3 marca'), 'Data włącznie w widoku');
$set($term, ['endsAt' => null]);
$check(!str_contains($render()['day'], ' - '), 'Jeden dzień bez separatora');
$set($term, ['hidden' => true]);
$check(count($document()->occurrences) === 1, 'Ukryty termin');
$set($event, ['cancellationStatus' => 'postponed']);
$check($event->isPublicDetailAt() && !$event->getActiveOccurrences(), 'Przełożone');
$set($event, ['cancellationStatus' => 'cancelled']);
$check(!$event->isPublicDetailAt(), 'Odwołane');
// Renderujemy prawdziwą sekcję formularza z częściami Fluid, bez zasobów strony TYPO3.
$root = dirname(__DIR__, 2) . '/Resources/Private/Partials/Page/';
$template = file_get_contents($root . 'Portal/SubmissionForm.html');
$from = strpos($template, '<div data-kinds="event">');
$to = strpos($template, '<div data-kinds="place organization">', $from);
$fluid = new \TYPO3Fluid\Fluid\View\TemplateView();
$paths = $fluid->getRenderingContext()->getTemplatePaths();
$paths->setPartialRootPaths([$root]);
$paths->setTemplateSource(substr($template, $from, $to - $from));
$fluid->assign('form', ['terms' => $input['terms'], 'districts' => PortalScope::DISTRICTS, 'venue' => ['location_name' => '<test>']]);
$html = $fluid->render();
$check(str_contains($html, 'name="terms[1][venue][street]" value="Parkweg"') && str_contains($html, 'name="venue[latitude]"'), 'Fluid i nazwy pól');
$check(str_contains($html, '&lt;test&gt;') && !str_contains($html, '<test>'), 'Kodowanie nazwy obiektu');
echo "PASS: $count prób terminów, lokalizacji i projekcji.\n";
