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

use Rbc\Polskiberlin\Backend\PortalScope;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Seo\XmlSitemap\PagesXmlSitemapDataProvider;

final class PortalPagesSitemap extends PagesXmlSitemapDataProvider
{
    protected function getPages(): array
    {
        $site = $this->request->getAttribute('site');
        if (!$site instanceof Site || $site->getIdentifier() !== PortalScope::SITE) {
            return [];
        }
        $policy = GeneralUtility::makeInstance(SeoPolicy::class);
        return array_values(array_filter(parent::getPages(), static fn(array $page): bool =>
            empty($page['hidden']) && empty($page['t3ver_wsid'])
            && (empty($page['is_siteroot']) || (int)$page['uid'] === $site->getRootPageId())
            && $policy->isPageIndexable($page)
        ));
    }
}
