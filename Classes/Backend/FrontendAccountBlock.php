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

use Rbc\Polskiberlin\Account\AccountScope;
use TYPO3\CMS\Core\DataHandling\DataHandler;

final readonly class FrontendAccountBlock
{
    public function __construct(private AccountScope $accounts) {}

    public function processDatamap_postProcessFieldArray(string $status, string $table, int|string $id, array &$fields, DataHandler $handler): void
    {
        // Na tym etapie DataHandler zweryfikował uprawnienia do rekordu i pola.
        if ($status === 'update' && $table === 'fe_users' && isset($fields['disable'])
            && $this->accounts->setBackendDisabled((int)$id, (bool)$fields['disable'])) {
            // Pole zapisano razem z unieważnieniem sesji. Późniejszy UPDATE nie może go nadpisać.
            unset($fields['disable'], $fields['felogin_forgotHash']);
        }
    }
}
