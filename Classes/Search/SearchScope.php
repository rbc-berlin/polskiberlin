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

namespace Rbc\Polskiberlin\Search;

use Rbc\Polskiberlin\Backend\PortalScope;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

final readonly class SearchScope
{
    public const TABLE = 'tx_kesearch_index';
    public const SETTING = 'polskiberlin.search.storagePid';

    public function __construct(
        private SiteFinder $sites,
        private PortalScope $portal,
        private ConnectionPool $pool,
    ) {}

    public function site(): Site
    {
        return $this->sites->getSiteByIdentifier(PortalScope::SITE);
    }

    public function indexPid(): int
    {
        $pid = (int)$this->site()->getSettings()->get(self::SETTING, 0);
        if (!$this->portal->containsPage($pid) || in_array($pid, [
            $this->portal->taxonomyPid(),
            $this->portal->catalogPid('event'),
            $this->portal->catalogPid('organization'),
            $this->portal->catalogPid('place'),
        ], true)) {
            throw new \RuntimeException('Wskaż osobny magazyn indeksu w witrynie polski.berlin.');
        }

        $folder = $this->pool->getConnectionForTable('pages')->select(
            ['uid'], 'pages', ['uid' => $pid, 'doktype' => 254, 'deleted' => 0, 't3ver_wsid' => 0],
        )->fetchOne();
        if (!$folder) {
            throw new \RuntimeException('Magazyn indeksu polski.berlin musi być folderem systemowym w Live.');
        }

        return $pid;
    }

    public function accepts(SearchDocument $document): bool
    {
        if (!$this->portal->containsPage($document->targetPid)) {
            return false;
        }
        if ($document->kind === 'page') {
            return $document->uid === $document->targetPid;
        }

        return $document->sourcePid > 0 && $document->sourcePid === $this->portal->catalogPid($document->kind);
    }
}

