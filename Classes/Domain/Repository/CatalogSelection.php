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

namespace Rbc\Polskiberlin\Domain\Repository;

use Rbc\Polskiberlin\Backend\CatalogTca;
use Rbc\Polskiberlin\Backend\PortalScope;
use Rbc\Polskiberlin\Domain\Event\EventTime;
use Rbc\Polskiberlin\Domain\Model\CatalogRecord;
use Rbc\Polskiberlin\Domain\Model\Event;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;

final readonly class CatalogSelection
{
    private const TABLES = [
        'event' => CatalogTca::EVENT,
        'organization' => CatalogTca::ORGANIZATION,
        'place' => CatalogTca::PLACE,
    ];
    private const TYPE_FIELDS = [
        'event' => ['event_type', ''],
        'organization' => ['primary_organization_type', 'additional_organization_types'],
        'place' => ['primary_place_type', 'additional_place_types'],
    ];
    private const TYPE_BRANCHES = ['event' => 'event_types', 'organization' => 'organization_types', 'place' => 'place_types'];

    public function __construct(
        private ConnectionPool $pool,
        private PortalScope $scope,
        private EventRepository $events,
        private OrganizationRepository $organizations,
        private PlaceRepository $places,
    ) {}

    public function detail(string $kind, int $uid): ?CatalogRecord
    {
        $record = $this->repository($kind)->findByIdentifier($uid);
        return $record?->isPublicAt() ? $record : null;
    }

    public function count(string $kind, array $filters): int
    {
        return (int)$this->query($kind, $filters)
            ->selectLiteral('COUNT(DISTINCT r.uid)')->executeQuery()->fetchOne();
    }

    /**
     * @return iterable<array{record: CatalogRecord, lastMod: int}>
     */
    public function seoCandidates(string $kind): iterable
    {
        $table = self::TABLES[$kind];
        $pid = $this->scope->catalogPid($kind);
        $after = 0;
        $batch = 200;
        do {
            $query = $this->builder($table);
            $query->select('r.uid', 'r.tstamp')->from($table, 'r')
                ->where($query->expr()->eq('r.pid', $pid ?: -1), $query->expr()->eq('r.sys_language_uid', 0),
                    $query->expr()->gt('r.uid', $after))
                ->orderBy('r.uid')->setMaxResults($batch);
            $rows = $query->executeQuery()->fetchAllKeyValue();
            if ($rows === []) {
                return;
            }
            $uids = array_map('intval', array_keys($rows));
            $after = max($uids);
            $dates = $kind === 'event' ? $this->lastTermChanges($pid, $uids) : [];
            $models = $this->repository($kind)->createQuery();
            foreach ($models->matching($models->in('uid', $uids))->execute() as $record) {
                $uid = $record->getUid();
                if ($record->isPublicAt() && (!($record instanceof Event) || $record->isPublicDetailAt())) {
                    yield ['record' => $record, 'lastMod' => max((int)$rows[$uid], (int)($dates[$uid] ?? 0))];
                }
            }
        } while (count($rows) === $batch);
    }

    private function lastTermChanges(int $pid, array $uids): array
    {
        $query = $this->pool->getQueryBuilderForTable(CatalogTca::EVENT_OCCURRENCE);
        $query->getRestrictions()->removeAll();
        return $query->select('event')->addSelectLiteral('MAX(tstamp) AS changed')->from(CatalogTca::EVENT_OCCURRENCE)
            ->where($query->expr()->eq('pid', $pid),
                $query->expr()->in('event', $query->createNamedParameter($uids, Connection::PARAM_INT_ARRAY)))
            ->groupBy('event')->executeQuery()->fetchAllKeyValue();
    }

    /** @return list<CatalogRecord> */
    public function records(string $kind, array $filters, int $limit, int $offset = 0): array
    {
        $query = $this->query($kind, $filters)->select('r.uid')->groupBy('r.uid');
        $title = $kind === 'event' ? 'r.title' : 'r.name';
        $sort = $filters['sort'] ?? '';
        if ($sort === 'featured') {
            $query->addSelectLiteral('MAX(r.is_featured) AS featured_sort')->addOrderBy('featured_sort', 'DESC');
        }
        if ($kind === 'event' && $sort !== 'name') {
            $archive = ($filters['range'] ?? '') === 'archive';
            $query->addSelectLiteral($archive ? 'MAX(o.starts_at) AS date_sort' : 'MIN(o.starts_at) AS date_sort')
                ->addOrderBy('date_sort', $archive ? 'DESC' : 'ASC');
        }
        $uids = array_map('intval', $query->addSelectLiteral('MIN(' . $title . ') AS title_sort')->addOrderBy('title_sort')->addOrderBy('r.uid')
            ->setFirstResult($offset)->setMaxResults($limit)->executeQuery()->fetchFirstColumn());
        return $this->recordsByIds($kind, $uids);
    }

    /** @return iterable<list<int>> */
    public function searchBatches(string $kind, ?array $uids, array $filters): iterable
    {
        if ($uids === []) {
            return;
        }
        $selection = array_intersect_key($filters, array_flip(['date', 'range', 'format', 'price', 'access', 'type', 'visibilityTime']));
        if ($kind === 'place' && isset($filters['district'])) {
            $selection['district'] = $filters['district'];
        }
        if ($uids !== null) {
            $selection['uids'] = $uids;
        }
        $after = 0;
        do {
            $query = $this->query($kind, $selection);
            $ids = array_map('intval', $query->select('r.uid')->distinct()
                ->andWhere($query->expr()->gt('r.uid', $after))->orderBy('r.uid')->setMaxResults(200)
                ->executeQuery()->fetchFirstColumn());
            if ($ids !== []) {
                yield $ids;
                $after = end($ids);
            }
        } while (count($ids) === 200);
    }

    /** @return list<CatalogRecord> */
    public function recordsByIds(string $kind, array $uids): array
    {
        if ($uids === []) {
            return [];
        }
        $models = [];
        $modelQuery = $this->repository($kind)->createQuery();
        foreach ($modelQuery->matching($modelQuery->in('uid', $uids))->execute() as $model) {
            if ($model->isPublicAt()) {
                $models[$model->getUid()] = $model;
            }
        }
        return array_values(array_intersect_key(array_replace(array_fill_keys($uids, null), $models), $models));
    }

    public function categoryOptions(string $kind, bool $types): array
    {
        $query = $this->builder('sys_category');
        $prefix = $types ? self::TYPE_BRANCHES[$kind] : 'topics';
        $field = PortalScope::CATEGORY_FIELD;
        $rows = $query->select('uid', 'title')->from('sys_category')
            ->where(
                $query->expr()->eq('pid', $query->createNamedParameter($this->scope->taxonomyPid(), Connection::PARAM_INT)),
                $query->expr()->eq('sys_language_uid', 0),
                $query->expr()->like($field, $query->createNamedParameter($query->escapeLikeWildcards($prefix . '.') . '%')),
            )->orderBy('title')->executeQuery()->fetchAllAssociative();
        return array_column($rows, 'title', 'uid');
    }

    private function query(string $kind, array $filters): QueryBuilder
    {
        $table = self::TABLES[$kind];
        $query = $this->builder($table);
        $expr = $query->expr();
        $district = (string)($filters['district'] ?? '');
        $pid = $this->scope->catalogPid($kind);
        $query->from($table, 'r')->where($expr->eq('r.pid', $pid ?: -1), $expr->eq('r.sys_language_uid', 0));
        if (!empty($filters['excludeDemo'])) {
            $query->andWhere($expr->notLike('r.slug', $query->createNamedParameter('demo-%')),
                $expr->notLike('r.slug', $query->createNamedParameter('/demo-%')));
        }
        if (isset($filters['uids'])) {
            $query->andWhere($expr->in('r.uid', $query->createNamedParameter($filters['uids'] ?: [0], Connection::PARAM_INT_ARRAY)));
        }

        if ($kind === 'event') {
            $this->eventConstraints($query, $filters, $pid, $district);
        } elseif ($kind === 'organization' && ($district !== '' || isset($filters['place']))) {
            $this->organizationLocations($query, $district, (int)($filters['place'] ?? 0), $pid);
        } elseif ($kind === 'place' && $district !== '') {
            $query->andWhere($expr->eq('r.district', $query->createNamedParameter($district)));
        }

        if (($filters['q'] ?? '') !== '') {
            $search = '%' . $query->escapeLikeWildcards($filters['q']) . '%';
            $fields = match ($kind) {
                'event' => ['title', 'summary', 'search_aliases'],
                'organization' => ['name', 'short_name', 'official_name', 'summary', 'search_aliases'],
                'place' => ['name', 'summary', 'search_aliases'],
            };
            $query->andWhere($expr->or(...array_map(
                static fn(string $field) => $expr->like('r.' . $field, $query->createNamedParameter($search)),
                $fields,
            )));
        }
        if ($kind === 'place' && ($filters['access'] ?? '') !== '') {
            $query->andWhere($expr->eq('r.wheelchair_access', $query->createNamedParameter($filters['access'])));
        }
        if ($kind === 'event' && ($filters['format'] ?? '') !== '') {
            $query->andWhere($expr->eq('r.format', $query->createNamedParameter($filters['format'])));
        }
        if ($kind === 'event' && ($filters['price'] ?? '') !== '') {
            $query->andWhere($expr->eq('r.price_policy', $query->createNamedParameter($filters['price'])));
        }
        if (($filters['topic'] ?? 0) > 0) {
            $topic = (int)$filters['topic'];
            $this->categoryJoin($query, 'tm', $table, 'topic_categories', $topic);
            $query->andWhere($expr->isNotNull('tm.uid_local'));
        }
        if (($filters['type'] ?? 0) > 0) {
            [$main, $additional] = self::TYPE_FIELDS[$kind];
            $type = (int)$filters['type'];
            $condition = $expr->eq('r.' . $main, $query->createNamedParameter($type, Connection::PARAM_INT));
            if ($additional !== '') {
                $this->categoryJoin($query, 'ty', $table, $additional, $type);
                $condition = $expr->or($condition, $expr->isNotNull('ty.uid_local'));
            }
            $query->andWhere($condition);
        }
        return $query;
    }

    private function eventConstraints(QueryBuilder $query, array $filters, int $pid, string $district): void
    {
        $expr = $query->expr();
        $query->join('r', CatalogTca::EVENT_OCCURRENCE, 'o', $expr->eq('o.event', $query->quoteIdentifier('r.uid')))
            ->andWhere(
                $expr->eq('o.pid', $pid),
                $expr->eq('r.cancellation_status', $query->createNamedParameter('scheduled')),
                $expr->eq('o.occurrence_status', $query->createNamedParameter('scheduled')),
                $expr->isNotNull('o.starts_at'),
                '(o.ends_at IS NULL OR o.ends_at > o.starts_at)',
            );
        $range = $filters['range'] ?? 'upcoming';
        if (isset($filters['date'])) {
            $query->andWhere(
                $expr->lt('o.starts_at', $query->createNamedParameter($filters['date'][1], Connection::PARAM_INT)),
                $this->endCondition($query, $filters['date'][0]),
            );
        }
        if ($range !== 'all') {
            $query->andWhere($this->endCondition($query, $filters['visibilityTime'] ?? time(), $range === 'archive'));
        }
        if ($district !== '' || isset($filters['place'])) {
            $query->andWhere(
                $expr->in('r.format', $query->createNamedParameter(['onsite', 'hybrid'], Connection::PARAM_STR_ARRAY)),
                $expr->eq('r.location_status', $query->createNamedParameter('known')),
                $this->eventLocationCondition($query, $district, (int)($filters['place'] ?? 0)),
            );
        }
        if (isset($filters['organization'])) {
            $query->join('r', CatalogTca::EVENT_ORGANIZERS, 'om', $expr->eq('om.uid_local', $query->quoteIdentifier('r.uid')))
                ->andWhere($expr->eq('om.uid_foreign', $query->createNamedParameter($filters['organization'], Connection::PARAM_INT)));
        }
    }

    /** Dla braku końca porównanie początku z północą nie wymaga stref czasowych w MySQL. */
    private function endCondition(QueryBuilder $query, int $at, bool $archive = false): string
    {
        $boundary = $query->createNamedParameter($at, Connection::PARAM_INT);
        $midnight = $query->createNamedParameter(EventTime::midnight($at), Connection::PARAM_INT);
        return $archive
            ? "(o.ends_at <= $boundary OR (o.ends_at IS NULL AND o.starts_at < $midnight))"
            : "(o.ends_at > $boundary OR (o.ends_at IS NULL AND o.starts_at >= $midnight))";
    }

    private function eventLocationCondition(QueryBuilder $query, string $district, int $place): string
    {
        // Ograniczenia widoczności Place dotyczą tylko gałęzi katalogowej.
        $places = $this->builder(CatalogTca::PLACE);
        $places->select('p.uid')->from(CatalogTca::PLACE, 'p')
            ->where($places->expr()->eq('p.pid', $this->scope->catalogPid('place') ?: -1),
                'p.sys_language_uid = 0', $this->visibleLocation($query));
        if ($place > 0) {
            $places->andWhere($places->expr()->eq('p.uid', $place));
        }
        if ($district !== '') {
            $places->andWhere('p.district = ' . $query->createNamedParameter($district));
        }
        $catalog = "(CASE WHEN o.location_mode = 'catalog' THEN o.place_override"
            . " WHEN o.location_mode = 'inherit' AND r.location_mode = 'catalog' THEN r.default_place END)"
            . ' IN (' . $places->getSQL() . ')';
        if ($place > 0 || $district === '') {
            return $catalog;
        }
        $custom = fn(string $alias): string => "($alias.location_mode = 'custom' AND $alias.district = "
            . $query->createNamedParameter($district) . ' AND ' . $this->visibleLocation($query, $alias) . ')';
        return '(' . $catalog . ' OR ' . $custom('o') . " OR (o.location_mode = 'inherit' AND " . $custom('r') . '))';
    }

    private function organizationLocations(QueryBuilder $query, string $district, int $placeUid, int $pid): void
    {
        // Podzapytanie zachowuje organizacje bez powiązań i respektuje widoczność obu rekordów.
        $links = $this->builder(CatalogTca::ORGANIZATION_PLACE);
        $expr = $links->expr();
        $links->select('op.organization')->from(CatalogTca::ORGANIZATION_PLACE, 'op')
            ->join('op', CatalogTca::PLACE, 'p', $expr->eq('p.uid', $links->quoteIdentifier('op.place')))
            ->where(
                $expr->eq('op.pid', $pid),
                $expr->eq('p.pid', $this->scope->catalogPid('place') ?: -1),
                $expr->eq('p.sys_language_uid', 0),
            );
        if ($placeUid > 0) {
            $links->andWhere($expr->eq('p.uid', $placeUid));
        }
        if ($district !== '') {
            $links->andWhere($expr->eq('p.district', ':relatedDistrict'));
            $query->setParameter('relatedDistrict', $district);
        }
        $condition = $query->expr()->in('r.uid', $links->getSQL());
        if ($district !== '' && $placeUid === 0) {
            $manual = $query->createNamedParameter($district);
            $condition = $query->expr()->or($condition, 'FIND_IN_SET(' . $manual . ', r.activity_districts) > 0');
        }
        $query->andWhere($condition);
    }

    private function visibleLocation(QueryBuilder $query, string $alias = 'p'): string|\Stringable
    {
        $expr = $query->expr();
        return $expr->or(
            $expr->eq($alias . '.address_visibility', $query->createNamedParameter('public')),
            $expr->and(
                $expr->eq($alias . '.address_visibility', $query->createNamedParameter('approximate')),
                $expr->neq($alias . '.geo_precision', $query->createNamedParameter('exact')),
            ),
        );
    }

    private function categoryJoin(QueryBuilder $query, string $alias, string $table, string $field, int $uid): void
    {
        $expr = $query->expr();
        $query->leftJoin('r', 'sys_category_record_mm', $alias, (string)$expr->and(
            $expr->eq($alias . '.uid_foreign', $query->quoteIdentifier('r.uid')),
            $expr->eq($alias . '.uid_local', $query->createNamedParameter($uid, Connection::PARAM_INT)),
            $expr->eq($alias . '.tablenames', $query->createNamedParameter($table)),
            $expr->eq($alias . '.fieldname', $query->createNamedParameter($field)),
        ));
    }

    private function builder(string $table): QueryBuilder
    {
        $query = $this->pool->getQueryBuilderForTable($table);
        $query->setRestrictions(new FrontendRestrictionContainer());
        return $query;
    }

    private function repository(string $kind): CatalogRepository
    {
        return match ($kind) {
            'event' => $this->events,
            'organization' => $this->organizations,
            'place' => $this->places,
        };
    }
}
