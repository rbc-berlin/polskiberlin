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

use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final readonly class IndexJournal
{
    public function __construct(private SearchScope $scope, private PortalIndexer $indexer) {}

    public function remember(array $targets): void
    {
        $targets = array_filter($targets);
        if ($targets === []) {
            return;
        }
        $directory = $this->directory();
        $file = $directory . '/' . bin2hex(random_bytes(16));
        $data = json_encode($targets, JSON_THROW_ON_ERROR);
        if (file_put_contents($file . '.tmp', $data, LOCK_EX) !== strlen($data) || !rename($file . '.tmp', $file . '.json')) {
            throw new \RuntimeException('Nie zapisano kolejki indeksu polski.berlin.');
        }
    }

    public function status(): array
    {
        $files = $this->files();
        $oldest = $files === [] ? null : min(array_map(static fn(string $file): int => (int)@filemtime($file), $files));
        return ['pending' => count($files), 'oldestSeconds' => $oldest ? max(0, time() - $oldest) : null];
    }

    public function retry(): array
    {
        $lock = fopen($this->directory() . '/drain.lock', 'c+');
        if ($lock === false) {
            throw new \RuntimeException('Nie otwarto blokady kolejki indeksu polski.berlin.');
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new \RuntimeException('Nie rozpoczęto aktualizacji kolejki indeksu polski.berlin.');
            }
            $files = $this->files();
            $targets = [];
            foreach ($files as $file) {
                $data = file_get_contents($file);
                $changes = json_decode((string)$data, true, 512, JSON_THROW_ON_ERROR);
                foreach (array_intersect_key($changes, SearchDocument::INDEX_TYPES) as $kind => $uids) {
                    foreach ($uids as $uid) {
                        if (is_int($uid) && $uid > 0) {
                            $targets[$kind][$uid] = $uid;
                        }
                    }
                }
            }

            $result = $targets === [] ? ['indexed' => 0, 'added' => 0, 'updated' => 0, 'removed' => 0]
                : $this->indexer->refreshDocuments(array_map('array_values', $targets));
            // Potwierdzenie dopiero po transakcji. Powtórzenie nie zmienia poprawnych dokumentów.
            foreach ($files as $file) {
                if (!unlink($file)) {
                    throw new \RuntimeException('Nie potwierdzono operacji z kolejki indeksu polski.berlin.');
                }
            }
            return $result + ['batches' => count($files), 'targets' => array_sum(array_map('count', $targets))];
        } finally {
            fclose($lock);
        }
    }

    private function files(): array
    {
        return glob($this->directory() . '/*.json') ?: [];
    }

    private function directory(): string
    {
        $directory = Environment::getVarPath() . '/polskiberlin-index/' . $this->scope->indexPid();
        GeneralUtility::mkdir_deep($directory);
        return $directory;
    }
}
