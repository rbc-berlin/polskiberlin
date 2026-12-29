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
use TYPO3\CMS\Core\Site\SiteFinder;

final readonly class EditorialSearchSource
{
    public const TOPIC_FIELD = 'tx_polskiberlin_search_topics';

    private const UTILITY_PAGES = ['/wydarzenie', '/organizacja', '/miejsce', '/szukaj', '/kalendarz', '/konto', '/login', '/rejestracja'];
    private const TEXT_TYPES = [
        'header', 'text', 'textmedia', 'textpic', 'textteaser', 'image', 'bulletlist', 'table',
        'card', 'quote', 'accordion', 'tab', 'timeline', 'texticon',
    ];

    public function __construct(
        private ConnectionPool $pool,
        private SearchScope $scope,
        private SiteFinder $sites,
        private SearchTaxonomy $taxonomy,
    ) {}

    /** @param list<int>|null $uids */
    public function documents(?array $uids = null, bool $withText = true, ?array $searchFilters = null): iterable
    {
        if ($uids === []) {
            return;
        }
        $site = $this->scope->site();
        $root = $site->getRootPageId();
        $siteRoots = array_fill_keys(array_filter(array_map(
            static fn($other): int => $other->getRootPageId(),
            $this->sites->getAllSites(),
        ), static fn(int $uid): bool => $uid !== $root), true);
        $pages = [];
        $lines = [];

        if ($uids === null) {
            $queue = [$root];
            $uids = [];
            $this->pageLine($root, $root, $siteRoots, $pages, $lines);
            while ($queue !== []) {
                $parents = array_values(array_filter($queue, static fn(int $uid): bool => $lines[$uid] !== []));
                array_push($uids, ...$parents);
                $queue = [];
                if ($searchFilters !== null && count($uids) > SearchCandidates::LIMIT) {
                    throw new SearchWorkLimit();
                }
                foreach (array_chunk($parents, 250) as $batch) {
                    foreach ($this->pageRows('pid', $batch, $searchFilters !== null ? SearchCandidates::LIMIT + 1 : null) as $row) {
                        $uid = (int)$row['uid'];
                        if (!array_key_exists($uid, $pages)) {
                            $pages[$uid] = $row;
                            $this->pageLine($uid, $root, $siteRoots, $pages, $lines);
                            $queue[] = $uid;
                        }
                    }
                    if ($searchFilters !== null && count($pages) > SearchCandidates::LIMIT) {
                        throw new SearchWorkLimit();
                    }
                }
            }
        } else {
            foreach (array_chunk($uids, 250) as $batch) {
                foreach ($this->pageRows('uid', $batch, null) as $row) {
                    $pages[(int)$row['uid']] = $row;
                }
            }
        }

        $visible = [];
        foreach ($uids as $uid) {
            $line = $this->pageLine($uid, $root, $siteRoots, $pages, $lines);
            $page = $line[0] ?? null;
            if (!$page || (int)$page['no_search'] !== 0 || in_array($page['slug'], self::UTILITY_PAGES, true)) {
                continue;
            }
            $district = PageDistrict::resolve($line);
            if (!isset($searchFilters['district']) || $district === $searchFilters['district']) {
                $visible[$uid] = [$page, $district];
            }
        }
        foreach (array_chunk(array_keys($visible), 250) as $batch) {
            $content = $withText ? $this->content($batch) : [];
            $topics = $this->taxonomy->related('pages', self::TOPIC_FIELD, $batch, 'topics');
            foreach ($batch as $uid) {
                [$page, $district] = $visible[$uid];
                $url = (string)$site->getRouter()->generateUri($uid, [], '', \TYPO3\CMS\Core\Routing\RouterInterface::ABSOLUTE_PATH);
                yield new SearchDocument(
                    'page', $uid, (int)$page['pid'], $uid, $url, SearchText::plain($page['title']),
                    SearchText::plain((string)(($page['tx_kesearch_abstract'] ?? '') ?: ($page['description'] ?? ''))),
                    $withText ? SearchText::plain(implode(' ', [
                        $page['subtitle'] ?? '', $page['abstract'] ?? '',
                        ...((int)$page['content_from_pid'] === 0 ? ($content[$uid] ?? []) : []),
                        ...array_values($topics[$uid] ?? []),
                        PortalScope::DISTRICTS[$district] ?? '',
                    ])) : '',
                    $withText ? SearchText::plain((string)($page['keywords'] ?? '')) : '',
                    array_keys($topics[$uid] ?? []),
                    $district ? [$district] : [],
                );
            }
        }
    }

    private function pageRows(string $field, array $uids, ?int $limit): iterable
    {
        $query = $this->pool->getQueryBuilderForTable('pages');
        $query->getRestrictions()->removeAll();
        $expr = $query->expr();
        return $query->select('*')->from('pages')->where(
            $expr->in($field, $query->createNamedParameter($uids, Connection::PARAM_INT_ARRAY)),
            $expr->eq('deleted', 0), $expr->eq('doktype', 1), $expr->eq('sys_language_uid', 0), $expr->eq('t3ver_wsid', 0),
        )->setMaxResults($limit)->executeQuery()->iterateAssociative();
    }

    private function pageLine(int $uid, int $root, array $siteRoots, array &$pages, array &$lines, array $seen = []): array
    {
        if (isset($lines[$uid])) {
            return $lines[$uid];
        }
        if ($uid <= 0 || isset($siteRoots[$uid]) || isset($seen[$uid])) {
            return [];
        }
        $page = $pages[$uid] ??= $this->pool->getConnectionForTable('pages')->select(
            ['*'], 'pages', ['uid' => $uid, 'deleted' => 0, 'doktype' => 1, 'sys_language_uid' => 0, 't3ver_wsid' => 0],
        )->fetchAssociative();
        if (!$page || !$this->isPublic($page) || ($uid !== $root && (int)$page['is_siteroot'] !== 0)) {
            return $lines[$uid] = [];
        }
        if ($uid === $root) {
            return $lines[$uid] = [$page];
        }
        $seen[$uid] = true;
        $parents = $this->pageLine((int)$page['pid'], $root, $siteRoots, $pages, $lines);

        return $lines[$uid] = $parents ? [$page, ...$parents] : [];
    }

    private function isPublic(array $row): bool
    {
        $now = time();

        return (int)$row['hidden'] === 0
            && (int)$row['starttime'] <= $now
            && ((int)$row['endtime'] === 0 || (int)$row['endtime'] > $now)
            && trim((string)$row['fe_group'], ',0 ') === '';
    }

    private function content(array $uids): array
    {
        $query = $this->pool->getQueryBuilderForTable('tt_content');
        $expr = $query->expr();
        $rows = $query->select('pid', 'header', 'subheader', 'bodytext', 'hidden', 'starttime', 'endtime', 'fe_group', 'header_layout')
            ->from('tt_content')
            ->where(
                $expr->in('pid', $query->createNamedParameter($uids, Connection::PARAM_INT_ARRAY)),
                $expr->in('CType', $query->createNamedParameter(self::TEXT_TYPES, Connection::PARAM_STR_ARRAY)),
                $expr->in('sys_language_uid', [0, -1]),
                $expr->eq('t3ver_wsid', 0),
                $expr->in('colPos', [0, 1, 2, 3]),
            )->orderBy('sorting')->addOrderBy('uid')->executeQuery();
        $content = [];
        foreach ($rows->iterateAssociative() as $row) {
            if ($this->isPublic($row)) {
                $content[(int)$row['pid']][] = (int)$row['header_layout'] === 100
                    ? (string)$row['bodytext']
                    : implode(' ', [$row['header'], $row['subheader'], $row['bodytext']]);
            }
        }

        return $content;
    }
}
