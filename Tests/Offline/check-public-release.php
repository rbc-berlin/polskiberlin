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

use Rbc\Polskiberlin\Frontend\PortalPageProcessor;
use TYPO3Fluid\Fluid\View\TemplateView;

if (PHP_SAPI !== 'cli') {
    exit;
}
$root = dirname(__DIR__, 2);
$loader = require $argv[1] ?? throw new RuntimeException('Podaj ścieżkę do vendor/autoload.php testowego TYPO3.');
$loader->addPsr4('Rbc\\Polskiberlin\\', $root . '/Classes');

$count = 0;
$check = static function (bool $ok, string $test) use (&$count): void {
    if (!$ok) {
        throw new RuntimeException($test);
    }
    ++$count;
};
$paths = ['rbc' => ['rbc-120.webp', 'rbc-250.webp'], 'senate' => ['senat-112.webp', 'senat-200.webp'], 'symbols' => ['symbole-152.webp', 'symbole-300.webp']];
$directory = $root . '/Resources/Public/Images/Responsive';
$local = PortalPageProcessor::footerAssets($directory);
$check($local === ['rbc' => false, 'senate' => false, 'symbols' => false], 'Publiczna kopia nie zawiera opcjonalnych grafik');

$absent = PortalPageProcessor::footerAssets($directory . '/nonexistent-' . bin2hex(random_bytes(6)));
$check($absent === ['rbc' => false, 'senate' => false, 'symbols' => false], 'Brak wszystkich opcjonalnych plików');

$fixture = sys_get_temp_dir() . '/pb-release-test-' . bin2hex(random_bytes(8));
if (!mkdir($fixture)) {
    throw new RuntimeException('Nie można utworzyć katalogu testowego');
}
try {
    foreach ($paths as [$first, $second]) {
        touch($fixture . '/' . $first);
    }
    $check(PortalPageProcessor::footerAssets($fixture) === $absent, 'Niekompletne srcset nie są używane');
    touch($fixture . '/rbc-250.webp');
    $check(PortalPageProcessor::footerAssets($fixture) === ['rbc' => true, 'senate' => false, 'symbols' => false], 'Niezależna dostępność grup');
} finally {
    foreach (array_merge(...array_values($paths)) as $name) {
        if (is_file($fixture . '/' . $name)) {
            unlink($fixture . '/' . $name);
        }
    }
    rmdir($fixture);
}

// Renderowanie rzeczywistych warunków Fluid bez bootstrapa i bez bazy.
// Wyłącznie generowanie URI i linków TYPO3 zastąpiono lokalnymi odpowiednikami.
$template = file_get_contents($root . '/Resources/Private/Partials/Page/Portal/Footer.html');
$template = preg_replace("~\\{f:uri\\.resource\\(path:'([^']+)',extensionName:'Polskiberlin'\\)\\}~", '/assets/$1', $template);
$template = preg_replace('~<f:link\\.page pageUid="([^"]+)"([^>]*)>~', '<a href="/page/$1"$2>', $template);
$template = str_replace('</f:link.page>', '</a>', $template);
$render = static function (array $assets) use ($template): string {
    $view = new TemplateView();
    $view->getRenderingContext()->getTemplatePaths()->setTemplateSource($template);
    $view->assign('portal', ['root' => 1644, 'footerAssets' => $assets, 'footerLinks' => []]);
    return $view->render();
};
for ($mask = 0; $mask < 8; ++$mask) {
    $assets = ['rbc' => (bool)($mask & 1), 'senate' => (bool)($mask & 2), 'symbols' => (bool)($mask & 4)];
    $html = $render($assets);
    foreach ($paths as $key => $pair) {
        foreach ($pair as $name) {
            $check(str_contains($html, $name) === $assets[$key], $mask . ' ' . $name);
        }
    }
    $check(str_contains($html, 'https://rbc.berlin') && str_contains($html, 'https://polski.berlin/dofinansowanie'), 'Odnośniki zachowane');
    $check(str_contains($html, 'Kancelarii Senatu'), 'Informacja o finansowaniu');
    $check(str_contains($html, 'Fundacji Wolność i Demokracja') === !$assets['senate'], 'Pełny tekst w wariancie bez logo Senatu');
    $check(str_contains($html, 'pb-footer-partners--no-symbols') === !$assets['symbols'], 'Układ bez symboli');
    $check(!str_contains($html, 'SPDX-License-Identifier'), 'Komentarz licencyjny nie jest renderowany');
}
$graphics = ['Resources/Public/Images/polski-berlin.webp', 'Resources/Public/Images/Responsive/logo-230.webp', 'Resources/Public/Icons/favicon.ico'];
$exclusions = [
    'Resources/Public/Images/rbc.png', 'Resources/Public/Images/logo_senat_polonia_2026.png',
    'Resources/Public/Images/polskie_znaki.png', 'Resources/Public/Images/logo.svg',
    'Resources/Public/Images/logo-inverted.svg', 'Resources/Public/Icons/logo.svg',
    'Resources/Public/Icons/logo-inverted.svg',
];
foreach ($paths as $pair) {
    foreach ($pair as $name) {
        $exclusions[] = 'Resources/Public/Images/Responsive/' . $name;
    }
}
foreach ($exclusions as $entry) {
    $check(!is_file($root . '/' . $entry), 'Brak wykluczonej grafiki');
}
foreach ($graphics as $graphic) {
    $notice = file_get_contents($root . '/' . $graphic . '.license');
    $check(is_file($root . '/' . $graphic) && str_contains($notice, 'SPDX-License-Identifier: CC-BY-4.0'), $graphic);
    $check(!in_array($graphic, $exclusions, true), 'Logo i favicon pozostają w wydaniu');
    $check(str_contains($notice, 'Roter Ballonchen-Club e.V.') && str_contains($notice, 'Kancelarię Senatu'), 'Atrybucja: ' . $graphic);
}
foreach ($paths as $pair) {
    foreach ($pair as $name) {
        $check(in_array('Resources/Public/Images/Responsive/' . $name, $exclusions, true), 'Wykluczono: ' . $name);
    }
}
if (isset($argv[2])) {
    foreach (['facebook', 'instagram', 'youtube', 'linkedin', 'mastodon', 'x', 'bluesky', 'threads', 'telegram', 'whatsapp'] as $brand) {
        $check(is_file($argv[2] . '/Resources/Public/Icons/BootstrapPackageIcon/' . $brand . '.svg'), 'Zależność ikony ' . $brand);
    }
}
$iconTemplate = file_get_contents($root . '/Resources/Private/Partials/Page/Portal/Icon.html');
foreach (['calendar', 'pin', 'people', 'search', 'user', 'share'] as $icon) {
    $view = new TemplateView();
    $view->getRenderingContext()->getTemplatePaths()->setTemplateSource($iconTemplate);
    $view->assign('icon', $icon);
    $svg = $view->render();
    $doc = new DOMDocument();
    $check($doc->loadXML($svg) && $doc->documentElement->localName === 'svg', 'Nowa ikona ' . $icon);
    $check(!str_contains($svg, 'SPDX-License-Identifier'), 'Komentarz ikony nie jest widoczny');
}
echo "PASS: $count prób publicznej kopii.\n";
