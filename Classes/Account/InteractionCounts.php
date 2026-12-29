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

use Doctrine\DBAL\Connection;

final class InteractionCounts
{
    /** @return array{like: string, attend: string} */
    public static function forRecord(Connection $db, int $usersPid, int $interactionsPid, string $kind, int $id, int $now): array
    {
        $table = AccountScope::INTERACTIONS[$kind];
        $totals = $kind === 'event'
            ? 'COUNT(CASE WHEN i.is_liked=1 THEN 1 END) AS likes, COUNT(CASE WHEN i.is_attending=1 THEN 1 END) AS attending'
            : 'COUNT(*) AS likes';
        $row = $db->fetchAssociative(
            'SELECT ' . $totals . ' FROM fe_users u INNER JOIN ' . $table . ' i ON i.fe_user=u.uid AND i.' . $kind . '=? AND i.pid=?'
            . ' WHERE u.pid=? AND u.deleted=0 AND u.disable=0 AND u.tx_polskiberlin_email IS NOT NULL AND u.tx_polskiberlin_email<>\'\''
            . ' AND u.starttime<=? AND (u.endtime=0 OR u.endtime>?)',
            [$id, $interactionsPid, $usersPid, $now, $now],
        );
        return [
            'like' => self::label((int)$row['likes'], ['polubienie', 'polubienia', 'polubień']),
            'attend' => self::label((int)($row['attending'] ?? 0), ['deklaracja udziału', 'deklaracje udziału', 'deklaracji udziału']),
        ];
    }

    private static function label(int $count, array $forms): string
    {
        $few = in_array($count % 10, [2, 3, 4], true) && !in_array($count % 100, [12, 13, 14], true);
        return $count . ' ' . $forms[$count === 1 ? 0 : ($few ? 1 : 2)];
    }
}
