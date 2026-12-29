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

namespace Rbc\Polskiberlin\Backend;

use TYPO3\CMS\Core\Utility\GeneralUtility;

final class TaxonomyDictionary
{
    public const ROOT = 'polskiberlin';
    public const BRANCHES = ['topics', 'event_types', 'organization_types', 'place_types', 'audiences'];

    private ?array $labels = null;

    /** @return array<string, string> Etykiety w kolejności od rodziców do potomków. */
    public function labels(): array
    {
        if ($this->labels !== null) {
            return $this->labels;
        }
        $path = GeneralUtility::getFileAbsFileName('EXT:polskiberlin/Resources/Private/Taxonomy/categories.json');
        $labels = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($labels) || !isset($labels[self::ROOT])) {
            throw new \RuntimeException('Brak korzenia słownika polski.berlin.');
        }
        foreach ($labels as $code => $label) {
            $parent = self::parentOf($code);
            if (!is_string($label) || $label === '' || mb_strlen($label) > 255 || strlen($code) > 191
                || !preg_match('/^[a-z][a-z0-9_]*(?:\.[a-z0-9_]+)*$/D', $code)
                || ($parent !== null && !isset($labels[$parent]))
                || ($parent === self::ROOT && !in_array($code, self::BRANCHES, true))
            ) {
                throw new \RuntimeException('Nieprawidłowy węzeł słownika: ' . $code);
            }
        }
        foreach (self::BRANCHES as $branch) {
            if (!isset($labels[$branch])) {
                throw new \RuntimeException('Brak gałęzi słownika: ' . $branch);
            }
        }

        return $this->labels = $labels;
    }

    public static function parentOf(string $code): ?string
    {
        if ($code === self::ROOT) {
            return null;
        }
        $separator = strrpos($code, '.');

        return $separator === false ? self::ROOT : substr($code, 0, $separator);
    }
}
