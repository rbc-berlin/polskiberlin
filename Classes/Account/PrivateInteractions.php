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

use Rbc\Polskiberlin\Domain\Repository\CatalogSelection;

final readonly class PrivateInteractions
{
    public function __construct(private AccountScope $scope, private CatalogSelection $catalog) {}

    public function state(int $owner, string $kind, int $id): array
    {
        $row = $this->scope->db()->select(['*'], AccountScope::INTERACTIONS[$kind], [
            'fe_user' => $owner, 'pid' => $this->scope->pid('interactionsPid'), $kind => $id])->fetchAssociative();
        return ['like' => $kind === 'event' ? !empty($row['is_liked']) : (bool)$row, 'attend' => !empty($row['is_attending'])];
    }

    public function counts(string $kind, int $id): array
    {
        return InteractionCounts::forRecord($this->scope->db(), $this->scope->pid(), $this->scope->pid('interactionsPid'), $kind, $id, time());
    }

    public function save(int $owner, string $kind, int $id, string $flag, bool $on): array
    {
        $table = AccountScope::INTERACTIONS[$kind] ?? null;
        if (!$table || $id < 1 || !in_array($flag, $kind === 'event' ? ['like','attend'] : ['like'], true)) {
            throw new \DomainException('Nieprawidłowa interakcja.');
        }
        $db = $this->scope->db();
        return $db->transactional(function () use ($owner, $kind, $id, $flag, $on, $table, $db) {
            $this->scope->lock($owner);
            $public = $this->catalog->detail($kind, $id) !== null;
            if ($on && !$public) {
                throw new \DomainException('Ten wpis jest już niedostępny.');
            }
            $key = ['pid' => $this->scope->pid('interactionsPid'), 'fe_user' => $owner, $kind => $id];
            $state = $this->state($owner, $kind, $id);
            if ($state[$flag] !== $on) {
                $existing = $state['like'] || $state['attend'];
                $state[$flag] = $on;
                if (!$state['like'] && !$state['attend']) {
                    $db->delete($table, $key);
                } else {
                    $fields = ['tstamp' => time()];
                    if ($kind === 'event') {
                        $fields += ['is_liked' => (int)$state['like'], 'is_attending' => (int)$state['attend']];
                    }
                    if ($existing) {
                        $db->update($table, $fields, $key);
                    } else {
                        $db->insert($table, $key + $fields + ['crdate' => time()]);
                    }
                }
            }
            return ['state' => $state, 'counts' => $public ? $this->counts($kind, $id) : null];
        });
    }
}
