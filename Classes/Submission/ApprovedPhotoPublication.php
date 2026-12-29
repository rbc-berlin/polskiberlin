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

use Rbc\Polskiberlin\Backend\CatalogTca;
use Rbc\Polskiberlin\Domain\Model\ContentSubmission as S;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\{File, Folder};

final readonly class ApprovedPhotoPublication
{
    public const KEY = '_approved_photo';
    private const NAME = '~^pb-approved-([1-9][0-9]*)-[a-f0-9]{32}\.(?:jpe?g|png|webp)$~D';

    public function __construct(private SubmissionQueue $queue, private SubmissionPhotos $photos, private ConnectionPool $pool) {}

    public function plan(array $row, array $target): array
    {
        $this->checkConnection(CatalogTca::PREFIX . $row['submission_type']);
        $folder = $this->photos->approvedFolder();
        $source = $this->photos->attachment($row) ?? throw new \DomainException('Brak zdjęcia do zatwierdzenia.');
        $bytes = $this->photos->attachmentContents($source);
        if ($bytes === '' || strlen($bytes) > 5242880) {
            throw new \DomainException('Prywatne zdjęcie jest niedostępne.');
        }
        return ['storage' => $folder->getStorage()->getUid(), 'folder' => $folder->getIdentifier(),
            'name' => 'pb-approved-' . (int)$row['uid'] . '-' . bin2hex(random_bytes(16)) . '.' . $source->getExtension(),
            'sha256' => hash('sha256', $bytes), 'before' => $this->referenceIds($row, $target), 'file' => 0];
    }

    /**
     * Zatwierdzona decyzja poprzedza rezerwację pustego pliku. Zawartość trafia do niego dopiero po trwałym zapisie referencji.
     * Wznowienie korzysta z tej samej nazwy i UID, a obie fazy blokują zgłoszenie i rekord katalogowy.
     */
    public function publish(int $uid, callable $lockTarget, callable $attach): void
    {
        $db = $this->queue->db();
        if ($db->isTransactionActive()) {
            throw new \LogicException('Zdjęcie można publikować wyłącznie po zatwierdzeniu decyzji redakcji.');
        }
        $db->transactional(function () use ($uid, $lockTarget, $attach): void {
            $row = $this->queue->get($uid, true);
            $data = $this->pendingData($row);
            if ($data === null || (int)$data[self::KEY]['file'] !== 0) {
                return;
            }
            $target = $lockTarget($row);
            $plan = $data[self::KEY];
            if ($this->referenceIds($row, $target) !== $plan['before']) {
                throw new \DomainException('Zdjęcie główne zmieniło się po zatwierdzeniu zgłoszenia.');
            }
            $this->checkConnection(CatalogTca::PREFIX . $row['submission_type']);
            $folder = $this->destination($uid, $plan);
            $storage = $folder->getStorage();
            $file = $folder->hasFile($plan['name']) ? $folder->getFile($plan['name']) : $storage->createFile($plan['name'], $folder);
            if (!$file instanceof File || !$file->getUid() || !$this->isLocalFile($file) || $file->getSize() !== 0 || $storage->getFileContents($file) !== ''
                || $this->hasReferences($file->getUid())) {
                throw new \DomainException('Nie można bezpiecznie zarezerwować pliku zdjęcia.');
            }
            $attach($row, $target, $file->getUid());
            if (!$this->hasMainReference($row, $target, $file->getUid())) {
                throw new \DomainException('TYPO3 nie zapisał referencji zdjęcia głównego.');
            }
            $data[self::KEY]['file'] = $file->getUid();
            $this->save($row, $data);
        });

        $db->transactional(function () use ($uid, $lockTarget): void {
            $row = $this->queue->get($uid, true);
            $data = $this->pendingData($row);
            if ($data === null) {
                return;
            }
            $target = $lockTarget($row);
            $plan = $data[self::KEY];
            $folder = $this->destination($uid, $plan);
            $storage = $folder->getStorage();
            $file = $folder->hasFile($plan['name']) ? $folder->getFile($plan['name']) : null;
            if (!$file instanceof File || !$this->isLocalFile($file) || $file->getUid() !== (int)$plan['file']
                || !$this->hasMainReference($row, $target, $file->getUid())) {
                throw new \DomainException('Zdjęcie główne zostało zmienione. Sprawdź wpis przed ponowieniem publikacji.');
            }
            $source = $this->photos->attachment($row) ?? throw new \DomainException('Brak prywatnego zdjęcia.');
            $bytes = $this->photos->attachmentContents($source);
            if ($bytes === '' || strlen($bytes) > 5242880 || !hash_equals($plan['sha256'], hash('sha256', $bytes))) {
                throw new \DomainException('Prywatne zdjęcie zmieniło się po zatwierdzeniu.');
            }
            // Wznowienie może nadpisać pustą rezerwację lub niedokończony zapis. Chroni zmianę wykonaną w Media.
            if (!in_array($file->getSha1(), [sha1(''), sha1($bytes)], true)) {
                throw new \DomainException('Zawartość zarezerwowanego pliku zmieniono poza kolejką.');
            }
            if ($storage->setFileContents($file, $bytes) !== strlen($bytes)
                || !hash_equals($plan['sha256'], hash('sha256', $storage->getFileContents($file)))) {
                throw new \RuntimeException('Nie zapisano całego zdjęcia. Można ponowić publikację.');
            }
            unset($data[self::KEY]);
            $this->save($row, $data);
        });
    }

    private function pendingData(array $row): ?array
    {
        if ($row['status'] !== 'accepted' || !(int)$row['resolved_record_uid'] || (int)$row['purged_at'] !== 0) {
            throw new \DomainException('Brak aktualnej decyzji redakcji dotyczącej publikacji zdjęcia.');
        }
        $data = json_decode($row['payload'] ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        return isset($data[self::KEY]) ? $data : null;
    }

    private function checkConnection(string $table): void
    {
        foreach ([$table, 'sys_file', 'sys_file_metadata', 'sys_file_reference'] as $name) {
            if ($this->pool->getConnectionForTable($name) !== $this->queue->db()) {
                throw new \DomainException('Publikacja zdjęcia wymaga wspólnego połączenia dla katalogu, kolejki i referencji FAL.');
            }
        }
    }

    private function destination(int $uid, array $plan): Folder
    {
        $folder = $this->photos->approvedFolder();
        if ($folder->getStorage()->getUid() !== $plan['storage'] || $folder->getIdentifier() !== $plan['folder']
            || !preg_match(self::NAME, $plan['name'], $parts) || (int)$parts[1] !== $uid) {
            throw new \DomainException('Magazyn publikacji zdjęcia zmienił się po zatwierdzeniu.');
        }
        return $folder;
    }

    private function isLocalFile(File $file): bool
    {
        $path = str_replace('/', DIRECTORY_SEPARATOR, $file->getForLocalProcessing(false));
        clearstatcache(true, $path);
        return is_file($path) && realpath($path) === $path;
    }

    private function referenceIds(array $row, array $target): array
    {
        return array_map('intval', $this->queue->db()->fetchFirstColumn(
            "SELECT uid FROM sys_file_reference WHERE pid=? AND uid_foreign=? AND tablenames=? AND fieldname='main_image' AND deleted=0 ORDER BY uid",
            [(int)$target['pid'], (int)$target['uid'], CatalogTca::PREFIX . $row['submission_type']],
        ));
    }

    private function hasMainReference(array $row, array $target, int $file): bool
    {
        return (bool)$this->queue->db()->fetchOne(
            "SELECT uid FROM sys_file_reference WHERE pid=? AND uid_foreign=? AND tablenames=? AND fieldname='main_image' AND deleted=0 AND hidden=0 AND uid_local=?",
            [(int)$target['pid'], (int)$target['uid'], CatalogTca::PREFIX . $row['submission_type'], $file],
        );
    }

    private function hasReferences(int $file): bool
    {
        $db = $this->queue->db();
        return (bool)$db->fetchOne('SELECT uid FROM sys_file_reference WHERE uid_local=? AND deleted=0 LIMIT 1', [$file])
            || (bool)$db->fetchOne("SELECT hash FROM sys_refindex WHERE ref_table='sys_file' AND ref_uid=? AND tablename <> 'sys_file_metadata' LIMIT 1", [$file]);
    }

    private function save(array $row, array $data): void
    {
        $this->queue->db()->update(S::TABLE, ['payload' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)],
            ['pid' => (int)$row['pid'], 'uid' => (int)$row['uid']]);
    }

    public function removeExpiredReservations(int $cutoff): int
    {
        $folder = $this->photos->approvedFolder();
        $removed = 0;
        foreach ($folder->getFiles() as $file) {
            if (!preg_match(self::NAME, $file->getName(), $parts) || $file->getModificationTime() > $cutoff || $file->getSize() !== 0) {
                continue;
            }
            $removed += (int)$this->queue->db()->transactional(function (Connection $db) use ($file, $folder, $parts): bool {
                $row = $db->fetchAssociative('SELECT uid,purged_at FROM ' . S::TABLE . ' WHERE pid=? AND uid=? FOR UPDATE',
                    [$this->queue->pid(), (int)$parts[1]]);
                $storage = $folder->getStorage();
                return $row && (int)$row['purged_at'] > 0 && $folder->hasFile($file->getName()) && !$this->hasReferences($file->getUid())
                    && $this->isLocalFile($file) && filesize($file->getForLocalProcessing(false)) === 0 && $storage->deleteFile($file);
            });
        }
        return $removed;
    }
}
