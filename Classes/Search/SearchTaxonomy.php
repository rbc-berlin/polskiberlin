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
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;

final class SearchTaxonomy
{
    private array $branches = [];

    public function __construct(private readonly ConnectionPool $pool, private readonly PortalScope $scope) {}

    public function reset(): void
    {
        $this->branches = [];
    }

    /** @return array<int, string> */
    public function labels(string $branch): array
    {
        return array_column($this->categories($branch), 'title', 'uid');
    }

    public function expandTopics(array $uids): array
    {
        if ($uids === []) {
            return [];
        }
        $codes = array_column($this->categories('topics'), PortalScope::CATEGORY_FIELD, 'uid');
        $selection = array_intersect_key($codes, array_fill_keys($uids, true));
        $expanded = [0];
        foreach ($codes as $uid => $code) {
            foreach ($selection as $parent) {
                if ($code === $parent || str_starts_with($code, $parent . '.')) {
                    $expanded[] = $uid;
                    break;
                }
            }
        }

        return $expanded;
    }

    /** Mapowanie przypisanej kategorii na wszystkie odpowiadające jej wartości filtra. */
    public function facetMatches(): array
    {
        $topics = array_column($this->categories('topics'), 'uid', PortalScope::CATEGORY_FIELD);
        $matches = [];
        foreach ($topics as $code => $uid) {
            $path = $code;
            while (isset($topics[$path])) {
                $matches['topics'][(int)$uid][] = (int)$topics[$path];
                $path = substr($path, 0, (int)strrpos($path, '.'));
            }
        }
        $audiences = array_column($this->categories('audiences'), 'uid', PortalScope::CATEGORY_FIELD);
        if (isset($audiences['audiences.wszyscy'])) {
            $matches['audiences'][(int)$audiences['audiences.wszyscy']] = array_map('intval', array_values($audiences));
        }
        return $matches;
    }

    public function audienceIds(int $selected): array
    {
        $ids = array_column($this->categories('audiences'), 'uid', PortalScope::CATEGORY_FIELD);
        return in_array($selected, array_map('intval', $ids), true)
            ? array_values(array_unique([$selected, (int)($ids['audiences.wszyscy'] ?? 0)])) : [];
    }

    private function categories(string $branch): array
    {
        if (isset($this->branches[$branch])) {
            return $this->branches[$branch];
        }
        $query = $this->pool->getQueryBuilderForTable('sys_category');
        $query->setRestrictions(new FrontendRestrictionContainer());
        $expr = $query->expr();

        return $this->branches[$branch] = $query->select('uid', 'title', PortalScope::CATEGORY_FIELD)->from('sys_category')->where(
            $expr->eq('pid', $this->scope->taxonomyPid() ?: -1),
            $expr->eq('t3ver_wsid', 0),
            $expr->eq('sys_language_uid', 0),
            $expr->like(PortalScope::CATEGORY_FIELD, $query->createNamedParameter($query->escapeLikeWildcards($branch . '.') . '%')),
        )->orderBy('uid')->executeQuery()->fetchAllAssociative();
    }

    /** @return array<int, array<int, string>> */
    public function related(string $table, string $field, array $uids, string $branch): array
    {
        $query = $this->pool->getQueryBuilderForTable('sys_category_record_mm');
        $expr = $query->expr();
        $list = $query->select('uid_foreign', 'uid_local')->from('sys_category_record_mm')->where(
            $expr->eq('tablenames', $query->createNamedParameter($table)),
            $expr->eq('fieldname', $query->createNamedParameter($field)),
            $expr->in('uid_foreign', $query->createNamedParameter($uids, Connection::PARAM_INT_ARRAY)),
        )->orderBy('uid_local')->executeQuery();
        $labels = $this->labels($branch);
        $related = [];
        foreach ($list->iterateAssociative() as $row) {
            $categoryId = (int)$row['uid_local'];
            if (isset($labels[$categoryId])) {
                $related[(int)$row['uid_foreign']][$categoryId] = $labels[$categoryId];
            }
        }

        return $related;
    }
}

