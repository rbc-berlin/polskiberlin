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

namespace Rbc\Polskiberlin\Frontend;

use Rbc\Polskiberlin\Backend\PortalScope;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\ContentObject\DataProcessorInterface;

final readonly class PortalPageProcessor implements DataProcessorInterface
{
    private const FOOTER_PAGES = [
        'legal' => ['slug' => '/informacje-prawne', 'label' => 'Informacje prawne'],
        'funding' => ['slug' => '/dofinansowanie', 'label' => 'Dofinansowanie'],
        'about' => ['slug' => '/o-nas', 'label' => 'O portalu'],
        'contact' => ['slug' => '/kontakt', 'label' => 'Kontakt'],
        'privacy' => ['slug' => '/polityka-prywatnosci', 'label' => 'Polityka prywatności'],
    ];

    public function __construct(private PortalPages $pages, private SearchView $search, private SubmissionForms $forms,
        private \Rbc\Polskiberlin\Account\AccountForms $accounts,
        private \Rbc\Polskiberlin\Seo\SeoMarkup $seo) {}

    public function process(ContentObjectRenderer $cObj, array $contentObjectConfiguration, array $processorConfiguration, array $processedData): array
    {
        $site = $cObj->getRequest()->getAttribute('site');
        if (!$site instanceof Site || $site->getIdentifier() !== PortalScope::SITE) {
            return $processedData;
        }
        $page = $processedData['data'];
        $code = (string)($page[PortalScope::DISTRICT_FIELD] ?? '');
        $home = (int)$page['uid'] === $site->getRootPageId();
        $district = PortalScope::DISTRICTS[$code] ?? '';
        $districts = [];
        $geometry = [];
        if ($home || $district !== '' || $page['slug'] === '/dzielnica') {
            $geometryPath = __DIR__ . '/../../Resources/Private/Geography/districts.json';
            $geometry = is_file($geometryPath) ? json_decode((string)file_get_contents($geometryPath), true, 512, JSON_THROW_ON_ERROR) : [];
        }
        foreach (PortalScope::DISTRICTS as $key => $name) {
            $uid = $this->pages->id($site, 'district:' . $key);
            if ($uid > 0) {
                $shape = $geometry[$key] ?? [];
                $districtData = ['name' => $name, 'uid' => $uid, 'active' => $key === $code];
                if ($shape !== []) {
                    [$first, $second] = array_pad(explode('-', $name, 2), 2, '');
                    $shape['first'] = $second === '' ? $first : $first . '-';
                    $shape['second'] = $second;
                    $districtData['geometry'] = $shape;
                }
                $districts[] = $districtData;
            }
        }
        $paths = [
            'search' => '/szukaj', 'calendar' => '/kalendarz', 'map' => '/mapa', 'organizations' => '/organizacje',
            'events' => '/wydarzenia', 'places' => '/miejsca', 'about' => '/o-nas',
            'add' => '/dodaj', 'contact' => '/kontakt', 'terms' => '/regulamin', 'privacy' => '/polityka-prywatnosci',
            'districtIndex' => '/dzielnica',
            'login' => '/login', 'register' => '/rejestracja', 'account' => '/konto', 'legal' => '/informacje-prawne', 'faq' => '/faq',
        ];
        $links = [];
        foreach ($paths as $key => $path) {
            $links[$key] = $this->pages->id($site, $path);
        }
        $request = $cObj->getRequest();
        $this->seo->page($request, $site, $page, $districts);
        $account = in_array($page['slug'], ['/login', '/rejestracja', '/konto'], true) ? $this->accounts->view($request, $page['slug']) : null;
        $processedData['portal'] = [
            'account' => $account,
            'root' => $site->getRootPageId(),
            'districtCode' => $code,
            'form' => in_array($page['slug'], ['/dodaj', '/kontakt'], true) ? $this->forms->view($cObj->getRequest(), $page['slug']) : null,
            'explore' => isset(\Rbc\Polskiberlin\Search\SearchQuery::VIEWS[$page['slug']])
                ? $this->search->data($cObj->getRequest(), $site, $page['slug']) : null,
            'home' => $home,
            'district' => $district,
            'districts' => $districts,
            'headline' => trim((string)($page['subtitle'] ?? '')),
            'intro' => trim((string)($page['abstract'] ?? '')),
            'links' => $links,
            'footerLinks' => $this->footerLinks($site),
            'footerAssets' => self::footerAssets(__DIR__ . '/../../Resources/Public/Images/Responsive'),
            'catalog' => in_array($page['slug'], array_merge(array_column(PortalPages::SECTIONS, 'list'), array_column(PortalPages::SECTIONS, 'detail')), true),
        ];

        return $processedData;
    }

    /** Dostępność kompletu grafik opcjonalnych (także w wydaniu publicznym). */
    public static function footerAssets(string $directory): array
    {
        $pair = static fn(string $a, string $b): bool => is_file($directory . '/' . $a) && is_file($directory . '/' . $b);
        return [
            'rbc' => $pair('rbc-120.webp', 'rbc-250.webp'),
            'senate' => $pair('senat-112.webp', 'senat-200.webp'),
            'symbols' => $pair('symbole-152.webp', 'symbole-300.webp'),
        ];
    }

    private function footerLinks(Site $site): array
    {
        $pagesByUid = array_column($this->pages->bySlug($site), null, 'uid');
        $settings = $site->getSettings();
        $links = [];

        foreach (self::FOOTER_PAGES as $key => $page) {
            $uid = (int)$settings->get('polskiberlin.footer.' . $key, 0);
            if (!isset($pagesByUid[$uid])) {
                $uid = $this->pages->id($site, $page['slug']);
            }
            if ($uid > 0) {
                $links[] = ['uid' => $uid, 'label' => $page['label']];
            }
        }

        return $links;
    }
}
