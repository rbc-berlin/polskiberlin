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
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Site\Entity\Site;

final class PortalPages
{
    private array $pagesByRoot = [];

    public const SECTIONS = [
        'event' => ['list' => '/wydarzenia', 'detail' => '/wydarzenie', 'title' => 'Wydarzenia', 'description' => 'Sprawdź, co dzieje się w polskim Berlinie.', 'action' => 'Zobacz wydarzenie', 'icon' => 'calendar'],
        'organization' => ['list' => '/organizacje', 'detail' => '/organizacja', 'title' => 'Organizacje polonijne', 'description' => 'Poznaj polskie organizacje, instytucje i inicjatywy działające w Berlinie.', 'action' => 'Zobacz profil', 'icon' => 'people'],
        'place' => ['list' => '/miejsca', 'detail' => '/miejsce', 'title' => 'Miejsca', 'description' => 'Odkrywaj miejsca związane z polską społecznością Berlina.', 'action' => 'Zobacz miejsce', 'icon' => 'pin'],
    ];

    public function __construct(private readonly PageRepository $pages) {}

    public function reset(): void
    {
        $this->pagesByRoot = [];
    }

    public function bySlug(Site $site): array
    {
        $root = $site->getRootPageId();
        if (!isset($this->pagesByRoot[$root])) {
            $children = $this->pages->getMenu($root, '*', 'sorting');
            $bySlug = array_column($children, null, 'slug');
            if (isset($bySlug['/dzielnica'])) {
                $districtPages = $this->pages->getMenu((int)$bySlug['/dzielnica']['uid'], '*', 'sorting');
                foreach ($districtPages as $page) {
                    $code = $page[PortalScope::DISTRICT_FIELD] ?? '';
                    if (isset(PortalScope::DISTRICTS[$code])) {
                        $bySlug['district:' . $code] = $page;
                    }
                }
            }
            $this->pagesByRoot[$root] = $bySlug;
        }
        return $this->pagesByRoot[$root];
    }

    public function id(Site $site, string $slug): int
    {
        return $slug === '/' ? $site->getRootPageId() : (int)($this->bySlug($site)[$slug]['uid'] ?? 0);
    }

    public function url(Site $site, string $slug, array $arguments = [], bool $absolute = false): string
    {
        $uid = $this->id($site, $slug);
        return $uid > 0 ? (string)$site->getRouter()->generateUri(
            $uid,
            $arguments,
            '',
            $absolute ? RouterInterface::ABSOLUTE_URL : RouterInterface::ABSOLUTE_PATH,
        ) : '';
    }

    public function detail(Site $site, string $kind, int $uid, bool $absolute = false): string
    {
        return $this->url(
            $site,
            self::SECTIONS[$kind]['detail'],
            ['tx_polskiberlin_' . $kind . 'detail' => ['controller' => 'Catalog', 'action' => 'show' . ucfirst($kind), 'record' => $uid]],
            $absolute,
        );
    }
}
