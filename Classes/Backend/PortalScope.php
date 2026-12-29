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

namespace Rbc\Polskiberlin\Backend;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;

final readonly class PortalScope
{
    public const SITE = 'polskiberlin';
    public const CATEGORY_FIELD = 'tx_polskiberlin_key';
    public const DISTRICT_FIELD = 'tx_polskiberlin_district_code';
    public const DISTRICTS = [
        'mitte' => 'Mitte',
        'friedrichshain-kreuzberg' => 'Friedrichshain-Kreuzberg',
        'pankow' => 'Pankow',
        'charlottenburg-wilmersdorf' => 'Charlottenburg-Wilmersdorf',
        'spandau' => 'Spandau',
        'steglitz-zehlendorf' => 'Steglitz-Zehlendorf',
        'tempelhof-schoeneberg' => 'Tempelhof-Schöneberg',
        'neukoelln' => 'Neukölln',
        'treptow-koepenick' => 'Treptow-Köpenick',
        'marzahn-hellersdorf' => 'Marzahn-Hellersdorf',
        'lichtenberg' => 'Lichtenberg',
        'reinickendorf' => 'Reinickendorf',
    ];

    public function __construct(private SiteFinder $siteFinder, private ConnectionPool $connectionPool) {}

    public function containsPage(int $uid): bool
    {
        if ($uid <= 0) {
            return false;
        }
        try {
            return $this->siteFinder->getSiteByPageId($uid)->getIdentifier() === self::SITE;
        } catch (SiteNotFoundException) {
            return false;
        }
    }

    public function taxonomyPid(): int
    {
        try {
            return (int)$this->siteFinder->getSiteByIdentifier(self::SITE)
                ->getSettings()->get('polskiberlin.taxonomy.storagePid', 0);
        } catch (SiteNotFoundException) {
            return 0;
        }
    }

    public function catalogPid(string $kind): int
    {
        try {
            $pid = (int)$this->siteFinder->getSiteByIdentifier(self::SITE)
                ->getSettings()->get('polskiberlin.catalog.' . $kind . 'Pid', 0);
        } catch (SiteNotFoundException) {
            return 0;
        }
        if (!$this->containsPage($pid)) {
            return 0;
        }
        $folder = $this->connectionPool->getConnectionForTable('pages')
            ->select(['uid'], 'pages', ['uid' => $pid, 'doktype' => 254, 'deleted' => 0])
            ->fetchOne();

        return $folder === false ? 0 : (int)$folder;
    }

    public function districtOf(array $page): ?string
    {
        if ((int)($page['doktype'] ?? 0) !== 1 || (int)($page['sys_language_uid'] ?? 0) !== 0
            || (int)($page['t3ver_wsid'] ?? 0) !== 0 || (int)($page['is_siteroot'] ?? 0) !== 0
        ) {
            return null;
        }
        $code = $page[self::DISTRICT_FIELD] ?? '';
        if (is_array($code)) {
            $code = $code[0] ?? '';
        }
        if ($code === '' && preg_match('~^/dzielnica/([a-z-]+)$~D', (string)($page['slug'] ?? ''), $matches)) {
            $code = $matches[1];
        }
        if (!isset(self::DISTRICTS[$code]) || !$this->containsPage((int)($page['uid'] ?? 0))) {
            return null;
        }
        $parent = $this->connectionPool->getConnectionForTable('pages')
            ->select(['slug', 'pid'], 'pages', ['uid' => (int)($page['pid'] ?? 0), 'deleted' => 0])
            ->fetchAssociative();
        $root = $this->siteFinder->getSiteByIdentifier(self::SITE)->getRootPageId();

        return $parent && $parent['slug'] === '/dzielnica' && (int)$parent['pid'] === $root ? $code : null;
    }

    public function showDistrictField(array $parameters): bool
    {
        return $this->districtOf($parameters['record']) !== null;
    }

    public function showPageSearchFields(array $parameters): bool
    {
        $page = $parameters['record'];
        if ((int)($page['doktype'] ?? 1) !== 1 || (int)($page['sys_language_uid'] ?? 0) !== 0) {
            return false;
        }
        $uid = (int)($page['uid'] ?? 0);
        $pid = (int)($page['pid'] ?? 0);

        return $this->containsPage($uid > 0 ? $uid : abs($pid));
    }

    public function showPageDistrictAssignment(array $parameters): bool
    {
        return $this->showPageSearchFields($parameters) && !$this->showDistrictField($parameters);
    }
}
