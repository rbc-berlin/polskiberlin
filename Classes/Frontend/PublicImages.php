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

namespace Rbc\Polskiberlin\Frontend;

use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Imaging\ImageManipulation\CropVariantCollection;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Utility\CommandUtility;
use TYPO3\CMS\Extbase\Domain\Model\FileReference as ModelReference;

final class PublicImages
{
    private const PROFILES = [
        'thumb' => [[88, 144], '4.4rem', 144 / 116],
        'row' => [[80, 160, 240], '(max-width: 42rem) 4.25rem, clamp(4.5rem, 8vw, 7.5rem)', 5 / 4],
        'card' => [[320, 480, 660], '(max-width: 42rem) 92vw, (max-width: 60rem) 45vw, min(29vw, 28rem)', 16 / 9],
        'hero' => [[400, 760, 1160], '(max-width: 42rem) 92vw, min(56vw, 52rem)', null],
        'gallery' => [[240, 400, 640], '(max-width: 42rem) 30vw, min(18vw, 18rem)', null],
        'editorial' => [[320, 640, 960], '(max-width: 42rem) 92vw, min(70vw, 60rem)', null],
    ];

    private ?string $windowsPath = null;
    private bool $checkedProcessor = false;

    public function __construct(private readonly LoggerInterface $logger) {}

    public static function isPublic(File $file): bool
    {
        return $file->getStorage()->isPublic() && $file->getStorage()->isOnline() && !$file->isMissing() && !$file->isDeleted();
    }

    public function canRender(File|FileReference $image): bool
    {
        try {
            return self::isPublic($image instanceof FileReference ? $image->getOriginalFile() : $image);
        } catch (\Exception) {
            return false;
        }
    }

    /** @return array{src:string, srcset:string, sizes:string, width:int, height:int, alt:string, title:string}|array{native:bool}|array{} */
    public function image(File|FileReference|ModelReference|null $image, string $profile, array $editorialVariants = []): array
    {
        if ($image === null || !isset(self::PROFILES[$profile])) {
            return [];
        }
        try {
            if ($image instanceof ModelReference) {
                $image = $image->getOriginalResource();
            }
            $file = $image instanceof FileReference ? $image->getOriginalFile() : $image;
            if (!$file instanceof File || !self::isPublic($file)) {
                return [];
            }
            $src = (string)$file->getPublicUrl();
            $sourceWidth = (int)$file->getProperty('width');
            $sourceHeight = (int)$file->getProperty('height');
            if ($src === '' || $sourceWidth <= 0 || $sourceHeight <= 0) {
                return [];
            }
            [$widths, $sizes, $ratio] = self::PROFILES[$profile];
            $data = ['src' => $src, 'srcset' => '', 'sizes' => $sizes, 'width' => $sourceWidth, 'height' => $sourceHeight,
                'alt' => (string)$image->getProperty('alternative'), 'title' => (string)$image->getProperty('title')];
            if (!in_array($file->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true)) {
                return $data;
            }
            $crops = CropVariantCollection::create((string)($image->hasProperty('crop') ? $image->getProperty('crop') : ''));
            $crop = $crops->getCropArea();
            $editorialWidth = (int)($editorialVariants['default']['width'] ?? 0);
            if ($profile === 'editorial' && $editorialWidth > 0) {
                $ratio = (float)($editorialVariants['default']['aspectRatio'] ?? 0) ?: null;
                $sizeParts = [];
                foreach ($editorialVariants as $name => $variant) {
                    if ((float)($variant['aspectRatio'] ?? 0) !== (float)$ratio
                        || (!$crops->getCropArea($name)->isEmpty() && (string)$crops->getCropArea($name) !== (string)$crop)) {
                        // TYPO3 zachowuje osobno zdefiniowane kadry i proporcje w znacznikach picture.
                        return ['native' => true];
                    }
                    $breakpoint = (int)($variant['breakpoint'] ?? 0);
                    $width = min((int)($variant['width'] ?? 0), 960);
                    if ($breakpoint > 0 && $width > 0) {
                        $sizeParts[$breakpoint] = '(min-width: ' . $breakpoint . 'px) ' . $width . 'px';
                    }
                }
                krsort($sizeParts, SORT_NUMERIC);
                $lowest = (int)($editorialVariants['extrasmall']['width'] ?? $editorialWidth);
                $sizes = implode(', ', [...array_values($sizeParts), 'min(92vw, ' . min($lowest ?: $editorialWidth, 960) . 'px)']);
            }
            $maxWidth = min($sourceWidth, max($widths), $editorialWidth > 0 ? $editorialWidth : PHP_INT_MAX);
            if ($ratio !== null) {
                $maxWidth = min($maxWidth, (int)floor($sourceHeight * $ratio));
            }
            $candidates = array_unique(array_map(static fn(int $width): int => min($width, $maxWidth), $widths));
            if ($maxWidth <= 0 || (count($candidates) === 1 && $maxWidth === $sourceWidth
                    && $ratio === null && $crop->isEmpty())) {
                return $data;
            }
            $variants = $this->process($file, $candidates, $ratio, $crop->isEmpty() ? null : $crop->makeAbsoluteBasedOnFile($image));
            if ($variants === []) {
                return $data;
            }
            $largest = end($variants);
            return array_replace($data, $largest, [
                'sizes' => $sizes,
                'srcset' => count($variants) > 1 ? implode(', ', array_map(
                    static fn(array $variant): string => str_replace(',', '%2C', $variant['src']) . ' ' . $variant['width'] . 'w',
                    $variants,
                )) : '',
            ]);
        } catch (\Exception $error) {
            $this->logger->warning('Nie udało się przygotować publicznego wariantu obrazu.', ['type' => $error::class]);
            return $data ?? [];
        }
    }

