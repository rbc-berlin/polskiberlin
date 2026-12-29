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

namespace Rbc\Polskiberlin\Account;

final class AccountPassword
{
    public const REQUIREMENTS = 'Od 8 do 256 znaków, w tym co najmniej jedna duża litera i jedna cyfra. Znaki specjalne są opcjonalne.';
    public const PATTERN = '(?=[^\p{Cc}]*\p{Lu})(?=[^\p{Cc}]*\p{Nd})[^\p{Cc}]{8,256}';

    public static function validate(string $password, string $repeated): void
    {
        if (!preg_match('/\A(?:' . self::PATTERN . ')\z/u', $password)) {
            throw new \DomainException('Sprawdź wymagania dotyczące hasła. ' . self::REQUIREMENTS);
        }
        if ($password !== $repeated) {
            throw new \DomainException('Wpisz dwa identyczne hasła.');
        }
    }
}
