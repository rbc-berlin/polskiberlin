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

use Psr\Http\Message\UploadedFileInterface;
use Rbc\Polskiberlin\Backend\PortalScope;
use Rbc\Polskiberlin\Domain\Model\ContentSubmission as S;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\Enum\DuplicationBehavior;
use TYPO3\CMS\Core\Resource\{File, Folder, ResourceStorage, StorageRepository};
use TYPO3\CMS\Core\Site\SiteFinder;

final readonly class SubmissionPhotos
{
    public function __construct(private StorageRepository $storages, private SiteFinder $sites, private ConnectionPool $pool) {}

    public function storage(): ResourceStorage
    {
        $uid = (int)$this->sites->getSiteByIdentifier(PortalScope::SITE)->getSettings()->get('polskiberlin.submissions.storage', 0);
        $storage = $uid ? $this->storages->findByUid($uid) : null;
        if (!$storage || $storage->isPublic() || $storage->getDriverType() !== 'Local' || !$storage->isOnline()) {
            throw new \RuntimeException('Sprawdź prywatny magazyn zdjęć.');
        }
        $cfg = $storage->getConfiguration();
        $root = realpath(Environment::getPublicPath());
        $base = realpath(($cfg['pathType'] === 'relative' ? $root . '/' : '') . $cfg['basePath']);
        $classic = realpath($root . '/typo3conf/polskiberlin-private');
        if (!$root || !$base || (str_starts_with(strtolower($base . DIRECTORY_SEPARATOR), strtolower($root . DIRECTORY_SEPARATOR))
            && ($base !== $classic || trim((string)@file_get_contents($base . '/.htaccess')) !== 'Require all denied'))) {
            throw new \RuntimeException('Niedozwolona lokalizacja prywatnego magazynu.');
        }
        return $storage;
    }

    public function receive(array $uploads, bool $rights): ?File
    {
        if ($uploads === []) {
            return null;
        }
        $photo = $uploads['photo'] ?? null;
        if (count($uploads) !== 1 || !$photo instanceof UploadedFileInterface) {
            throw new \DomainException('Można przesłać tylko jedno zdjęcie.');
        }
        if ($photo->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (!$rights || $photo->getError() !== UPLOAD_ERR_OK || $photo->getSize() > 5242880) {
            throw new \DomainException('Sprawdź rozmiar zdjęcia (maks. 5 MB) i potwierdź prawa do jego wykorzystania.');
        }
        $stream = $photo->getStream();
        $bytes = $stream->read(5242881);
        if (!$stream->eof() || $bytes === '' || strlen($bytes) > 5242880) {
            throw new \DomainException('Zdjęcie jest puste lub przekracza 5 MB.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $ext = strtolower(pathinfo((string)$photo->getClientFilename(), PATHINFO_EXTENSION));
        $allowed = ['image/jpeg' => ['jpeg', 'jpg'], 'image/png' => ['png'], 'image/webp' => ['webp']];
        $info = @getimagesizefromstring($bytes);
        if (!in_array($ext, $allowed[$mime] ?? [], true) || !$info || $info['mime'] !== $mime
            || $info[0] < 1 || $info[1] < 1 || max($info[0], $info[1]) > 12000 || $info[0] * $info[1] > 16000000) {
            throw new \DomainException('Wybierz prawidłowe zdjęcie JPEG, PNG lub WebP do 16 megapikseli.');
        }
        $source = @imagecreatefromstring($bytes);
        if (!$source) {
            throw new \DomainException('Nie udało się odczytać obrazu.');
        }
        // Dekodowanie i ponowny zapis usuwa metadane oraz dane dołączone do pliku.
        $ratio = min(1, 2400 / max($info[0], $info[1]));
        $w = max(1, (int)round($info[0] * $ratio));
        $h = max(1, (int)round($info[1] * $ratio));
        $image = imagecreatetruecolor($w, $h);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagecopyresampled($image, $source, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
        $temp = tempnam(sys_get_temp_dir(), 'pb-img-');
        try {
            $ok = match ($mime) {
                'image/jpeg' => imagejpeg($image, $temp, 86),
                'image/png' => imagepng($image, $temp, 7),
                'image/webp' => imagewebp($image, $temp, 85),
            };
            if (!$ok || !filesize($temp)) {
                throw new \RuntimeException('Błąd zapisu obrazu.');
            }
            $storage = $this->storage();
            return $storage->addFile($temp, $storage->getFolder('/incoming/'),
                'pb-' . bin2hex(random_bytes(16)) . '.' . $ext, DuplicationBehavior::CANCEL);
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }

    public function attachment(array $row): ?File
    {
        $db = $this->pool->getConnectionForTable('sys_file_reference');
        $uid = $db->select(['uid_local'], 'sys_file_reference', ['pid' => $row['pid'], 'uid_foreign' => $row['uid'],
            'tablenames' => S::TABLE, 'fieldname' => 'attachment_references', 'deleted' => 0])->fetchOne();
        if (!$uid) {
            return null;
        }
        $storage = $this->storage();
        $file = $this->pool->getConnectionForTable('sys_file')->select(['identifier'], 'sys_file', ['uid' => (int)$uid, 'storage' => $storage->getUid()])->fetchOne();
        if (!is_string($file) || !preg_match('~^/incoming/pb-[a-f0-9]{32}\.(?:jpe?g|png|webp)$~D', $file)) {
            throw new \RuntimeException('Nieprawidłowe powiązanie prywatnego zdjęcia.');
        }
        return $storage->getFileByIdentifier($file);
    }

    public function attachmentContents(File $file): string
    {
        // Czytanie pojedynczego, wcześniej zweryfikowanego zdjęcia nie dodaje mountu do sesji redaktora.
        $storage = clone $this->storage();
        $storage->setEvaluatePermissions(false);
        return $storage->getFileContents($file);
    }

    public function approvedFolder(): Folder
    {
        $settings = $this->sites->getSiteByIdentifier(PortalScope::SITE)->getSettings();
        $uid = (int)$settings->get('polskiberlin.submissions.approvedStorage', 0);
        $path = (string)$settings->get('polskiberlin.submissions.approvedFolder', '');
        $storage = $uid > 0 && $uid !== (int)$settings->get('polskiberlin.submissions.storage', 0) ? $this->storages->findByUid($uid) : null;
        if (!$storage || $storage->getDriverType() !== 'Local' || !$storage->isPublic() || !$storage->isWritable() || !$storage->isOnline()
            || !preg_match('~^/polskiberlin-approved/(?:[a-z0-9][a-z0-9_-]*/)*$~D', $path)) {
            throw new \DomainException('Sprawdź przypisanie publicznego magazynu i katalogu zdjęć polski.berlin.');
        }
        $config = $storage->getConfiguration();
        $public = realpath(Environment::getPublicPath());
        $base = realpath(($config['pathType'] === 'relative' ? $public . '/' : '') . $config['basePath']);
        $expected = $base . str_replace('/', DIRECTORY_SEPARATOR, rtrim($path, '/'));
        if (!$public || !$base || !str_starts_with($base, $public . DIRECTORY_SEPARATOR)
            || realpath($expected) !== $expected || !$storage->hasFolder($path)) {
            throw new \DomainException('Publiczny katalog zdjęć polski.berlin jest niedostępny lub ma niedozwoloną lokalizację.');
        }
        return $storage->getFolder($path);
    }
}
