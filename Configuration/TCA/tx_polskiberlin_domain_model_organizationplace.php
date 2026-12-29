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

use Rbc\Polskiberlin\Backend\CatalogTca as Tca;

return Tca::child('Powiązanie organizacji z miejscem', 'place', 'organization', [
    'place' => Tca::foreign('Miejsce', Tca::PLACE),
    'relation_role' => Tca::select('Funkcja miejsca', Tca::LOCATION_ROLES, 'other'),
    'is_primary' => Tca::check('Główna publiczna lokalizacja'),
    'note' => Tca::text('Notatka'),
]);
