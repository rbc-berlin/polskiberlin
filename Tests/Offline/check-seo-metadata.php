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

use Rbc\Polskiberlin\Domain\Model\Event;
use Rbc\Polskiberlin\Domain\Model\EventOccurrence;
use Rbc\Polskiberlin\Domain\Model\Organization;
use Rbc\Polskiberlin\Domain\Model\Place;
use Rbc\Polskiberlin\Frontend\PortalPages;
use Rbc\Polskiberlin\Seo\CatalogMetadata;
use Rbc\Polskiberlin\Seo\SeoText;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Extbase\Domain\Model\Category;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$loader = require $argv[1] ?? throw new RuntimeException('Podaj ścieżkę do vendor/autoload.php testowego TYPO3.');
$loader->addPsr4('Rbc\\Polskiberlin\\', dirname(__DIR__, 2) . '/Classes');

$checks = 0;
$check = static function (bool $valid, string $test) use (&$checks): void {
    if (!$valid) {
        throw new RuntimeException($test);
    }
    ++$checks;
};
$set = static function (object $record, array $fields): void {
    foreach ($fields as $field => $value) {
        (new ReflectionProperty($record, $field))->setValue($record, $value);
    }
};
$example = 'https://example.test';
$pages = (new ReflectionClass(PortalPages::class))->newInstanceWithoutConstructor();
$metadata = new CatalogMetadata($pages);
$site = new Site('polskiberlin', 1644, ['base' => $example . '/']);
$timezone = new DateTimeZone('Europe/Berlin');
$future = new DateTimeImmutable('first day of next month 00:00:00', $timezone);
$past = new DateTimeImmutable('first day of last month 18:00:00', $timezone);
$category = new Category();
$category->setTitle('Warsztaty');
$newEvent = static function (string $format, string $url = '', ?Place $place = null) use ($set, $category): Event {
    $event = new Event();
    $set($event, [
        'title' => 'Polskie spotkania o reportażu',
        'slug' => 'spotkania-o-reportazu',
        'summary' => '<p>Omówienie polskich reportaży i rozmowa po części warsztatowej.</p>',
        'format' => $format,
        'locationStatus' => 'known',
        'onlineUrl' => $url,
        'defaultPlace' => $place,
        'eventType' => $category,
        'hidden' => false,
    ]);
    return $event;
};
$addTerm = static function (Event $event, DateTimeImmutable $begin, ?DateTimeImmutable $end, bool $allDay = false, string $status = 'scheduled') use ($set): EventOccurrence {
    $term = new EventOccurrence();
    $set($term, ['event' => $event, 'startsAt' => $begin, 'endsAt' => $end, 'isAllDay' => $allDay, 'occurrenceStatus' => $status]);
    (new ReflectionProperty($event, 'occurrences'))->getValue($event)->attach($term);
    return $term;
};

$place = new Place();
$set($place, ['name' => 'Czytelnia przy Ogrodzie', 'slug' => 'czytelnia-przy-ogrodzie',
    'description' => '<div>Księgozbiór i spotkania z polską literaturą w lokalnej czytelni.</div>',
    'district' => 'mitte', 'city' => 'Berlin', 'countryCode' => 'DE', 'postalCode' => '10000',
    'street' => 'Ulica Testowa', 'houseNumber' => '99', 'addressVisibility' => 'public',
    'latitude' => '52.1234567', 'longitude' => '13.1234567', 'hidden' => false]);
$placeEntity = $metadata->entity($place, $site, $example . '/miejsce/czytelnia-przy-ogrodzie', 'Opis', '');
$check(CatalogMetadata::isIndexable($place), 'Publiczne miejsce z opisem');
$check(($placeEntity['address']['streetAddress'] ?? null) === 'Ulica Testowa 99' && !array_key_exists('geo', $placeEntity), 'Jawny adres bez współrzędnych');
$set($place, ['addressVisibility' => 'approximate', 'geoPrecision' => 'approximate']);
$approximate = $metadata->entity($place, $site, $example . '/miejsce/czytelnia-przy-ogrodzie', 'Opis', '');
$check(($approximate['@type'] ?? null) === 'Place' && !isset($approximate['address'], $approximate['geo']), 'Brak adresu miejsca przybliżonego');
$set($place, ['addressVisibility' => 'hidden']);
$check($metadata->entity($place, $site, $example . '/miejsce/czytelnia-przy-ogrodzie', 'Opis', '') === null
    && !preg_match('/Mitte|Testowa|10000|52\\.123/', $metadata->metadata($place)['description']), 'Ukryta lokalizacja poza opisem i JSON-LD');

$organization = new Organization();
$set($organization, ['name' => 'Polska inicjatywa kultury', 'slug' => 'inicjatywa-kultury',
    'summary' => 'Współpraca na rzecz upowszechniania literatury polskojęzycznej.', 'activityDistricts' => 'pankow',
    'registeredAddressLine' => 'Adres wyłącznie w rejestrze', 'registrationNumber' => 'Wpis prywatny', 'hidden' => false]);
$organizationEntity = $metadata->entity($organization, $site, $example . '/organizacja/inicjatywa-kultury', 'Opis', '');
$check(($organizationEntity['areaServed'] ?? null) === 'Pankow' && !isset($organizationEntity['address'], $organizationEntity['registrationNumber']), 'Publiczny obszar działania i prywatne dane rejestrowe');

