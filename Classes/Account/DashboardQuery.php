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

namespace Rbc\Polskiberlin\Account;

use Rbc\Polskiberlin\Backend\CatalogTca;
use Rbc\Polskiberlin\Backend\PortalScope;
use Rbc\Polskiberlin\Domain\Event\EventTime;
use Rbc\Polskiberlin\Domain\Model\Organization;
use Rbc\Polskiberlin\Domain\Repository\CatalogSelection;
use Rbc\Polskiberlin\Frontend\PortalPages;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Site\Entity\Site;

final readonly class DashboardQuery
{
    public const PAGE_SIZE = 12;
    public const TABS = ['przeglad', 'wydarzenia', 'organizacje', 'miejsca', 'ustawienia'];
    private const GROUPS = ['liked' => ['event', 'is_liked'], 'attending' => ['event', 'is_attending'],
        'organization' => ['organization', null], 'place' => ['place', null]];

    public function __construct(private AccountScope $scope, private PortalScope $portal,
        private CatalogSelection $catalog, private PortalPages $pages) {}

    public static function tab(mixed $value): string
    {
        return in_array($value, self::TABS, true) ? $value : 'przeglad';
    }

    public function view(Site $site, int $owner, string $tab, array $params): array
    {
        $url = $this->pages->url($site, '/konto');
        $tabs = [];
        foreach (array_combine(self::TABS, ['Przegląd', 'Wydarzenia', 'Organizacje', 'Miejsca', 'Ustawienia']) as $key => $label) {
            $tabs[] = ['id' => $key, 'label' => $label, 'url' => $url . '?tab=' . $key . '#' . $key, 'active' => $key === $tab];
        }
        $data = ['tab' => $tab, 'tabs' => $tabs, 'tabUrl' => $url . '?tab=' . $tab . '#' . $tab];
        if ($tab === 'ustawienia') {
            $data['profile'] = $this->scope->db()->select(['first_name', 'last_name', 'email'], 'fe_users',
                ['uid' => $owner, 'pid' => $this->scope->pid()])->fetchAssociative();
        } elseif ($tab === 'przeglad') {
            $data['counts'] = $this->counts($owner);
            $data['upcoming'] = $this->terms($site, $owner, time());
        } else {
            $groups = match ($tab) {
                'wydarzenia' => ['liked', 'attending'],
                'organizacje' => ['organization'],
                'miejsca' => ['place'],
            };
            $numbers = [];
            foreach ($groups as $group) {
                $value = $params[$group . 'Page'] ?? '';
                $numbers[$group] = is_string($value) && preg_match('/^[1-9][0-9]{0,5}$/D', $value) === 1 ? (int)$value : 1;
            }
            foreach ($groups as $group) {
                $data['groups'][$group] = $this->collection($site, $owner, $group, $numbers, $tab, $url);
            }
            $data['mapStyle'] = $site->getSettings()->get('polskiberlin.map.style');
        }
        return $data;
    }

    private function counts(int $owner): array
    {
        $pid = $this->scope->pid('interactionsPid');
        $db = $this->scope->db();
        $key = ['pid' => $pid, 'fe_user' => $owner];
        $event = AccountScope::INTERACTIONS['event'];
        $totals = $db->fetchAssociative(
            "SELECT SUM(CASE WHEN is_liked=1 THEN 1 ELSE 0 END) AS liked, SUM(CASE WHEN is_attending=1 THEN 1 ELSE 0 END) AS attending
             FROM $event WHERE pid=? AND fe_user=?", [$pid, $owner]);
        return ['liked' => (int)$totals['liked'], 'attending' => (int)$totals['attending'],
            'organization' => $db->count('*', AccountScope::INTERACTIONS['organization'], $key),
            'place' => $db->count('*', AccountScope::INTERACTIONS['place'], $key)];
    }

    private function collection(Site $site, int $owner, string $group, array $pages, string $tab, string $url): array
    {
        [$kind, $flagColumn] = self::GROUPS[$group];
        $table = AccountScope::INTERACTIONS[$kind];
        $page = $pages[$group];
        $keys = [$this->scope->pid('interactionsPid'), $owner];
        $query = $this->scope->db()->createQueryBuilder()
            ->select($kind)->from($table)->where('pid = ?', 'fe_user = ?')
            ->setParameters($keys)->orderBy('tstamp', 'DESC')->addOrderBy($kind, 'DESC')
            ->setFirstResult(($page - 1) * self::PAGE_SIZE)->setMaxResults(self::PAGE_SIZE + 1);
        if ($flagColumn !== null) {
            $query->andWhere($flagColumn . ' = 1');
        }
        $ids = array_map('intval', $query->executeQuery()->fetchFirstColumn());
        $more = count($ids) > self::PAGE_SIZE;
        $ids = array_slice($ids, 0, self::PAGE_SIZE);
        $cards = [];
        $section = PortalPages::SECTIONS[$kind];
        foreach ($this->catalog->recordsByIds($kind, $ids) as $record) {
            $id = $record->getUid();
            $target = $this->pages->detail($site, $kind, $id);
            if ($record->getSlug() !== '' && $target !== '' && !str_contains($target, '?')) {
                $cards[$id] = ['record' => $record, 'url' => $target, 'action' => $section['action'], 'icon' => $section['icon']];
            }
        }
        $items = array_map(static fn(int $id): array => ['id' => $id, 'kind' => $kind, 'card' => $cards[$id] ?? null,
            'flag' => $group === 'attending' ? 'attend' : 'like'], $ids);
        $link = static function (int $number) use ($pages, $tab, $group, $url): string {
            $arguments = ['tab' => $tab];
            foreach (array_replace($pages, [$group => $number]) as $key => $value) {
                if ($value > 1) {
                    $arguments[$key . 'Page'] = $value;
                }
            }
            return $url . '?' . http_build_query($arguments) . '#lista-' . $group;
        };
        return ['items' => $items, 'page' => $page, 'id' => 'lista-' . $group, 'previous' => $page > 1 ? $link($page - 1) : '',
            'next' => $more ? $link($page + 1) : '', 'action' => $link($page)];
    }

    public static function dateRange(mixed $from, mixed $to): array
    {
        $zone = new \DateTimeZone(EventTime::ZONE);
        $days = [];
        foreach ([$from, $to] as $input) {
            $date = is_string($input) && strlen($input) === 10 ? \DateTimeImmutable::createFromFormat('!Y-m-d', $input, $zone) : false;
            if (!$date || $date->format('Y-m-d') !== $input || $input < '1900-01-01' || $input > '2199-12-31') {
                throw new \DomainException('Wybierz prawidłowy zakres kalendarza.');
            }
            $days[] = $date;
        }
        if ($days[0] >= $days[1] || $days[0]->diff($days[1])->days > 62) {
            throw new \DomainException('Wybierz zakres od 1 do 62 dni.');
        }
        return [$days[0]->getTimestamp(), $days[1]->getTimestamp()];
    }

    public function terms(Site $site, int $owner, int $from, ?int $to = null): array
    {
        $db = $this->scope->db();
        $pid = $this->portal->catalogPid('event') ?: -1;
        $query = $db->createQueryBuilder()->select('r.uid', 'r.title', 'o.starts_at', 'o.ends_at', 'o.is_all_day')
            ->from(AccountScope::INTERACTIONS['event'], 'i')
            ->join('i', CatalogTca::EVENT, 'r', 'r.uid = i.event')
            ->join('r', CatalogTca::EVENT_OCCURRENCE, 'o', 'o.event = r.uid')
            ->where('i.pid = :interactionsPid', 'i.fe_user = :owner', 'i.is_attending = 1', 'r.pid = :eventsPid',
                'o.pid = :termsPid', 'r.sys_language_uid = 0', "r.cancellation_status = 'scheduled'", "o.occurrence_status = 'scheduled'",
                "r.slug <> ''", 'o.starts_at IS NOT NULL', '(o.ends_at IS NULL OR o.ends_at > o.starts_at)',
                '(o.ends_at > :start OR (o.ends_at IS NULL AND o.starts_at >= :dayStart))')
            ->setParameters(['interactionsPid' => $this->scope->pid('interactionsPid'), 'owner' => $owner,
                'eventsPid' => $pid, 'termsPid' => $pid, 'start' => $from, 'dayStart' => EventTime::midnight($from)])
            ->orderBy('o.starts_at')->addOrderBy('r.uid')->addOrderBy('o.uid');
        $query->setRestrictions(new FrontendRestrictionContainer());
        if ($to === null) {
            $query->setMaxResults(5);
        } else {
            $query->andWhere('o.starts_at < :end')->setParameter('end', $to);
        }
        $result = $urls = [];
        foreach ($query->executeQuery()->iterateAssociative() as $row) {
            $id = (int)$row['uid'];
            $url = $urls[$id] ??= $this->pages->detail($site, 'event', $id);
            if ($url === '' || str_contains($url, '?')) {
                continue;
            }
            $allDay = (bool)$row['is_all_day'];
            $format = $allDay ? 'Y-m-d' : DATE_ATOM;
            $start = EventTime::berlin(new \DateTimeImmutable('@' . $row['starts_at']));
            $end = $row['ends_at'] === null ? null : EventTime::berlin(new \DateTimeImmutable('@' . $row['ends_at']));
            $result[] = ['title' => $row['title'], 'url' => $url, 'start' => $start->format($format),
                'end' => $end?->format($format), 'allDay' => $allDay,
                'label' => $start->format($allDay ? 'd.m.Y' : 'd.m.Y, H:i')];
        }
        return $result;
    }

    public function map(Site $site, int $owner, string $kind): array
    {
        $db = $this->scope->db();
        $table = AccountScope::INTERACTIONS[$kind];
        $pid = $this->scope->pid('interactionsPid');
        $placePid = $this->portal->catalogPid('place');
        $organizationPid = $kind === 'organization' ? $this->portal->catalogPid($kind) : 0;
        $points = [];
        $after = 0;
        do {
            $ids = array_map('intval', $db->fetchFirstColumn(
                "SELECT $kind FROM $table WHERE pid=? AND fe_user=? AND $kind>? ORDER BY $kind LIMIT 200",
                [$pid, $owner, $after]));
            if ($ids === []) {
                break;
            }
            foreach ($this->catalog->recordsByIds($kind, $ids) as $record) {
                $id = $record->getUid();
                $url = $this->pages->detail($site, $kind, $id);
                if ($record->getSlug() === '' || $url === '' || str_contains($url, '?')) {
                    continue;
                }
                $places = [$record];
                if ($record instanceof Organization) {
                    $places = [];
                    foreach ($record->getPublicOrganizationPlaces() as $relation) {
                        if ($relation->getPid() === $organizationPid && ($place = $relation->getPublicPlace()) !== null) {
                            $places[] = $place;
                        }
                    }
                }
                foreach ($places as $place) {
                    if ($place->getPid() === $placePid && ($coordinates = $place->getPublicLocation()->coordinates) !== null) {
                        $points[] = $coordinates + ['title' => $record->getName(), 'type' => $kind, 'itemId' => $kind . ':' . $id, 'url' => $url];
                    }
                }
            }
            $after = end($ids);
        } while (count($ids) === 200);
        return $points;
    }
}
