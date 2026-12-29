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

use Rbc\Polskiberlin\Controller\CatalogController;
use Rbc\Polskiberlin\Domain\Model\{Place, PlaceSocialLink};
use Rbc\Polskiberlin\Frontend\ExternalLinks;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\Event\AfterLinkIsGeneratedEvent;
use TYPO3\CMS\Frontend\Typolink\LinkResult;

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
foreach (['/wydarzenia', '#opis', 'mailto:a@example.org', 'tel:+4900', 'http://localhost/test-portal/',
    'https://polski.berlin/dofinansowanie', '//www.polski.berlin', 'https://POLSKI.BERLIN/'] as $url) {
    $check(!ExternalLinks::isExternal($url, 'localhost'), $url);
}
foreach (['https://rbc.berlin', '//example.org', 'http://polski.berlin.example.org', 'https://polski.berlin@example.org'] as $url) {
    $check(ExternalLinks::isExternal($url, 'localhost'), $url);
}
$empty = static fn(string $class) => (new ReflectionClass($class))->newInstanceWithoutConstructor();
$renderer = $empty(ContentObjectRenderer::class);
$listener = new ExternalLinks();
foreach (['polskiberlin', 'other'] as $identifier) {
    $site = new class($identifier) {
        public function __construct(private string $id) {}
        public function getIdentifier(): string { return $this->id; }
    };
    $renderer->setRequest((new ServerRequest('http://localhost/test-portal/'))->withAttribute('site', $site));
    $result = (new LinkResult('url', 'https://example.org'))->withTarget('_self')->withAttribute('rel', 'ugc opener');
    $event = new AfterLinkIsGeneratedEvent($result, $renderer, []);
    $listener->onLink($event);
    $listener->onLink($event);
    if ($identifier === 'polskiberlin') {
        $check($event->getLinkResult()->getTarget() === '_blank', 'Cel odnośnika TYPO3');
        $check($event->getLinkResult()->getAttribute('rel') === 'nofollow noopener noreferrer ugc', 'Zachowanie UGC');
    } else {
        $check($event->getLinkResult() === $result, 'Izolacja witryn');
    }
}
$set = static function (object $record, array $fields): void {
    foreach ($fields as $field => $value) {
        (new ReflectionProperty($record, $field))->setValue($record, $value);
    }
};
$place = new Place();
$set($place, ['hidden' => false, 'websiteUrl' => 'https://facebook.com/example', 'publicEmail' => 'a@example.org',
    'latitude' => '52.511', 'longitude' => '13.401', 'geoPrecision' => 'exact']);
foreach (['facebook' => 'https://facebook.com/example', 'other' => 'https://x.com/example',
    'mastodon' => 'https://example.org/@name', 'instagram' => 'javascript:example'] as $platform => $url) {
    $link = new PlaceSocialLink();
    $set($link, compact('url', 'platform'));
    $place->getSocialLinks()->attach($link);
}
$controller = $empty(CatalogController::class);
[$contact, $profiles] = (new ReflectionMethod($controller, 'contact'))->invoke($controller, $place, 'localhost');
$check(array_column($profiles, 'icon') === ['facebook', 'x', 'mastodon'], 'Ikony, powtórzenia i dozwolone protokoły');
$check(count($contact) === 1 && !$contact[0]['external'], 'Adres e-mail');
$locations = new ReflectionMethod($controller, 'localities');
$points = new ReflectionMethod($controller, 'mapPoints');
$check($points->invoke(null, $locations->invoke($controller, $place)) === [], 'Ukryty adres');
$set($place, ['addressVisibility' => 'public']);
$rows = $locations->invoke($controller, $place);
$check($points->invoke(null, [...$rows, ...$rows]) === [[13.401, 52.511]], 'Jedna pinezka na punkt');
$rows[] = ['coordinates' => ['longitude' => 13.42, 'latitude' => 52.53]];
$check(count($points->invoke(null, $rows)) === 2, 'Wiele lokalizacji');
$set($place, ['geoPrecision' => 'unknown']);
$check($points->invoke(null, $locations->invoke($controller, $place)) === [], 'Nieznana dokładność');
echo "PASS: $count prób linków i map szczegółowych.\n";
