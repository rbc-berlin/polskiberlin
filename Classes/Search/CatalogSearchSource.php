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
use Rbc\Polskiberlin\Backend\CatalogTca;
use Rbc\Polskiberlin\Domain\Model\CatalogRecord;
use Rbc\Polskiberlin\Domain\Model\Event;
use Rbc\Polskiberlin\Domain\Model\Organization;
use Rbc\Polskiberlin\Domain\Model\Place;
use Rbc\Polskiberlin\Domain\Repository\CatalogSelection;
use Rbc\Polskiberlin\Frontend\PortalPages;

final readonly class CatalogSearchSource
{
    private const TYPE_BRANCHES = ['event' => 'event_types', 'organization' => 'organization_types', 'place' => 'place_types'];
    private const TABLES = ['event' => CatalogTca::EVENT, 'organization' => CatalogTca::ORGANIZATION, 'place' => CatalogTca::PLACE];

    public function __construct(
        private CatalogSelection $records,
        private SearchScope $scope,
        private PortalScope $portal,
        private PortalPages $pages,
        private SearchTaxonomy $taxonomy,
    ) {}

    /** @param list<int>|null $uids */
    public function documents(
        string $kind,
        ?array $uids = null,
        ?array $searchFilters = null,
        bool $withText = true,
        bool $withImages = true,
    ): iterable
    {
        if ($uids === []) {
            return;
        }
        $site = $this->scope->site();
        $target = $this->pages->id($site, PortalPages::SECTIONS[$kind]['detail']);
        $storage = $this->portal->catalogPid($kind);
        if ($storage <= 0) {
            throw new \RuntimeException('Brak magazynu polski.berlin dla ' . $kind . '.');
        }
        if ($target <= 0 || !$this->portal->containsPage($target)) {
            return;
        }

        $types = $this->taxonomy->labels(self::TYPE_BRANCHES[$kind]);
        $placePid = $this->portal->catalogPid('place');
        $organizationPid = $this->portal->catalogPid('organization');
        $visited = 0;
        $filters = $searchFilters ?? ['range' => 'all'];
        foreach ($this->records->searchBatches($kind, $uids, $filters) as $batch) {
            $visited += count($batch);
            if ($searchFilters !== null && $visited > SearchCandidates::LIMIT) {
                throw new SearchWorkLimit();
            }
            $table = self::TABLES[$kind];
            $topicRows = $this->taxonomy->related($table, 'topic_categories', $batch, 'topics');
            $audienceRows = $this->taxonomy->related($table, 'audience_categories', $batch, 'audiences');
            $otherTypes = $kind === 'event' ? [] : $this->taxonomy->related($table, 'additional_' . $kind . '_types', $batch, self::TYPE_BRANCHES[$kind]);
            foreach ($this->records->recordsByIds($kind, $batch) as $record) {
                $uid = $record->getUid();
                $url = $this->pages->detail($site, $kind, $uid);
                if ($record->getPid() === $storage && $record->getSlug() !== '' && $url !== '' && !str_contains($url, '?')) {
                    $document = $this->document($kind, $record, $target, $url, $topicRows[$uid] ?? [], $types,
                        $audienceRows[$uid] ?? [], $otherTypes[$uid] ?? [], $placePid, $organizationPid,
                        $withText, $withImages && $searchFilters === null);
                    if ($document !== null) {
                        yield $document;
                    }
                }
            }
        }
    }

    private function document(
        string $kind,
        CatalogRecord $record,
        int $target,
        string $url,
        array $topics,
        array $types,
        array $audiences,
        array $otherTypes,
        int $placePid,
        int $organizationPid,
        bool $withText,
        bool $withImage,
    ): ?SearchDocument {
        $body = $withText ? [$record->getSummary(), $record->getDescription()] : [];
        $districts = $occurrences = $locations = [];
        $topicIds = array_keys($topics);
        $audienceIds = array_keys($audiences);
        $attributes = ['audience' => $audienceIds, 'type' => [], 'locationIds' => [],
            'image' => $withImage ? $record->getMainImage() : null, 'featured' => $record->getIsFeatured()];
        if ($withText) {
            $body = [...$body, ...array_values($topics), ...array_values($audiences)];
        }
        if ($record instanceof Event) {
            if ($withText) {
                $body = [...$body, $record->getContributorsNote(), $record->getProgramNote(), $record->getUnlistedOrganizerName()];
            }
            $typeId = $record->getEventType()?->getUid();
            $attributes['type'] = isset($types[$typeId]) ? [$typeId] : [];
            $attributes['format'] = $record->getFormat();
            $attributes['price'] = $record->getPricePolicy();
            $body[] = $types[$typeId] ?? '';
            if ($withText) {
                foreach ($record->getPublicOrganizers() as $organizer) {
                    if ($organizer->getPid() === $organizationPid) {
                        $body[] = $organizer->getName();
                    }
                }
            }
            foreach ($record->getActiveOccurrences() as $occurrence) {
                if ($occurrence->getPid() !== $record->getPid()) {
                    continue;
                }
                $resolved = $occurrence->resolveLocation();
                $point = $resolved->location;
                $location = ['district' => null, 'coordinates' => null];
                if ($resolved->place === null || $resolved->place->getPid() === $placePid) {
                    $location = ['district' => $point->district, 'coordinates' => $point->coordinates];
                    if ($withText) {
                        $body[] = $resolved->name;
                        $body[] = $point->formattedAddress();
                    }
                }
                $occurrences[] = [
                    'uid' => $occurrence->getUid(),
                    'start' => $occurrence->getStartsAt()->getTimestamp(),
                    'end' => $occurrence->getEndsAt()?->getTimestamp(),
                    'allDay' => $occurrence->getIsAllDay(),
                    ...$location,
                ];
                if ($withText) {
                    $body[] = $occurrence->getStartsAt()->format('d.m.Y Y-m-d');
                }
                if ($location['district'] !== null) {
                    $districts[] = $location['district'];
                }
            }
            if ($occurrences === []) {
                return null;
            }
        } elseif ($record instanceof Organization) {
            $body = [...$body, $record->getOfficialName(), $record->getShortName(), $record->getMission(),
                $record->getServices(), $record->getPublicEmail(), $record->getPublicPhone()];
            $primary = $record->getPrimaryOrganizationType()?->getUid();
            $attributes['type'] = isset($types[$primary]) ? [$primary] : [];
            $body[] = $types[$primary] ?? '';
            foreach (array_keys($otherTypes) as $id) {
                $attributes['type'][] = $id;
                $body[] = $types[$id];
            }
            $relations = $record->getPublicOrganizationPlaces();
            $districts = $record->getPublicActivityDistricts($placePid, $relations);
            foreach ($relations as $relation) {
                if ($relation->getPid() === $record->getPid()) {
                    $attributes['locationIds'][] = $relation->getUid();
                    $locations[] = $this->relatedPlace($relation->getPublicPlace(), $body, $placePid, $withText);
                }
            }
        } elseif ($record instanceof Place) {
            $primary = $record->getPrimaryPlaceType()?->getUid();
            $attributes['type'] = isset($types[$primary]) ? [$primary] : [];
            $body[] = $types[$primary] ?? '';
            foreach (array_keys($otherTypes) as $id) {
                $attributes['type'][] = $id;
                $body[] = $types[$id];
            }
            $body[] = $record->getPublicEmail();
            $body[] = $record->getPublicPhone();
            $attributes['access'] = $record->getWheelchairAccess();
            $attributes['locationIds'][] = $record->getUid();
            $locations[] = $this->relatedPlace($record, $body, $placePid, $withText);
            $district = $record->getDistrictForActivity();
            $districts = $district === null ? [] : [$district];
        }

        $districts = array_values(array_unique($districts));
        sort($districts);
        foreach ($districts as $district) {
            $body[] = PortalScope::DISTRICTS[$district] ?? '';
        }

        return new SearchDocument(
            $kind, $record->getUid(), $record->getPid(), $target, $url,
            SearchText::plain($record->getName()), SearchText::plain($record->getSummary()),
            $withText ? SearchText::plain(implode(' ', $body)) : '', $withText ? SearchText::plain($record->getSearchAliases()) : '',
            $topicIds, $districts, $occurrences, $locations, $attributes,
        );
    }

    private function relatedPlace(?Place $place, array &$body, int $placePid, bool $withText): array
    {
        if ($place === null || $place->getPid() !== $placePid) {
            return ['district' => null, 'coordinates' => null];
        }
        $location = $place->getPublicLocation();
        if ($withText && ($place->allowsPublicAddress() || $location->address !== [] || $location->coordinates !== null)) {
            $body[] = $place->getName();
            $body[] = $location->formattedAddress();
        }

        return ['district' => $location->district, 'coordinates' => $location->coordinates];
    }

}

