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

use Tpwd\KeSearch\Indexer\IndexerRunner;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

final readonly class IndexStorage
{
    public function __construct(private ConnectionPool $pool, private SearchScope $scope, private IndexerRunner $keSearch) {}

    /** @return array{indexed:int, added:int, updated:int, removed:int} */
    public function refresh(callable $sources, ?array $targets = null): array
    {
        $pid = $this->scope->indexPid();
        $db = $this->pool->getConnectionForTable(SearchScope::TABLE);
        $lock = 'rbc.polskiberlin.ke_search.' . $pid;
        if ((int)$db->fetchOne('SELECT GET_LOCK(?, 10)', [$lock]) !== 1) {
            throw new \RuntimeException('Trwa aktualizacja indeksu polski.berlin.');
        }
        try {
            $documents = [];
            foreach ($sources() as $document) {
                if (!isset(SearchDocument::INDEX_TYPES[$document->kind]) || $document->uid <= 0 || $document->targetPid <= 0
                    || $document->title === '' || $document->url === '' || isset($documents[$document->key()])
                    || !$this->scope->accepts($document)
                ) {
                    throw new \RuntimeException('Nieprawidłowe lub powtórzone źródło indeksu polski.berlin.');
                }
                $documents[$document->key()] = $this->fields($pid, $document);
            }

            return $db->transactional(fn(): array => $this->reconcile($db, $pid, $documents, $targets));
        } finally {
            $db->fetchOne('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private function fields(int $pid, SearchDocument $doc): array
    {
        $tags = [...array_map(static fn($key) => 'district_' . str_replace('-', '_', $key), $doc->districts),
            ...array_map(static fn($uid) => 'topic_' . $uid, $doc->topics)];
        $searchable = implode(' ', [$doc->title, $doc->summary, $doc->body, $doc->aliases]);
        $params = $doc->kind === 'page' ? '' : '&' . http_build_query([
            'tx_polskiberlin_' . $doc->kind . 'detail' => [
                'controller' => 'Catalog', 'action' => 'show' . ucfirst($doc->kind), 'record' => $doc->uid,
            ],
        ]);
        return $this->keSearch->createFieldValuesForIndexing(
            $pid, $doc->title, SearchDocument::INDEX_TYPES[$doc->kind], (string)$doc->targetPid,
            $doc->body, implode(',', $tags), $params, $doc->summary, 0, 0, 0, '0',
            [
                'orig_uid' => (string)$doc->uid,
                'orig_pid' => $doc->sourcePid,
                'hash' => $doc->signature(),
                'hidden_content' => SearchText::fold($searchable) . ' ' . SearchText::shortTokens($searchable),
            ],
        );
    }

    private function oldRows(Connection $db, int $pid, ?array $targets): iterable
    {
        $table = SearchScope::TABLE;
        if ($targets === null) {
            yield from $db->executeQuery(
                'SELECT * FROM ' . $table . ' WHERE pid = ? AND language = 0 AND type IN (?) ORDER BY uid',
                [$pid, array_values(SearchDocument::INDEX_TYPES)], [Connection::PARAM_INT, Connection::PARAM_STR_ARRAY],
            )->iterateAssociative();
            return;
        }
        foreach (array_intersect_key($targets, SearchDocument::INDEX_TYPES) as $kind => $uids) {
            foreach (array_chunk(array_map('strval', $uids), 250) as $batch) {
                yield from $db->executeQuery(
                    'SELECT * FROM ' . $table . ' WHERE pid = ? AND language = 0 AND type = ? AND orig_uid IN (?) ORDER BY uid',
                    [$pid, SearchDocument::INDEX_TYPES[$kind], $batch],
                    [Connection::PARAM_INT, Connection::PARAM_STR, Connection::PARAM_STR_ARRAY],
                )->iterateAssociative();
            }
        }
    }

    private function reconcile(Connection $db, int $pid, array $documents, ?array $targets): array
    {
        $table = SearchScope::TABLE;

        $counts = ['indexed' => count($documents), 'added' => 0, 'updated' => 0, 'removed' => 0];
        $obsolete = [];
        foreach ($this->oldRows($db, $pid, $targets) as $row) {
            $key = array_search($row['type'], SearchDocument::INDEX_TYPES, true) . ':' . $row['orig_uid'];
            $identity = [
                'uid' => (int)$row['uid'], 'pid' => $pid, 'language' => 0,
                'type' => $row['type'], 'orig_uid' => $row['orig_uid'],
            ];
            if (!isset($documents[$key])) {
                $obsolete[] = $identity;
                continue;
            }

            $fields = $documents[$key];
            unset($documents[$key], $fields['crdate']);
            foreach ($fields as $field => $value) {
                if ($field !== 'tstamp' && (string)$row[$field] !== (string)$value) {
                    $counts['updated'] += $db->update($table, $fields, $identity);
                    break;
                }
            }
        }
        foreach ($documents as $fields) {
            $counts['added'] += $db->insert($table, $fields);
        }
        foreach ($obsolete as $identity) {
            $counts['removed'] += $db->delete($table, $identity);
        }

        return $counts;
    }
}