$set($place, ['addressVisibility' => 'public']);
$onsite = $newEvent('onsite', '', $place);
$addTerm($onsite, $future, $future->modify('+2 days'), true);
$onsiteEntity = $metadata->entity($onsite, $site, $example . '/wydarzenie/spotkania-o-reportazu', 'Opis', '');
$check(CatalogMetadata::isIndexable($onsite), 'Publiczny termin nadchodzący');
$check(($onsiteEntity['startDate'] ?? null) === $future->format('Y-m-d')
    && ($onsiteEntity['endDate'] ?? null) === $future->modify('+1 day')->format('Y-m-d'), 'Wydarzenie całodniowe bez godziny i z ostatnim dniem');
$check(($onsiteEntity['eventAttendanceMode'] ?? null) === 'https://schema.org/OfflineEventAttendanceMode', 'Wydarzenie stacjonarne');

$custom = $newEvent('onsite');
$set($custom, ['locationMode' => 'custom', 'addressVisibility' => 'public', 'geoPrecision' => 'exact',
    'latitude' => '52.5', 'longitude' => '13.4', 'accessNote' => 'Plac przed bramą']);
$open = $addTerm($custom, $future->setTime(18, 0), null);
$customEntity = $metadata->entity($custom, $site, $example . '/wydarzenie/test', 'Opis', '');
$check(isset($customEntity['location']['geo'])
    && !array_key_exists('endDate', $customEntity) && !isset($customEntity['location']['url']), 'Park bez adresu, wizytówki i końca');
$set($custom, ['geoPrecision' => 'hidden', 'street' => 'Parkweg', 'houseNumber' => '7']);
$set($open, ['isAllDay' => true, 'startsAt' => $future]);
$customEntity = $metadata->entity($custom, $site, $example . '/wydarzenie/test', 'Opis', '');
$check(($customEntity['startDate'] ?? '') === $future->format('Y-m-d') && !array_key_exists('endDate', $customEntity)
    && !isset($customEntity['location']['geo']) && $customEntity['location']['address']['streetAddress'] === 'Parkweg 7', 'Jeden dzień i adres bez punktu');
$set($custom, ['addressVisibility' => 'hidden']);
$check($metadata->entity($custom, $site, $example . '/wydarzenie/test', 'Opis', '') === null, 'Niejawna lokalizacja własna');
$online = $newEvent('online', 'https://public.example.org/transmisje/reportaz');
$addTerm($online, $future->setTime(19, 30), $future->setTime(20, 30));
$onlineEntity = $metadata->entity($online, $site, $example . '/wydarzenie/spotkania-o-reportazu', 'Opis', '');
$check(($onlineEntity['location']['@type'] ?? null) === 'VirtualLocation'
    && ($onlineEntity['startDate'] ?? null) === $future->setTime(19, 30)->format(DATE_ATOM), 'Online z jawnym linkiem i offsetem strefy');

$hybrid = $newEvent('hybrid', 'https://public.example.org/transmisje/reportaz', $place);
$addTerm($hybrid, $future, $future->modify('+1 hour'));
$hybridEntity = $metadata->entity($hybrid, $site, $example . '/wydarzenie/spotkania-o-reportazu', 'Opis', '');
$check(count($hybridEntity['location'] ?? []) === 2
    && ($hybridEntity['eventAttendanceMode'] ?? null) === 'https://schema.org/MixedEventAttendanceMode', 'Hybryda z dwiema jawnymi lokalizacjami');
$set($hybrid, ['onlineUrl' => 'https://zoom.us/j/987654?pwd=prywatny']);
$check($metadata->entity($hybrid, $site, $example . '/wydarzenie/spotkania-o-reportazu', 'Opis', '') === null
    && !str_contains($metadata->metadata($hybrid)['description'], 'prywatny'), 'Prywatny odnośnik poza kartami i JSON-LD');
$set($place, ['addressVisibility' => 'hidden']);
$check($metadata->entity($onsite, $site, $example . '/wydarzenie/spotkania-o-reportazu', 'Opis', '') === null
    && !str_contains($metadata->metadata($onsite)['description'], 'Mitte'), 'Ukryta lokalizacja terminu poza metadanymi');

$multi = $newEvent('online', 'https://public.example.org/transmisje/reportaz');
$addTerm($multi, $future, $future->modify('+1 hour'));
$addTerm($multi, $future->modify('+2 days'), $future->modify('+2 days +1 hour'));
$check(str_contains($metadata->metadata($multi)['description'], 'Najbliższy termin:')
    && $metadata->entity($multi, $site, $example . '/wydarzenie/spotkania-o-reportazu', 'Opis', '') === null, 'Wieloterminowy cykl');
$archive = $newEvent('online');
$addTerm($archive, $past, $past->modify('+1 hour'));
$check(CatalogMetadata::isIndexable($archive) && str_contains($metadata->metadata($archive)['description'], 'Wydarzenie odbyło się')
    && $metadata->entity($archive, $site, $example . '/wydarzenie/spotkania-o-reportazu', 'Opis', '') === null, 'Wartościowe archiwum');
$set($archive, ['cancellationStatus' => 'postponed']);
$check(CatalogMetadata::isIndexable($archive) && str_contains($metadata->metadata($archive)['description'], 'Nowy termin nie został jeszcze podany'), 'Przełożenie bez daty');
$set($archive, ['cancellationStatus' => 'cancelled']);
$check(!CatalogMetadata::isIndexable($archive), 'Odwołanie poza indeksem');
$set($archive, ['cancellationStatus' => 'scheduled', 'slug' => 'demo-spotkania']);
$check(!CatalogMetadata::isIndexable($archive), 'DEMO poza indeksem');
$check(SeoText::plain("Warsztat \u{2013} spotkanie\u{2014}online") === 'Warsztat - spotkanie-online', 'Normalizacja typografii');

echo "Zaliczone scenariusze katalogowe: $checks\n";
