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

use Psr\Log\LoggerInterface;
use Rbc\Polskiberlin\Domain\Model\ContentSubmission as S;

final readonly class Retention
{
    public function __construct(private SubmissionQueue $queue, private SubmissionPhotos $photos,
        private ApprovedPhotoPublication $publication, private LoggerInterface $logger) {}

    public function run(): array
    {
        $db = $this->queue->db();
        $pid = $this->queue->pid();
        $cutoff = time() - 30 * 86400;
        $count = 0;
        $expiredFiles = [];
        do {
            $ids = $db->fetchFirstColumn("SELECT uid FROM " . S::TABLE . " WHERE pid=? AND purged_at=0 AND status IN ('accepted','rejected') AND reviewed_at BETWEEN 1 AND ? ORDER BY uid LIMIT 100", [$pid, $cutoff]);
            foreach ($ids as $uid) {
                $db->transactional(function () use ($db, $uid, $pid, $cutoff, &$count, &$expiredFiles) {
                    $row = $this->queue->get((int)$uid, true);
                    if ($row['purged_at'] || !in_array($row['status'], ['accepted', 'rejected'], true) || (int)$row['reviewed_at'] > $cutoff) {
                        return;
                    }
                    $references = ['pid' => $pid, 'uid_foreign' => $uid, 'tablenames' => S::TABLE, 'fieldname' => 'attachment_references'];
                    $files = $db->fetchAllKeyValue('SELECT uid,uid_local FROM sys_file_reference WHERE pid=? AND uid_foreign=? AND tablenames=? AND fieldname=?', array_values($references));
                    foreach ($files as $reference => $fileUid) {
                        $expiredFiles[(int)$fileUid] = true;
                        $db->delete('sys_refindex', ['tablename' => 'sys_file_reference', 'recuid' => (int)$reference]);
                    }
                    $db->delete('sys_file_reference', $references);
                    $db->delete('sys_refindex', ['tablename' => S::TABLE, 'recuid' => (int)$uid, 'field' => 'attachment_references']);
                    $db->update(S::TABLE, ['contact_email' => '', 'contact_name' => '', 'submitted_by_fe_user' => 0,
                        'payload' => null, 'review_note' => null, 'request_key' => null, 'attachment_references' => 0,
                        'purged_at' => time(), 'tstamp' => time()], ['pid' => $pid, 'uid' => $uid]);
                    ++$count;
                });
            }
        } while (count($ids) === 100);

        $storage = $this->photos->storage();
        $removed = 0;
        foreach ($storage->getFilesInFolder($storage->getFolder('/incoming/')) as $file) {
            if (!preg_match('/^pb-[0-9a-f]{32}\.(?:png|jpe?g|webp)$/D', $file->getName())
                || (!isset($expiredFiles[$file->getUid()]) && $file->getModificationTime() > $cutoff) || (int)$file->getStorage()->getUid() !== $storage->getUid()) {
                continue;
            }
            $inUse = $db->fetchOne('SELECT uid FROM sys_file_reference WHERE uid_local=? AND deleted=0 LIMIT 1', [$file->getUid()]);
            $otherRelation = $db->fetchOne("SELECT hash FROM sys_refindex WHERE ref_table='sys_file' AND ref_uid=? AND tablename <> 'sys_file_reference' AND tablename <> 'sys_file_metadata' LIMIT 1", [$file->getUid()]);
            if (!$inUse && !$otherRelation && $storage->deleteFile($file)) {
                ++$removed;
            }
        }
        try {
            $removed += $this->publication->removeExpiredReservations($cutoff);
        } catch (\Throwable $error) {
            $this->logger->warning('Nie ukończono sprzątania pustych rezerwacji zdjęć polski.berlin.', ['error' => $error::class, 'code' => $error->getCode()]);
        }
        return ['zgłoszenia' => $count, 'pliki' => $removed];
    }
}