    private function process(File $file, array $widths, ?float $ratio, ?\TYPO3\CMS\Core\Imaging\ImageManipulation\Area $crop): array
    {
        return $this->withProcessor(static function () use ($file, $widths, $ratio, $crop): array {
            $variants = $urls = [];
            $maxWidth = max($widths);
            foreach ($widths as $width) {
                $instructions = ['width' => $ratio === null ? (string)$width : $width . 'c', 'crop' => $crop];
                if ($ratio !== null) {
                    $instructions['height'] = round($width / $ratio) . 'c';
                }
                $processed = $file->process(ProcessedFile::CONTEXT_IMAGECROPSCALEMASK, $instructions);
                $url = (string)$processed->getPublicUrl();
                $actualWidth = (int)$processed->getProperty('width');
                $height = (int)$processed->getProperty('height');
                if ($url !== '' && $actualWidth > 0 && $actualWidth <= $maxWidth && $height > 0 && !isset($urls[$url])) {
                    $variants[$actualWidth] = ['src' => $url, 'width' => $actualWidth, 'height' => $height];
                    $urls[$url] = true;
                }
            }
            ksort($variants, SORT_NUMERIC);
            return $variants;
        });
    }

    public function withProcessor(callable $render): mixed
    {
        $gfx = &$GLOBALS['TYPO3_CONF_VARS']['GFX'];
        $previous = $gfx['processor_path'] ?? '';
        $path = $this->windowsProcessorPath();
        if ($path !== null) {
            // Lokalny Classic może odziedziczyć linuksową ścieżkę TYPO3. Ustawienie dotyczy tylko przetwarzania tego obrazu.
            $gfx['processor_path'] = $path;
        }
        try {
            return $render();
        } finally {
            if ($path !== null) {
                $gfx['processor_path'] = $previous;
            }
        }
    }

    private function windowsProcessorPath(): ?string
    {
        if ($this->checkedProcessor) {
            return $this->windowsPath;
        }
        $this->checkedProcessor = true;
        $gfx = $GLOBALS['TYPO3_CONF_VARS']['GFX'];
        if (Environment::isWindows() && !empty($gfx['processor_enabled']) && $gfx['processor'] === 'ImageMagick'
            && !is_file($gfx['processor_path'] . 'magick.exe') && !is_file($gfx['processor_path'] . 'identify.exe')) {
            $command = CommandUtility::getCommand('magick');
            $executable = is_string($command) ? realpath(trim($command, '"')) : false;
            if ($executable && is_file($executable) && strtolower(basename($executable)) === 'magick.exe') {
                $this->windowsPath = str_replace('\\', '/', dirname($executable)) . '/';
            }
        }
        return $this->windowsPath;
    }
}
