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
use TYPO3\CMS\Core\DataHandling\SlugHelper;
use TYPO3\CMS\Core\Html\DefaultSanitizerBuilder;
use TYPO3\CMS\Core\SysLog\Action\Database as DatabaseAction;
use TYPO3\CMS\Core\SysLog\Error as LogError;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class CatalogGuard
{
    private const CHILDREN = [
        CatalogTca::EVENT_OCCURRENCE => [CatalogTca::EVENT, 'event', 'occurrences'],
        CatalogTca::ORGANIZATION_PLACE => [CatalogTca::ORGANIZATION, 'organization', 'organization_places'],
        CatalogTca::ORGANIZATION_SOCIAL_LINK => [CatalogTca::ORGANIZATION, 'organization', 'social_links'],
        CatalogTca::PLACE_SOCIAL_LINK => [CatalogTca::PLACE, 'place', 'social_links'],
    ];

    private const TABLES = [CatalogTca::EVENT, CatalogTca::EVENT_OCCURRENCE, CatalogTca::PLACE, CatalogTca::ORGANIZATION, CatalogTca::ORGANIZATION_PLACE, CatalogTca::ORGANIZATION_SOCIAL_LINK, CatalogTca::PLACE_SOCIAL_LINK];

    private const ORGANIZATION_LOCK = 'rbc.polskiberlin.organization_place';
    private const EVENT_LOCK = 'rbc.polskiberlin.event_schedule';

    /** @var \WeakMap<DataHandler, list<string>> */
    private \WeakMap $locks;
    private \WeakMap $submissionDrafts;

    public function markSubmissionDraft(DataHandler $handler): void
    {
        $this->submissionDrafts[$handler] = true;
    }

    public function __construct(
        private readonly ConnectionPool $pool,
        private readonly PortalScope $scope,
        private readonly TaxonomyDictionary $dictionary,
        private readonly CatalogValidation $validation,
        private readonly EventValidation $eventValidation,
    ) {
        $this->locks = new \WeakMap();
        $this->submissionDrafts = new \WeakMap();
    }

    public function processDatamap_beforeStart(DataHandler $handler): void
    {
        if (array_intersect(array_keys($handler->datamap), self::TABLES) === []) {
            return;
        }
        try {
            if ($handler->BE_USER->workspace !== 0) {
                throw new \DomainException('Rekordy katalogu edytuj w przestrzeni roboczej Live.');
            }
            // Zablokuj równoległe zapisy powiązań do chwili zapisania i uporządkowania dzieci IRRE.
            if (isset($handler->datamap[CatalogTca::ORGANIZATION_PLACE])) {
                $this->lockRelations($handler, self::ORGANIZATION_LOCK);
            }

            if (isset($handler->datamap[CatalogTca::EVENT]) || isset($handler->datamap[CatalogTca::EVENT_OCCURRENCE])) {
                $this->lockRelations($handler, self::EVENT_LOCK);
            }
            $parents = [];
            foreach ([CatalogTca::PLACE, CatalogTca::ORGANIZATION, CatalogTca::EVENT] as $table) {
                foreach ($handler->datamap[$table] ?? [] as $uid => $submitted) {
                    $parents[$table][$uid] = $this->checkParent($handler, $table, $uid, $submitted);
                }
            }
            foreach (self::CHILDREN as $table => [$parentTable, $ownerField, $inlineField]) {
                $childChanges = $this->checkChildren($handler, $table, $parentTable, $ownerField, $inlineField, $parents[$parentTable] ?? []);
                if ($table === CatalogTca::EVENT_OCCURRENCE) {
                    $this->checkEvents($handler, $parents[$parentTable] ?? [], $childChanges);
                }
            }
        } catch (\DomainException $error) {
            $this->releaseRelations($handler);
            $this->reject($handler, $error);
        }
    }

    public function processDatamap_afterAllOperations(DataHandler $handler): void
    {
        $this->releaseRelations($handler);
    }

    public function processCmdmap_beforeStart(DataHandler $handler): void
    {
        try {
            if (isset($handler->cmdmap[CatalogTca::EVENT_OCCURRENCE]) || isset($handler->cmdmap[CatalogTca::EVENT])) {
                $this->lockRelations($handler, self::EVENT_LOCK);
            }
            foreach (self::TABLES as $table) {
                foreach ($handler->cmdmap[$table] ?? [] as $uid => $commands) {
                    $existing = $this->record($table, (int)$uid, true);
                    $storage = $this->storage($table);
                    if (!$existing || $storage <= 0 || (int)$existing['pid'] !== $storage || $handler->BE_USER->workspace !== 0) {
                        throw new \DomainException('Operacja wykracza poza magazyny katalogu polski.berlin.');
                    }
                    foreach ($commands as $command => $target) {
                        if ($table === CatalogTca::EVENT_OCCURRENCE && $command === 'undelete') {
                            throw new \DomainException('Przywróć termin w ramach przywracania jego wydarzenia lub dodaj termin ponownie.');
                        }
                        if (in_array($command, ['delete', 'undelete'], true)) {
                            continue;
                        }
                        if ($table !== CatalogTca::EVENT && !isset(self::CHILDREN[$table]) && in_array($command, ['localize', 'copyToLanguage'], true)) {
                            continue;
                        }
                        if (($command === 'move' || ($command === 'copy' && !isset(self::CHILDREN[$table])))
                            && $this->resolvePid($table, is_array($target) ? ($target['target'] ?? 0) : $target) === $storage) {
                            continue;
                        }
                        throw new \DomainException('Ta operacja na rekordzie katalogu nie jest dostępna. Edytuj rekord w jego magazynie.');
                    }
                }
            }
            $this->checkOccurrenceDeletes($handler);
        } catch (\DomainException $error) {
            $this->releaseRelations($handler);
            $this->reject($handler, $error);
        }
    }

    public function processCmdmap(string $command, string $table, int $id, mixed $target, bool &$processed, DataHandler $handler): void
    {
        if ($processed || $command !== 'copy' || !in_array($table, self::TABLES, true) || isset(self::CHILDREN[$table])) {
            return;
        }
        $processed = true;
        $record = $this->record($table, $id);
        $pid = $this->storage($table);
        $destination = $this->resolvePid($table, is_array($target) ? ($target['target'] ?? 0) : $target);
        $user = $handler->BE_USER;
        if (!$record || $pid <= 0 || $destination !== $pid || (int)$record['pid'] !== $pid
            || !$user->checkRecordEditAccess($table, $record)->isAllowed || !$user->isInWebMount($pid)) {
            $handler->log($table, $id, DatabaseAction::INSERT, null, LogError::USER_ERROR,
                'Rekord katalogowy możesz skopiować wyłącznie w jego magazynie.');
            return;
        }
        $db = $this->pool->getConnectionForTable($table);
        $db->beginTransaction();
        try {
            [$parentId, $map] = $this->copyMap($db, $table, $record, $pid);
            // Wewnętrzny zapis przeprowadza tę samą walidację, którą stosuje formularz redakcyjny.
            $copy = GeneralUtility::makeInstance(DataHandler::class);
            $copy->start($map, [], $user);
            $copy->process_datamap();
            if ($copy->errorLog || empty($copy->substNEWwithIDs[$parentId])) {
                throw new \DomainException('Nie udało się utworzyć szkicu kopii rekordu. Sprawdź uprawnienia, relacje oraz formularz źródłowy.');
            }
            $db->commit();
            $handler->copyMappingArray[$table][$id] = (int)$copy->substNEWwithIDs[$parentId];
        } catch (\Throwable $error) {
            $db->rollBack();
            if (!$error instanceof \DomainException) {
                throw $error;
            }
            $handler->log($table, $id, DatabaseAction::INSERT, null, LogError::USER_ERROR, $error->getMessage());
        }
    }

    private function copyMap(\TYPO3\CMS\Core\Database\Connection $db, string $table, array $row, int $pid): array
    {
        $id = (int)$row['uid'];
        $parentId = \TYPO3\CMS\Core\Utility\StringUtility::getUniqueId('NEW');
        $columns = $GLOBALS['TCA'][$table]['columns'];
        $parent = array_intersect_key($row, $columns);
        unset($parent['l10n_parent'], $parent['l10n_source'], $parent['last_verified_at']);
        $label = $GLOBALS['TCA'][$table]['ctrl']['label'];
        $parent[$label] = mb_substr($row[$label], 0, 192) . ' (kopia)';
        $parent = array_replace($parent, ['pid' => $pid, 'hidden' => 1, 'slug' => '', 'starttime' => 0, 'endtime' => 0]);
        $map = [];
        foreach ($columns as $field => $column) {
            $config = $column['config'];
            if ($config['type'] === 'category' && $config['relationship'] === 'manyToMany') {
                $parent[$field] = implode(',', $this->storedCategories($table, $id, $field, $row, false));
            }
        }
        if ($table === CatalogTca::EVENT) {
            $parent['organizers'] = implode(',', $db->select(['uid_foreign'], CatalogTca::EVENT_ORGANIZERS,
                ['uid_local' => $id], orderBy: ['sorting' => 'ASC'])->fetchFirstColumn());
        }
        foreach (self::CHILDREN as $childTable => [$ownerTable, $ownerField, $inlineField]) {
            if ($ownerTable !== $table) {
                continue;
            }
            $childRecords = $db->createQueryBuilder();
            $children = $childRecords->select('*')->from($childTable)
                ->where($childRecords->expr()->eq('pid', $pid), $childRecords->expr()->eq($ownerField, $id))
                ->orderBy('sorting')->addOrderBy('uid')->executeQuery()->fetchAllAssociative();
            foreach ($children as $child) {
                $childId = \TYPO3\CMS\Core\Utility\StringUtility::getUniqueId('NEW');
                $map[$childTable][$childId] = array_intersect_key($child, $GLOBALS['TCA'][$childTable]['columns']);
                $map[$childTable][$childId]['pid'] = $pid;
                unset($map[$childTable][$childId][$ownerField]);
            }
            $parent[$inlineField] = implode(',', array_keys($map[$childTable] ?? []));
        }
        foreach (['main_image', 'gallery'] as $imageField) {
            $references = $db->select(['uid_local', 'title', 'description', 'alternative', 'crop', 'link'], 'sys_file_reference',
                ['pid' => $pid, 'uid_foreign' => $id, 'tablenames' => $table, 'fieldname' => $imageField, 'deleted' => 0],
                orderBy: ['sorting_foreign' => 'ASC'])->fetchAllAssociative();
            $ids = [];
            foreach ($references as $reference) {
                $refId = \TYPO3\CMS\Core\Utility\StringUtility::getUniqueId('NEW');
                $ids[] = $refId;
                $map['sys_file_reference'][$refId] = $reference + [
                    'pid' => $pid, 'uid_foreign' => $parentId, 'tablenames' => $table, 'fieldname' => $imageField,
                ];
            }
            $parent[$imageField] = implode(',', $ids);
        }
        return [$parentId, [$table => [$parentId => $parent]] + $map];
    }

    public function processCmdmap_afterFinish(DataHandler $handler): void
    {
        $this->releaseRelations($handler);
    }

    private function checkParent(DataHandler $handler, string $table, int|string $uid, array $fields): array
    {
        $current = $this->record($table, (int)$uid);
        $storage = $this->checkStorage($table, $uid, $current, $fields);
        foreach (['last_verified_at', 'starttime', 'endtime'] as $field) {
            $fields = BerlinDatetimeFields::normalize($fields, $current, $field);
        }
        $fields['origin_kind'] = $current['origin_kind'] ?? (isset($this->submissionDrafts[$handler]) ? 'frontend' : 'backend');
        $fields['hidden'] = (int)($fields['hidden'] ?? $current['hidden'] ?? 1) === 0 ? 0 : 1;
        if ($table === CatalogTca::EVENT) {
            $fields = $this->eventValidation->normalizeEvent($fields, $current);
        }
        foreach (['name', 'title', 'summary', 'public_email', 'public_phone', 'website_url', 'unlisted_organizer_name'] as $field) {
            if (isset($fields[$field])) {
                $fields[$field] = trim((string)$fields[$field]);
            }
        }
        foreach (['description', 'program_note'] as $field) {
            if (isset($fields[$field])) {
                $fields[$field] = GeneralUtility::makeInstance(DefaultSanitizerBuilder::class)
                    ->build()->sanitize((string)$fields[$field]);
            }
        }
        if ($table === CatalogTca::PLACE) {
            foreach (['latitude', 'longitude'] as $field) {
                if (array_key_exists($field, $fields)) {
                    $value = trim((string)$fields[$field]);
                    $fields[$field] = $value === '' ? null : $value;
                }
            }
        }
        if ($table === CatalogTca::ORGANIZATION && isset($fields['activity_districts'])) {
            $fields['activity_districts'] = implode(',', CatalogValidation::list($fields['activity_districts']));
        }

        $record = array_replace($current, $fields);
        if ($record['hidden'] === 1 && array_diff_key($fields, ['hidden' => 1, 'origin_kind' => 1]) === []) {
            $handler->datamap[$table][$uid] = $fields;
            return $record;
        }
        if ($table === CatalogTca::EVENT) {
            $this->eventValidation->checkEvent($record);
            $this->checkEventReferences($handler, $uid, $fields, $record);
        } else {
            $this->validation->checkParent($table, $record, $current);
        }
        $this->checkCategories($table, $uid, $fields, $current, $record['hidden'] === 0);

        // Użyj tego samego generatora co DataHandler; zapis ustala unikalność w witrynie.
        if ($record['hidden'] === 0 || array_key_exists('slug', $fields)) {
            $slug = trim((string)($record['slug'] ?? ''));
            $helper = GeneralUtility::makeInstance(SlugHelper::class, $table, 'slug', $GLOBALS['TCA'][$table]['columns']['slug']['config'], 0);
            $slug = $slug === '' ? $helper->generate($record, $storage) : $helper->sanitize($slug);
            if (mb_strlen($slug) > 240 || ($record['hidden'] === 0 && trim($slug, '/') === '')) {
                throw new \DomainException('Podaj prawidłowy identyfikator adresu URL (maksymalnie 240 znaków).');
            }
            $fields['slug'] = $slug;
        }
        $handler->datamap[$table][$uid] = $fields;

        return $record;
    }

    private function checkCategories(string $table, int|string $uid, array $fields, array $current, bool $published): void
    {
        $kind = match ($table) {
            CatalogTca::EVENT => 'event',
            CatalogTca::PLACE => 'place',
            default => 'organization',
        };
        $primaryField = $kind === 'event' ? 'event_type' : 'primary_' . $kind . '_type';
        $additionalField = 'additional_' . $kind . '_types';
        $branches = [$primaryField => [$kind . '_types', 1]];
        if ($kind !== 'event') {
            $branches[$additionalField] = [$kind . '_types', 3];
        }
        $branches += ['topic_categories' => ['topics', $kind === 'event' ? 5 : 10], 'audience_categories' => ['audiences', 15]];
        $codes = [];
        foreach ($branches as $field => [$branch, $limit]) {
            $ids = array_key_exists($field, $fields)
                ? CatalogValidation::list($fields[$field])
                : $this->storedCategories($table, (int)$uid, $field, $current, $field === $primaryField);
            $ids = array_map(static fn(string $id): int|string => self::reference($id, 'sys_category'), $ids);
            $ids = array_values(array_filter($ids, static fn(int|string $id): bool => $id !== 0));
            if (count($ids) > $limit || count(array_unique($ids)) !== count($ids)) {
                throw new \DomainException('Przekroczono limit kategorii lub wybrano tę samą kategorię kilkakrotnie.');
            }
            if ($published && in_array($field, [$primaryField, 'topic_categories'], true) && $ids === []) {
                throw new \DomainException('Przed publikacją wybierz typ główny i co najmniej jeden temat.');
            }
            $codes[$field] = [];
            foreach ($ids as $id) {
                $category = $this->record('sys_category', (int)$id);
                $key = (string)($category[PortalScope::CATEGORY_FIELD] ?? '');
                if (!$this->scope->containsPage((int)($category['pid'] ?? 0))
                    || (int)$category['pid'] !== $this->scope->taxonomyPid()
                    || (int)$category['hidden'] !== 0 || (int)$category['sys_language_uid'] !== 0
                    || !str_starts_with($key, $branch . '.') || !isset($this->dictionary->labels()[$key])
                ) {
                    throw new \DomainException('Wybierz kategorię z właściwej gałęzi taksonomii polski.berlin.');
                }
                $codes[$field][] = $key;
            }
        }
        if (array_intersect($codes[$primaryField], $codes[$additionalField] ?? [])) {
            throw new \DomainException('Typ główny i typy dodatkowe muszą się różnić.');
        }
        if (count($codes['audience_categories']) > 1 && in_array('audiences.wszyscy', $codes['audience_categories'], true)) {
            throw new \DomainException('Wybierz „Wszyscy” albo konkretne grupy odbiorców.');
        }
    }

    private function storedCategories(string $table, int $uid, string $field, array $record, bool $primary): array
    {
        if ($uid <= 0) {
            return [];
        }
        if ($primary) {
            return ((int)($record[$field] ?? 0) > 0) ? [(string)$record[$field]] : [];
        }

        return array_map('strval', $this->pool->getConnectionForTable('sys_category_record_mm')
            ->select(['uid_local'], 'sys_category_record_mm', [
                'uid_foreign' => $uid, 'tablenames' => $table, 'fieldname' => $field,
            ])->fetchFirstColumn());
    }

    private function checkChildren(
        DataHandler $handler,
        string $table,
        string $parentTable,
        string $ownerField,
        string $inlineField,
        array $parentRows,
    ): array {
        $listedOwners = [];
        foreach ($parentRows as $owner => $_) {
            foreach (CatalogValidation::list($handler->datamap[$parentTable][$owner][$inlineField] ?? '') as $value) {
                $id = self::reference($value, $table);
                if ($id === 0 || isset($listedOwners[$id])) {
                    throw new \DomainException('Każdy rekord podrzędny może wystąpić tylko raz.');
                }
                $listedOwners[$id] = $owner;
            }
        }

        $changed = [];
        foreach ($listedOwners + array_fill_keys(array_keys($handler->datamap[$table] ?? []), 0) as $uid => $listedOwner) {
            $current = $this->record($table, (int)$uid);
            $fields = $handler->datamap[$table][$uid] ?? null;
            if ($fields === null && !$current) {
                throw new \DomainException('Nie znaleziono powiązanego rekordu podrzędnego.');
            }
            $explicitOwner = self::reference($fields[$ownerField] ?? $current[$ownerField] ?? 0, $parentTable);
            $owner = $listedOwner ?: $explicitOwner;
            if (!$owner || ($explicitOwner && (string)$explicitOwner !== (string)$owner)
                || ($current && (int)$current[$ownerField] !== (int)$owner)
            ) {
                throw new \DomainException('Rekord podrzędny musi należeć do jednego wpisu katalogu.');
            }
            $parent = $parentRows[$owner] ?? $this->record($parentTable, (int)$owner);
            if (!$parent || $this->storage($parentTable) <= 0
                || (is_int($owner) && isset($parent['pid']) && (int)$parent['pid'] !== $this->storage($parentTable))
            ) {
                throw new \DomainException('Wskaż właściwy wpis w magazynie polski.berlin.');
            }
            if (!$handler->BE_USER->isAdmin() && ((int)$owner <= 0 ? !isset($parentRows[$owner])
                : !$handler->BE_USER->checkRecordEditAccess($parentTable, $parent)->isAllowed)) {
                throw new \DomainException('Brak uprawnień do edycji wpisu nadrzędnego.');
            }
            if ($fields === null) {
                $this->checkStorage($table, $uid, $current, []);
                continue;
            }
            $this->checkStorage($table, $uid, $current, $fields);
            if ($listedOwner) {
                // Powiązanie nowego potomka ustawi standardowy remap IRRE.
                if (is_int($owner) && $owner > 0) {
                    $fields[$ownerField] = $owner;
                } else {
                    unset($fields[$ownerField]);
                }
            } elseif (!$current) {
                throw new \DomainException('Dodaj nowy rekord podrzędny w formularzu wpisu nadrzędnego.');
            }

            if ($table === CatalogTca::EVENT_OCCURRENCE) {
                $this->checkOccurrenceEditAccess($handler, $current);
                $fields = $this->eventValidation->normalizeOccurrence($fields, $current);
                $row = array_replace($current, $fields);
                $this->eventValidation->checkOccurrence($row);
                $row['place_override'] = $this->checkCatalogReference($handler, $row['place_override'] ?? 0, CatalogTca::PLACE);
                $changed[$owner][$uid] = $row;
            } elseif ($table === CatalogTca::ORGANIZATION_PLACE) {
                $row = array_replace($current, $fields);
                $placeId = self::reference($row['place'] ?? 0, CatalogTca::PLACE);
                $place = $this->record(CatalogTca::PLACE, (int)$placeId);
                if (!$place || $this->storage(CatalogTca::PLACE) <= 0 || (int)$place['pid'] !== $this->storage(CatalogTca::PLACE)
                    || (!$handler->BE_USER->isAdmin() && !$handler->BE_USER->isInWebMount((int)$place['pid']))
                ) {
                    throw new \DomainException('Wybierz miejsce z magazynu polski.berlin, do którego masz dostęp.');
                }
                $row['place'] = $placeId;
                $row['relation_role'] ??= 'other';
                $this->validation->checkOption((string)$row['relation_role'], CatalogTca::LOCATION_ROLES, 'funkcja miejsca');
                $changed[$owner][$uid] = $row;
            } else {
                $this->validation->checkSocialLink(array_replace($current, $fields));
            }
            $handler->datamap[$table][$uid] = $fields;
        }

        if ($table === CatalogTca::ORGANIZATION_PLACE) {
            foreach ($changed as $owner => $rows) {
                $this->checkOrganizationPlaces((int)$owner, $rows);
            }
        }

        return $changed;
    }

    private function checkOccurrenceEditAccess(DataHandler $handler, array $current): void
    {
        if (!$handler->BE_USER->isAdmin() && (!$handler->BE_USER->check('tables_modify', CatalogTca::EVENT_OCCURRENCE)
            || ($current && !$handler->BE_USER->checkRecordEditAccess(CatalogTca::EVENT_OCCURRENCE, $current)->isAllowed))) {
            throw new \DomainException('Brak uprawnień do zapisu terminów wydarzenia.');
        }
    }

    private function checkEventReferences(DataHandler $handler, int|string $uid, array $fields, array $record): void
    {
        $this->checkCatalogReference($handler, $record['default_place'] ?? 0, CatalogTca::PLACE);
        $ids = array_key_exists('organizers', $fields) ? CatalogValidation::list($fields['organizers']) : [];
        if (!array_key_exists('organizers', $fields) && (int)$uid > 0) {
            $ids = $this->pool->getConnectionForTable(CatalogTca::EVENT_ORGANIZERS)
                ->select(['uid_foreign'], CatalogTca::EVENT_ORGANIZERS, ['uid_local' => (int)$uid])
                ->fetchFirstColumn();
        }
        $ids = array_values(array_filter(array_map(
            fn(mixed $id): int => $this->checkCatalogReference($handler, $id, CatalogTca::ORGANIZATION),
            $ids,
        )));
        if (count($ids) !== count(array_unique($ids))) {
            throw new \DomainException('Wybierz każdego organizatora tylko raz.');
        }
        if ((int)$record['hidden'] === 0 && $ids === [] && trim((string)($record['unlisted_organizer_name'] ?? '')) === '') {
            throw new \DomainException('Wybierz organizatora z katalogu albo wpisz jego nazwę.');
        }
    }

    private function checkCatalogReference(DataHandler $handler, mixed $value, string $table): int
    {
        $id = self::reference($value, $table);
        if ($id === 0) {
            return 0;
        }
        $row = is_int($id) ? $this->record($table, $id) : [];
        if (!$row || (int)$row['pid'] !== $this->storage($table)
            || (!$handler->BE_USER->isAdmin() && !$handler->BE_USER->isInWebMount((int)$row['pid']))) {
            throw new \DomainException('Wybierz miejsce lub organizatora z właściwego magazynu polski.berlin.');
        }
        return $id;
    }

    private function eventOccurrences(int $owner): array
    {
        if ($owner <= 0) {
            return [];
        }
        $table = CatalogTca::EVENT_OCCURRENCE;
        $connection = $this->pool->getConnectionForTable($table);
        $rows = $connection->fetchAllAssociative('SELECT * FROM ' . $connection->quoteIdentifier($table)
            . ' WHERE event = ? AND pid = ? AND deleted = 0', [$owner, $this->storage($table)]);
        return array_column($rows, null, 'uid');
    }

    private function checkEvents(DataHandler $handler, array $parents, array $changes): void
    {
        foreach ($parents + array_fill_keys(array_keys($changes), null) as $id => $event) {
            $previous = $this->record(CatalogTca::EVENT, (int)$id);
            $event ??= $previous;
            $stored = $this->eventOccurrences((int)$id);
            $occurrences = array_replace($stored, $changes[$id] ?? []);
            $oldStatus = $previous['cancellation_status'] ?? 'scheduled';
            $now = time();
            $mayKeepDetail = $previous && (int)$previous['hidden'] === 0 && trim((string)$previous['slug'], '/') !== ''
                && ($oldStatus === 'postponed'
                    || ((int)$previous['starttime'] <= $now && ((int)$previous['endtime'] === 0 || (int)$previous['endtime'] > $now)));
            $status = $event['cancellation_status'] ?? 'scheduled';

            // Przełożenie całego cyklu zachowuje stare daty, ale nie przywróci ich ze zmianą statusu rodzica.
            if ($status === 'postponed' && $oldStatus !== 'postponed') {
                foreach ($occurrences as $childId => $row) {
                    if (($row['occurrence_status'] ?? 'scheduled') === 'scheduled') {
                        if (!isset($stored[$childId])) {
                            throw new \DomainException('Nowy termin dodaj po ponownym ustawieniu statusu „Zaplanowane”.');
                        }
                        $this->checkOccurrenceEditAccess($handler, $stored[$childId]);
                        $handler->datamap[CatalogTca::EVENT_OCCURRENCE][$childId]['occurrence_status'] = 'postponed';
                        $occurrences[$childId]['occurrence_status'] = 'postponed';
                    }
                }
            }

            $active = array_filter($occurrences, self::scheduledOccurrence(...));
            if ($status === 'postponed' && $oldStatus === 'postponed' && $active) {
                // Nowa lub świadomie wznowiona data kończy oczekiwanie. Widoczność rodzica pozostaje decyzją redaktora.
                $event['cancellation_status'] = 'scheduled';
            }
            $isLastPostponed = $active === [] && $mayKeepDetail && $status === 'scheduled'
                && array_filter($stored, static fn(array $row): bool => self::scheduledOccurrence($row)
                    && ($occurrences[$row['uid']]['occurrence_status'] ?? '') === 'postponed');
            if ($isLastPostponed && (int)$event['hidden'] === 0) {
                $event['cancellation_status'] = 'postponed';
            }
            $this->eventValidation->checkSchedule($event, $occurrences, (bool)$mayKeepDetail);
            if (($event['cancellation_status'] ?? 'scheduled') !== $status) {
                if (!$handler->BE_USER->isAdmin() && (!$handler->BE_USER->check('tables_modify', CatalogTca::EVENT)
                    || !$handler->BE_USER->checkRecordEditAccess(CatalogTca::EVENT, $previous)->isAllowed)) {
                    throw new \DomainException('Wznowienie lub przełożenie całego wydarzenia wymaga uprawnień do jego edycji.');
                }
                $handler->datamap[CatalogTca::EVENT][$id]['cancellation_status'] = $event['cancellation_status'];
            }
        }
    }

    private function checkOccurrenceDeletes(DataHandler $handler): void
    {
        $deletes = [];
        foreach ($handler->cmdmap[CatalogTca::EVENT_OCCURRENCE] ?? [] as $uid => $commands) {
            if (!empty($commands['delete'])) {
                $occurrence = $this->record(CatalogTca::EVENT_OCCURRENCE, (int)$uid);
                $deletes[(int)$occurrence['event']][$uid] = true;
            }
        }
        foreach ($deletes as $eventId => $uids) {
            $event = $this->record(CatalogTca::EVENT, $eventId);
            if (!$event || !empty($handler->cmdmap[CatalogTca::EVENT][$eventId]['delete'])) {
                continue;
            }
            $remaining = array_diff_key($this->eventOccurrences($eventId), $uids);
            $this->eventValidation->checkSchedule($event, $remaining, $event['cancellation_status'] === 'postponed');
        }
    }

    private static function scheduledOccurrence(array $row): bool
    {
        return empty($row['hidden']) && ($row['occurrence_status'] ?? 'scheduled') === 'scheduled';
    }

    private function checkOrganizationPlaces(int $owner, array $changed): void
    {
        $table = CatalogTca::ORGANIZATION_PLACE;
        $stored = [];
        if ($owner > 0) {
            foreach ($this->pool->getConnectionForTable($table)->select(['*'], $table, ['organization' => $owner])->fetchAllAssociative() as $row) {
                $stored[$row['uid']] = $row;
            }
        }
        $seen = [];
        $primaryCount = 0;
        foreach (array_replace($stored, $changed) as $row) {
            $key = $row['place'] . ':' . $row['relation_role'];
            if (isset($seen[$key])) {
                throw new \DomainException('Ta organizacja ma już powiązanie z tym miejscem w wybranej funkcji.');
            }
            $seen[$key] = true;
            if (!empty($row['is_primary']) && ++$primaryCount > 1) {
                throw new \DomainException('Organizacja może mieć tylko jedną główną publiczną lokalizację.');
            }
        }
    }

    private function checkStorage(string $table, int|string $uid, array $current, array $fields): int
    {
        $storage = $this->storage($table);
        $pid = array_key_exists('pid', $fields) ? $this->resolvePid($table, $fields['pid']) : (int)($current['pid'] ?? 0);
        if ($storage <= 0 || $pid !== $storage || ((int)$uid > 0 && (!$current || (int)$current['pid'] !== $storage))) {
            throw new \DomainException('Zapisz rekord we właściwym magazynie danych polski.berlin.');
        }

        return $storage;
    }

    private function storage(string $table): int
    {
        return $this->scope->catalogPid(match ($table) {
            CatalogTca::PLACE, CatalogTca::PLACE_SOCIAL_LINK => 'place',
            CatalogTca::EVENT, CatalogTca::EVENT_OCCURRENCE => 'event',
            default => 'organization',
        });
    }

    private function resolvePid(string $table, mixed $target): int
    {
        $target = (int)$target;
        return $target >= 0 ? $target : (int)($this->record($table, -$target)['pid'] ?? 0);
    }

    private function record(string $table, int $uid, bool $includeDeleted = false): array
    {
        if ($uid <= 0) {
            return [];
        }
        // Walidator potrzebuje także szkiców, rekordów zaplanowanych oraz danych do przywracania.
        $connection = $this->pool->getConnectionForTable($table);
        $row = $connection->fetchAssociative('SELECT * FROM ' . $connection->quoteIdentifier($table) . ' WHERE uid = ?', [$uid]);
        return $row && ($includeDeleted || empty($row['deleted'])) ? $row : [];
    }

    private static function reference(mixed $value, string $table): int|string
    {
        $value = (string)$value;
        if (str_starts_with($value, $table . '_')) {
            $value = substr($value, strlen($table) + 1);
        }
        if (ctype_digit($value) || $value === '') {
            return (int)$value;
        }
        if (preg_match('/^NEW[a-zA-Z0-9]+$/D', $value)) {
            return $value;
        }
        throw new \DomainException('Nieprawidłowe powiązanie z rekordem TYPO3.');
    }

    private function reject(DataHandler $handler, \DomainException $error): void
    {
        $handler->log(CatalogTca::ORGANIZATION, 0, DatabaseAction::UPDATE, null, LogError::USER_ERROR, $error->getMessage());
        $handler->datamap = [];
        $handler->cmdmap = [];
    }

    private function lockRelations(DataHandler $handler, string $name): void
    {
        $table = $name === self::EVENT_LOCK ? CatalogTca::EVENT : CatalogTca::ORGANIZATION_PLACE;
        $connection = $this->pool->getConnectionForTable($table);
        if ((int)$connection->fetchOne('SELECT GET_LOCK(?, 5)', [$name]) !== 1) {
            throw new \DomainException('Trwa równoległy zapis powiązanych rekordów. Spróbuj ponownie.');
        }
        $this->locks[$handler] = [...($this->locks[$handler] ?? []), $name];
    }

    private function releaseRelations(DataHandler $handler): void
    {
        foreach ($this->locks[$handler] ?? [] as $name) {
            $table = $name === self::EVENT_LOCK ? CatalogTca::EVENT : CatalogTca::ORGANIZATION_PLACE;
            $this->pool->getConnectionForTable($table)->fetchOne('SELECT RELEASE_LOCK(?)', [$name]);
        }
        unset($this->locks[$handler]);
    }
}
