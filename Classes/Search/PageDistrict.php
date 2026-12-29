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

use Rbc\Polskiberlin\Backend\PortalScope;

final class PageDistrict
{
    public const FIELD = 'tx_polskiberlin_district_assignment';
    public const NONE = 'none';

    /** @param list<array> $line Strona, jej rodzic i dalsi przodkowie aż do korzenia witryny. */
    public static function resolve(array $line): ?string
    {
        $selection = $line[0][self::FIELD] ?? '';
        if ($selection === self::NONE) {
            return null;
        }
        if (isset(PortalScope::DISTRICTS[$selection])) {
            return $selection;
        }

        foreach ($line as $page) {
            $code = $page[PortalScope::DISTRICT_FIELD] ?? '';
            if (isset(PortalScope::DISTRICTS[$code])) {
                return $code;
            }
        }

        return null;
    }
}

