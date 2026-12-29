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

namespace Rbc\Polskiberlin\ViewHelpers;

use Rbc\Polskiberlin\Frontend\PublicImages;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Extbase\Domain\Model\FileReference as ModelReference;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

final class PublicImageViewHelper extends AbstractViewHelper
{
    protected $escapeOutput = false;

    public function __construct(private readonly PublicImages $images) {}

    public function initializeArguments(): void
    {
        $this->registerArgument('image', 'object', 'Publiczne zdjęcie lub referencja FAL');
        $this->registerArgument('profile', 'string', 'Rozmiar elementu', true);
        $this->registerArgument('variants', 'array', 'Warianty elementu treści Bootstrap Package', false, []);
    }

    public function render(): array|bool|string
    {
        $image = $this->arguments['image'] ?? null;
        if ($this->arguments['profile'] === 'visibility') {
            return ($image instanceof File || $image instanceof FileReference) && $this->images->canRender($image);
        }
        if ($this->arguments['profile'] === 'native') {
            return ($image instanceof File || $image instanceof FileReference) && $this->images->canRender($image)
                ? (string)$this->images->withProcessor($this->renderChildren(...)) : '';
        }
        return $image instanceof File || $image instanceof FileReference || $image instanceof ModelReference
            ? $this->images->image($image, $this->arguments['profile'], $this->arguments['variants'] ?? []) : [];
    }
}
