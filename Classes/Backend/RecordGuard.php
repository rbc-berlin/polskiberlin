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

use Rbc\Polskiberlin\Search\EditorialSearchSource;
use Rbc\Polskiberlin\Search\PageDistrict;
use Rbc\Polskiberlin\Search\SearchTaxonomy;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;

final readonly class RecordGuard
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private PortalScope $scope,
        private TaxonomyDictionary $dictionary,
        private SearchTaxonomy $searchTaxonomy,
    ) {}

    public function processDatamap_beforeStart(DataHandler $handler): void
    {
        $liveAdmin = $handler->BE_USER->isAdmin() && $handler->BE_USER->workspace === 0;
        foreach ($handler->datamap['sys_category'] ?? [] as $uid => $fields) {
            $field = PortalScope::CATEGORY_FIELD;
            if (($fields[$field] ?? null) === '') {
                $fields[$field] = $handler->datamap['sys_category'][$uid][$field] = null;
            }
            $this->validateCategory($uid, $fields, $liveAdmin);
        }
        foreach ($handler->datamap['pages'] ?? [] as $uid => $fields) {
            $this->validatePageSearchFields($uid, $fields);
            $field = PortalScope::DISTRICT_FIELD;
            if (!array_key_exists($field, $fields)) {
                continue;
            }
            if ((int)$uid <= 0) {
                unset($handler->datamap['pages'][$uid][$field]);
                continue;
            }
            $page = $this->record('pages', (int)$uid);
            if ($fields[$field] === '' && ($page[$field] ?? '') === '') {
                continue;
            }
            if (!$page || $this->scope->districtOf($page) !== $fields[$field]) {
                throw new \RuntimeException('Nieprawidłowy kod albo strona dzielnicy polski.berlin.');
            }
        }
    }

    private function validatePageSearchFields(int|string $uid, array $fields): void
    {
        $topics = EditorialSearchSource::TOPIC_FIELD;
        if (!array_key_exists(PageDistrict::FIELD, $fields) && !array_key_exists($topics, $fields)) {
            return;
        }
        $current = $this->record('pages', (int)$uid);
        $page = array_replace($current, $fields, ['uid' => (int)$uid]);
        if (!$this->scope->showPageSearchFields(['record' => $page])) {
            throw new \DomainException('Ustawienia wyszukiwania dotyczą standardowych stron polski.berlin.');
        }

        if (array_key_exists(PageDistrict::FIELD, $fields)) {
            $district = $fields[PageDistrict::FIELD];
            if (!is_string($district) || ($district !== '' && (!$this->scope->showPageDistrictAssignment(['record' => $page])
                || ($district !== PageDistrict::NONE && !isset(PortalScope::DISTRICTS[$district]))))
            ) {
                throw new \DomainException('Nieprawidłowe przypisanie dzielnicy strony.');
            }
        }

        if (!empty($fields[$topics])) {
            $submitted = is_array($fields[$topics]) ? $fields[$topics] : explode(',', (string)$fields[$topics]);
            $labels = $this->searchTaxonomy->labels('topics');
            foreach ($submitted as $value) {
                $category = preg_replace('/^sys_category_/', '', (string)$value);
                if (!ctype_digit((string)$category) || !isset($labels[(int)$category])) {
                    throw new \DomainException('Wybierz temat ze słownika polski.berlin.');
                }
            }
        }
    }

    public function processCmdmap_beforeStart(DataHandler $handler): void
    {
        foreach ($handler->cmdmap['sys_category'] ?? [] as $uid => $commands) {
            if (!empty($this->record('sys_category', (int)$uid)[PortalScope::CATEGORY_FIELD])) {
                throw new \RuntimeException('Węzły słownika polski.berlin obsługuj w module taksonomii.');
            }
            $storage = $this->scope->taxonomyPid();
            foreach (array_intersect_key($commands, ['move' => true, 'copy' => true]) as $target) {
                if ($storage > 0 && $this->targetPid('sys_category', $target) === $storage) {
                    throw new \RuntimeException('Folder taksonomii jest przeznaczony dla słownika polski.berlin.');
                }
            }
        }
        foreach ($handler->cmdmap['pages'] ?? [] as $uid => $commands) {
            $page = $this->record('pages', (int)$uid);
            if (!empty($page[PortalScope::DISTRICT_FIELD]) && isset($commands['move'])) {
                throw new \RuntimeException('Przeniesienie strony dzielnicy wymaga migracji konfiguracji portalu.');
            }
        }
    }

    private function validateCategory(int|string $uid, array $fields, bool $liveAdmin): void
    {
        $field = PortalScope::CATEGORY_FIELD;
        $record = $this->record('sys_category', (int)$uid);
        $key = $record[$field] ?? null;
        if ($key === null && ($fields[$field] ?? null) === null && !isset($fields['parent']) && !isset($fields['pid'])) {
            return;
        }
        $storage = $this->scope->taxonomyPid();
        $pid = isset($fields['pid'])
            ? $this->targetPid('sys_category', $fields['pid'])
            : (int)($record['pid'] ?? 0);
        $parent = (int)($fields['parent'] ?? $record['parent'] ?? 0);
        $parentRecord = $parent > 0 ? $this->record('sys_category', $parent) : [];
        if ($key === null && ($fields[$field] ?? null) === null && ($storage <= 0 || $pid !== $storage)
            && empty($parentRecord[$field])
        ) {
            return;
        }

        $submitted = array_key_exists($field, $fields) ? $fields[$field] : $key;
        if (!$liveAdmin || !is_string($submitted) || !isset($this->dictionary->labels()[$submitted])
            || ($record && $submitted !== $key)
            || $pid <= 0 || $pid !== $storage || !$this->scope->containsPage($storage)
            || (int)($fields['sys_language_uid'] ?? $record['sys_language_uid'] ?? 0) !== 0
        ) {
            throw new \RuntimeException('Nieprawidłowy lub zmieniony kod kategorii polski.berlin.');
        }
        $expectedParent = TaxonomyDictionary::parentOf($submitted);
        if ($expectedParent === null ? $parent !== 0 : (
            ($parentRecord[$field] ?? null) !== $expectedParent || (int)$parentRecord['pid'] !== $storage
        )) {
            throw new \RuntimeException('Nieprawidłowa gałąź kategorii polski.berlin.');
        }
    }

    private function targetPid(string $table, mixed $target): int
    {
        $target = (int)(is_array($target) ? ($target['target'] ?? 0) : $target);

        return $target >= 0 ? $target : (int)($this->record($table, -$target)['pid'] ?? 0);
    }

    private function record(string $table, int $uid): array
    {
        if ($uid <= 0) {
            return [];
        }

        return $this->connectionPool->getConnectionForTable($table)
            ->select(['*'], $table, ['uid' => $uid])->fetchAssociative() ?: [];
    }
}
