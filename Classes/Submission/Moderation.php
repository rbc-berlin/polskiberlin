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

namespace Rbc\Polskiberlin\Submission;

use Rbc\Polskiberlin\Backend\{CatalogGuard, CatalogTca, PortalScope};
use Rbc\Polskiberlin\Domain\Model\ContentSubmission as S;
use Rbc\Polskiberlin\Frontend\PublicPageCache;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final readonly class Moderation
{
    public function __construct(private SubmissionQueue $queue, private PortalScope $scope, private ApprovedPhotoPublication $publication,
        private SubmissionCatalog $catalog, private CatalogGuard $guard, private PublicPageCache $cache, private SiteFinder $sites) {}

    public const PERMISSION = 'polskiberlin:moderate';

    public function canModerate(): bool
    {
        $user = $GLOBALS['BE_USER'];
        return (int)$user->workspace === 0 && ($user->isAdmin() || (
            $user->check('modules', 'polskiberlin_submissions')
            && $user->check('custom_options', self::PERMISSION)
            && $this->folderAccess($this->queue->pid())
        ));
    }

    private function folderAccess(int $pid): bool
    {
        $page = $this->queue->db()->select(['*'], 'pages', ['uid' => $pid, 'deleted' => 0])->fetchAssociative();
        $user = $GLOBALS['BE_USER'];
        return $page && $user->isInWebMount($pid) && $user->doesUserHaveAccess($page, 16);
    }

    private function target(array $row): array
    {
        $table = CatalogTca::PREFIX . $row['submission_type'];
        $uid = (int)($row['action'] === 'correction' ? $row['target_uid'] : $row['draft_uid']);
        $record = $this->queue->db()->fetchAssociative('SELECT * FROM ' . $table . ' WHERE uid=? AND pid=? AND deleted=0 FOR UPDATE', [$uid, $this->scope->catalogPid($row['submission_type'])]);
        if (!$record || !$GLOBALS['BE_USER']->checkRecordEditAccess($table, $record)->isAllowed) {
            throw new \DomainException('Rekord niedostępny do edycji.');
        }
        return $record;
    }

    private function fingerprint(array $record): string
    {
        unset($record['tstamp'], $record['crdate'], $record['sorting']);
        ksort($record);
        return hash('sha256', serialize($record));
    }

    public function act(int $uid, string $op, string $note, bool $usePhoto): void
    {
        if (!$this->canModerate()) {
            throw new \DomainException('Brak uprawnień do kolejki.');
        }
        if ($op === 'publish-photo') {
            $this->publishPhoto($uid);
            return;
        }
        $publish = $this->queue->db()->transactional(function ($db) use ($uid, $op, $note, $usePhoto): bool {
            $row = $this->queue->get($uid, true);
            if (!in_array($row['status'], ['new', 'in_review'], true)) {
                throw new \DomainException('Zgłoszenie zostało już zamknięte.');
            }
            $kind = $row['submission_type'];
            $table = CatalogTca::PREFIX . $kind;
            $pid = $this->scope->catalogPid($kind);
            $user = $GLOBALS['BE_USER'];
            if (!$user->isAdmin() && (!$this->folderAccess($pid) || !$user->check('tables_modify', $table))) {
                throw new \DomainException('Brak uprawnień do magazynu wpisów.');
            }
            $data = json_decode($row['payload'], true, flags: JSON_THROW_ON_ERROR);
            $fields = ['review_note' => $note, 'tstamp' => time()];
            if ($op === 'review' && $row['status'] === 'new') {
                $fields['status'] = 'in_review';
                if ($row['action'] === 'correction') {
                    $data['_original'] = $this->fingerprint($this->target($row));
                    $fields['payload'] = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                }
            } elseif ($op === 'draft' && $row['status'] === 'in_review' && $row['action'] === 'create' && !(int)$row['draft_uid']) {
                $fields['draft_uid'] = $this->draft($kind, $pid, $data);
            } elseif ($op === 'accept' && $row['status'] === 'in_review') {
                $record = $this->target($row);
                $target = (int)$record['uid'];
                if ((int)$record['hidden'] || (int)($record['starttime'] ?? 0) > time()
                    || ((int)($record['endtime'] ?? 0) && (int)$record['endtime'] <= time())
                    || trim((string)($record['fe_group'] ?? ''), ',0 ') !== '') {
                    throw new \DomainException('Najpierw opublikuj rekord widoczny dla wszystkich.');
                }
                $this->catalog->title($kind, $target);
                $updates = [];
                if ($row['action'] === 'correction') {
                    $same = ($data['_original'] ?? '') === $this->fingerprint($record);
                    // Konflikt rozstrzyga redaktor w FormEngine, porównując aktualną treść z propozycją.
                    $label = $kind === 'event' ? 'title' : 'name';
                    if (!$same && (($data['proposed_name'] ?? '') !== '' && $data['proposed_name'] !== $record[$label]
                        || ($data['proposed_description'] ?? '') !== '' && trim(html_entity_decode(strip_tags($record['description']))) !== trim($data['proposed_description']))) {
                        throw new \DomainException('Wpis zmienił się podczas moderacji. Sprawdź i zastosuj proponowaną zmianę w edytorze TYPO3 przed akceptacją.');
                    }
                    if ($same && ($data['proposed_name'] ?? '') !== '') {
                        $updates[$kind === 'event' ? 'title' : 'name'] = $data['proposed_name'];
                    }
                    if ($same && ($data['proposed_description'] ?? '') !== '') {
                        $updates['description'] = self::paragraph($data['proposed_description']);
                    }
                    $updates = array_diff_assoc($updates, array_intersect_key($record, $updates));
                    if ($same && !$updates && !($usePhoto && $row['attachment_references'])) {
                        throw new \DomainException('Najpierw zastosuj korektę w formularzu TYPO3 lub zatwierdź proponowaną nową treść.');
                    }
                }
                if ($usePhoto && $row['attachment_references']) {
                    $data[ApprovedPhotoPublication::KEY] = $this->publication->plan($row, $record);
                    $fields['payload'] = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                }
                if ($updates) {
                    $this->save([$table => [$target => $updates]]);
                }
                $fields += ['status' => 'accepted', 'resolved_record_uid' => $target];
            } elseif ($op === 'reject') {
                if ($row['draft_uid'] && !(int)$this->target($row)['hidden']) {
                    throw new \DomainException('Szkic został opublikowany. Sprawdź rekord przed zamknięciem zgłoszenia.');
                }
                $fields['status'] = 'rejected';
            } elseif ($op !== 'note') {
                throw new \DomainException('Ta operacja nie jest dostępna dla aktualnego stanu zgłoszenia.');
            }
            if (in_array($fields['status'] ?? '', ['accepted', 'rejected'], true)) {
                $fields += ['reviewed_by_be_user' => (int)$user->user['uid'], 'reviewed_at' => time()];
            }
            $db->update(S::TABLE, $fields, ['pid' => $this->queue->pid(), 'uid' => $uid]);
            return $op === 'accept' && isset($data[ApprovedPhotoPublication::KEY]);
        });
        if ($publish) {
            $this->publishPhoto($uid);
        }
    }

    private function publishPhoto(int $uid): void
    {
        $this->publication->publish(
            $uid,
            function (array $row): array {
                $kind = $row['submission_type'];
                $table = CatalogTca::PREFIX . $kind;
                $user = $GLOBALS['BE_USER'];
                if (!$user->isAdmin() && (!$this->folderAccess($this->scope->catalogPid($kind)) || !$user->check('tables_modify', $table))) {
                    throw new \DomainException('Brak uprawnień do magazynu wpisów.');
                }
                $target = $this->target($row);
                if ((int)$target['uid'] !== (int)$row['resolved_record_uid']) {
                    throw new \DomainException('Powiązanie zgłoszenia z wpisem uległo zmianie.');
                }
                $this->catalog->title($kind, (int)$target['uid']);
                return $target;
            },
            function (array $row, array $target, int $file): void {
                $table = CatalogTca::PREFIX . $row['submission_type'];
                $this->save([
                    'sys_file_reference' => ['NEWpbphoto' => ['pid' => (int)$target['pid'], 'uid_local' => $file,
                        'uid_foreign' => (int)$target['uid'], 'tablenames' => $table, 'fieldname' => 'main_image']],
                    $table => [(int)$target['uid'] => ['main_image' => 'NEWpbphoto']],
                ]);
            },
        );
        $this->cache->invalidate($this->sites->getSiteByIdentifier(PortalScope::SITE));
    }

    private static function paragraph(string $text): string
    {
        return '<p>' . nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p>';
    }

    private static function draftLocation(array $venue): array
    {
        if (!$venue) {
            return [];
        }
        return ['location_mode' => 'custom', 'address_visibility' => 'hidden', 'geo_precision' => 'unknown']
            + array_intersect_key($venue, array_flip(['location_name', 'street', 'house_number', 'postal_code',
                'city', 'country_code', 'district', 'latitude', 'longitude', 'access_note']));
    }

    private function draft(string $kind, int $pid, array $data): int
    {
        $table = CatalogTca::PREFIX . $kind;
        $fields = ['pid' => $pid, 'hidden' => 1, $kind === 'event' ? 'title' : 'name' => $data['name'],
            'summary' => mb_substr($data['description'], 0, 250), 'description' => self::paragraph($data['description'])];
        $map = [];
        if ($kind === 'event') {
            $fields += ['external_url' => $data['website_url'], 'unlisted_organizer_name' => $data['organizer'],
                'format' => $data['format'], 'online_url' => $data['online_url'], 'price_note' => $data['price']];
            if (isset($data['venue'])) {
                $fields += self::draftLocation($data['venue']);
            } else {
                $fields['location_note'] = $data['location'];
            }
            $ids = [];
            foreach ($data['terms'] as $i => $term) {
                $id = 'NEWpbdate' . $i;
                $map[CatalogTca::EVENT_OCCURRENCE][$id] = [
                    'pid' => $pid, 'event' => 'NEWpbentry', 'occurrence_status' => 'scheduled', 'hidden' => 0,
                    'starts_at' => $term['starts_at'], 'ends_at' => $term['ends_at'] ?? null, 'is_all_day' => (int)$term['all_day'],
                ] + self::draftLocation($term['venue'] ?? []);
                $ids[] = $id;
            }
            $fields['occurrences'] = implode(',', $ids);
        } elseif ($kind === 'organization') {
            $fields += ['website_url' => $data['website_url'], 'public_email' => $data['public_email'], 'public_phone' => $data['public_phone'],
                'activity_districts' => implode(',', $data['activity_districts'])];
        } else {
            $fields += ['website_url' => $data['website_url'], 'street' => $data['street'], 'access_note' => $data['location'],
                'accessibility_note' => $data['accessibility_note'], 'address_visibility' => 'hidden'];
        }
        $handler = $this->save([$table => ['NEWpbentry' => $fields]] + $map, true);
        return (int)($handler->substNEWwithIDs['NEWpbentry'] ?? 0) ?: throw new \DomainException('Nie utworzono szkicu.');
    }

    private function save(array $map, bool $draft = false): DataHandler
    {
        $handler = GeneralUtility::makeInstance(DataHandler::class);
        if ($draft) {
            $this->guard->markSubmissionDraft($handler);
        }
        $handler->start($map, []);
        $handler->process_datamap();
        if ($handler->errorLog) {
            throw new \DomainException('TYPO3 odrzucił zapis. Sprawdź uprawnienia i walidację rekordu w formularzu redakcyjnym.');
        }
        return $handler;
    }
}
