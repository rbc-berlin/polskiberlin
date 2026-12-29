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

use Tpwd\KeSearch\Domain\Search\SearchRequest;
use Tpwd\KeSearch\Service\SearchService;
use Tpwd\KeSearch\Lib\Db;

final class SearchCandidates
{
    public const LIMIT = 18000;

    /** @var list<string> */
    private static array $types = [];

    public function __construct(private readonly SearchService $search) {}

    public function find(int $pid, array $words, array $kinds): array
    {
        $types = array_intersect_key(SearchDocument::INDEX_TYPES, array_fill_keys($kinds, true));
        $previous = self::$types;
        self::$types = array_values($types);
        try {
            $result = $this->search->search(new SearchRequest(
                searchWord: implode(' ', array_map(SearchText::indexWord(...), $words)),
                startingPoints: (string)$pid,
                conf: [
                    'resultsPerPage' => self::LIMIT + 1,
                    'sortByAdmin' => 'score DESC, uid ASC',
                    'sortWithoutSearchword' => 'uid ASC',
                    'hiddenfilters' => '',
                    'filters' => '',
                ],
            ));
        } finally {
            self::$types = $previous;
        }

        $rows = $result->getResults();
        if (count($rows) > self::LIMIT || $result->getTotalCount() > self::LIMIT) {
            throw new SearchWorkLimit();
        }

        $kindsByType = array_flip($types);
        $candidates = [];
        foreach ($rows as $row) {
            if ((int)$row['pid'] !== $pid || (int)$row['language'] !== 0 || !isset($kindsByType[$row['type']])
                || !ctype_digit((string)$row['orig_uid']) || (int)$row['orig_uid'] <= 0
            ) {
                continue;
            }
            $candidates[$kindsByType[$row['type']]][(int)$row['orig_uid']][(string)$row['hash']] ??= (float)($row['score'] ?? 0);
        }

        return $candidates;
    }

    /** Hak ke_search działa wyłącznie w trakcie odczytu kandydatów portalu. */
    public function getQueryParts(array $parts, Db $db, string $searchwordQuoted): array
    {
        if (self::$types === [] || $parts['FROM'] !== SearchScope::TABLE) {
            return $parts;
        }
        // Wartości pochodzą ze stałej INDEX_TYPES. ke_search nadal oblicza trafność i uprawnienia.
        $types = "'" . implode("','", self::$types) . "'";
        $parts['WHERE'] .= ' AND tx_kesearch_index.language = 0 AND tx_kesearch_index.type IN (' . $types . ')';
        // Wystarcza jeden dodatkowy wiersz ponad budżet. Nie liczymy ponownie całego zbioru dopasowań.
        $parts['SELECT'] = str_replace(
            ['SQL_CALC_FOUND_ROWS ', 'tx_kesearch_index.*'],
            ['', 'tx_kesearch_index.uid, tx_kesearch_index.pid, tx_kesearch_index.language, tx_kesearch_index.type, tx_kesearch_index.orig_uid, tx_kesearch_index.hash'],
            $parts['SELECT'],
        );
        return $parts;
    }
}
