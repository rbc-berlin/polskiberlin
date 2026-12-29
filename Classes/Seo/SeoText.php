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

final class SeoText
{
    public static function plain(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('~</?(?:p|br|div|li|h[1-6])\b[^>]*>~iu', ' ', $text) ?? '';
        $text = str_replace(["\u{2013}", "\u{2014}"], '-', strip_tags($text));
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    public static function short(string $text, int $limit): string
    {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }
        $head = mb_substr($text, 0, $limit - 1);
        $boundary = mb_strrpos($head, ' ');
        return rtrim($boundary === false ? $head : mb_substr($head, 0, $boundary), " ,;:.-") . '…';
    }

    public static function sentence(string $text): string
    {
        return $text === '' || preg_match('/[.!?…]$/u', $text) ? $text : $text . '.';
    }
}
