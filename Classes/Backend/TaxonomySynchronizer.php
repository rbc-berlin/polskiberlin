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
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Locking\ResourceMutex;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\StringUtility;

final readonly class TaxonomySynchronizer
{
    private const LOCK = 'polskiberlin.taxonomy';

    public function __construct(
        private ConnectionPool $connectionPool,
        private PortalScope $scope,
        private TaxonomyDictionary $dictionary,
        private ResourceMutex $mutex,
    ) {}

    public function synchronize(bool $apply): array
    {
        $this->mutex->acquireLock(self::LOCK, self::LOCK . '.sync');
        try {
            $categories = $this->connectionPool->getConnectionForTable('sys_category');
            if ($categories !== $this->connectionPool->getConnectionForTable('pages')) {
                throw new \RuntimeException('Strony i słownik muszą korzystać z tego samego połączenia TYPO3.');
            }

            return $categories->transactional(fn () => $this->run($apply));
        } finally {
            $this->mutex->releaseLock(self::LOCK);
        }
    }

    private function run(bool $apply): array
    {
        $categoryField = PortalScope::CATEGORY_FIELD;
        $districtField = PortalScope::DISTRICT_FIELD;
        $pid = $this->scope->taxonomyPid();
        $pages = $this->connectionPool->getConnectionForTable('pages');
        $storage = $pages->select(['doktype', 't3ver_wsid', 'sys_language_uid'], 'pages', ['uid' => $pid, 'deleted' => 0])->fetchAssociative();
        if (!$storage || (int)$storage['doktype'] !== 254 || (int)$storage['t3ver_wsid'] !== 0
            || (int)$storage['sys_language_uid'] !== 0 || !$this->scope->containsPage($pid)
        ) {
            throw new \RuntimeException('Ustaw PID istniejącego folderu taksonomii należącego do polski.berlin.');
        }

        $labels = $this->dictionary->labels();
        $categories = $this->connectionPool->getConnectionForTable('sys_category');
        $query = $categories->createQueryBuilder();
        $query->getRestrictions()->removeAll();
        $result = $query->select('uid', 'pid', 'parent', 'title', $categoryField, 'deleted', 't3ver_wsid', 'sys_language_uid')
            ->from('sys_category')
            ->where($query->expr()->or(
                $query->expr()->eq('pid', $query->createNamedParameter($pid)),
                $query->expr()->isNotNull($categoryField)
            ))->executeQuery();
        $existing = [];
        foreach ($result->iterateAssociative() as $row) {
            $code = $row[$categoryField];
            if (!isset($labels[$code]) || isset($existing[$code]) || (int)$row['pid'] !== $pid
                || (int)$row['deleted'] || (int)$row['t3ver_wsid'] || (int)$row['sys_language_uid']
            ) {
                throw new \RuntimeException('Kolizja słownika. Sprawdź kategorię UID ' . $row['uid'] . '.');
            }
            $existing[$code] = $row;
        }

        $districts = $this->districtPages();
        $pageWrites = [];
        foreach ($districts as $code => $page) {
            if ($page[$districtField] !== $code) {
                $pageWrites[(int)$page['uid']] = [$districtField => $code];
            }
        }

        $creates = $updates = 0;
        $levels = [];
        foreach ($labels as $code => $label) {
            $parent = TaxonomyDictionary::parentOf($code);
            if (isset($existing[$code])) {
                $actualParent = (int)$existing[$code]['parent'];
                $expectedParent = $parent === null ? 0 : (int)($existing[$parent]['uid'] ?? -1);
                if ($actualParent !== $expectedParent) {
                    throw new \RuntimeException('Niezgodna hierarchia kategorii: ' . $code . '.');
                }
                if ($existing[$code]['title'] !== $label) {
                    ++$updates;
                }
            } else {
                ++$creates;
            }
            $depth = $parent === null ? 0 : substr_count($code, '.') + 1;
            $levels[$depth][$code] = $label;
        }

        if ($apply) {
            ksort($levels);
            foreach ($levels as $level) {
                $this->writeLevel($pid, $level, $existing);
            }
            if ($pageWrites !== []) {
                $this->store(['pages' => $pageWrites]);
            }
            $verified = $this->run(false);
            if ($verified['creates'] || $verified['updates'] || $verified['pageUpdates']) {
                throw new \RuntimeException('Weryfikacja po zapisie wykazała brakujące kategorie lub kody.');
            }
        }
        $districtUids = array_map(static fn (array $page): int => (int)$page['uid'], $districts);

        return [
            'pid' => $pid,
            'nodes' => count($labels),
            'creates' => $creates,
            'updates' => $updates,
            'pageUpdates' => count($pageWrites),
            'districtUids' => $districtUids,
        ];
    }

    private function districtPages(): array
    {
        $field = PortalScope::DISTRICT_FIELD;
        $pages = $this->connectionPool->getConnectionForTable('pages');
        $districts = [];
        $query = $pages->createQueryBuilder();
        $query->getRestrictions()->removeAll();
        $candidates = $query->select('uid', 'pid', 'slug', 'doktype', 'sys_language_uid', 't3ver_wsid', 'is_siteroot', $field)
            ->from('pages')
            ->where(
                $query->expr()->eq('deleted', 0),
                $query->expr()->or(
                    $query->expr()->like('slug', $query->createNamedParameter('/dzielnica/%')),
                    $query->expr()->neq($field, $query->createNamedParameter(''))
                )
            )->executeQuery()->iterateAssociative();
        foreach ($candidates as $page) {
            $code = $this->scope->districtOf($page);
            if ($code === null) {
                continue;
            }
            if (isset($districts[$code])) {
                throw new \RuntimeException('Więcej niż jedna strona dla dzielnicy ' . $code . '.');
            }
            $districts[$code] = $page;
        }
        if ($missing = array_diff_key(PortalScope::DISTRICTS, $districts)) {
            throw new \RuntimeException('Brak stron dzielnic: ' . implode(', ', array_keys($missing)) . '.');
        }

        return array_replace(PortalScope::DISTRICTS, $districts);
    }

    private function writeLevel(int $pid, array $labels, array &$existing): void
    {
        $records = $new = [];
        foreach ($labels as $code => $label) {
            if (isset($existing[$code])) {
                if ($existing[$code]['title'] !== $label) {
                    $records[(int)$existing[$code]['uid']] = ['title' => $label];
                }
                continue;
            }
            $parent = TaxonomyDictionary::parentOf($code);
            $id = StringUtility::getUniqueId('NEW');
            $new[$id] = $code;
            $records[$id] = [
                'pid' => $pid,
                'title' => $label,
                'parent' => $parent === null ? 0 : (int)$existing[$parent]['uid'],
                PortalScope::CATEGORY_FIELD => $code,
            ];
        }
        if ($records === []) {
            return;
        }
        $mapping = $this->store(['sys_category' => $records]);
        foreach ($new as $id => $code) {
            if (empty($mapping[$id])) {
                throw new \RuntimeException('Nie udało się zapisać kategorii ' . $code . '.');
            }
            $existing[$code] = ['uid' => $mapping[$id]];
        }
    }

    private function store(array $records): array
    {
        $handler = GeneralUtility::makeInstance(DataHandler::class);
        $handler->start($records, []);
        $handler->process_datamap();
        if ($handler->errorLog !== []) {
            throw new \RuntimeException('DataHandler zgłosił błąd zapisu. Szczegóły w module Log.');
        }

        return $handler->substNEWwithIDs;
    }
}
