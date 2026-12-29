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

namespace Rbc\Polskiberlin\Search;

final class SearchText
{
    public static function plain(string $value): string
    {
        $value = preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~isu', ' ', $value) ?? '';
        $value = preg_replace('~<[^>]+>~u', ' ', $value) ?? '';
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/[\s\p{C}]+/u', ' ', $value) ?? '');
    }

    public static function fold(string $value): string
    {
        $lower = mb_strtolower($value);
        $normalized = \Normalizer::normalize($lower, \Normalizer::FORM_D);
        $value = $normalized === false ? $lower : $normalized;
        $value = strtr($value, ['ł' => 'l', 'ß' => 'ss']);

        $folded = \Normalizer::normalize(preg_replace('/\p{Mn}+/u', '', $value) ?? '', \Normalizer::FORM_C);
        return $folded === false ? '' : $folded;
    }

    /** @return list<string> */
    public static function words(string $value): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', self::fold(mb_substr($value, 0, 200)), $matches);

        return array_values(array_unique($matches[0]));
    }

    public static function shortTokens(string $value): string
    {
        $tokens = preg_split('/[^\p{L}\p{N}]+/u', self::fold($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_unique(array_map(self::indexWord(...),
            array_filter($tokens, static fn(string $word): bool => mb_strlen($word) < 4))));
    }

    public static function indexWord(string $word): string
    {
        return mb_strlen($word) < 4 ? 'pbalias' . bin2hex($word) . 'z' : $word;
    }
}

