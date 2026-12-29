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

namespace Rbc\Polskiberlin\Seo;

final class SeoState
{
    public const ATTRIBUTE = 'polskiberlin.seo';

    public function __construct(
        public bool $index,
        public bool $follow,
        public string $canonical = '',
        public int $pageNumber = 1,
    ) {}

    public function robots(): string
    {
        return ($this->index ? 'index' : 'noindex') . ', ' . ($this->follow ? 'follow' : 'nofollow');
    }

    public function exclude(): void
    {
        $this->index = false;
        $this->canonical = '';
    }
}
