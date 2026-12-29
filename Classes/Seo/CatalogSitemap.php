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

namespace Rbc\Polskiberlin\Seo;

use Psr\Http\Message\ServerRequestInterface;
use Rbc\Polskiberlin\Backend\PortalScope;
use Rbc\Polskiberlin\Domain\Repository\CatalogSelection;
use Rbc\Polskiberlin\Frontend\PortalPages;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Seo\XmlSitemap\AbstractXmlSitemapDataProvider;

final class CatalogSitemap extends AbstractXmlSitemapDataProvider
{
    public function __construct(ServerRequestInterface $request, string $key, array $config = [], ?ContentObjectRenderer $cObj = null)
    {
        parent::__construct($request, $key, $config, $cObj);
        $site = $request->getAttribute('site');
        if (!$site instanceof Site || $site->getIdentifier() !== PortalScope::SITE || !isset(PortalPages::SECTIONS[$key])) {
            return;
        }
        $catalog = GeneralUtility::makeInstance(CatalogSelection::class);
        $pages = new PortalPages(GeneralUtility::makeInstance(PageRepository::class));
        foreach ($catalog->seoCandidates($key) as $entry) {
            $record = $entry['record'];
            if (CatalogMetadata::isIndexable($record)) {
                $url = $pages->detail($site, $key, $record->getUid(), true);
                if ($url !== '' && !str_contains($url, '?')) {
                    $this->items[] = ['loc' => $url, 'lastMod' => $entry['lastMod']];
                }
            }
        }
    }
}
