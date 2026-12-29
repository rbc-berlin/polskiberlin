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

// Kolejka i prywatne pliki mają własną kontrolę dostępu w module moderacji.
return [
    'ctrl' => ['title' => 'Zgłoszenia polski.berlin', 'label' => 'uid', 'crdate' => 'crdate',
        'tstamp' => 'tstamp', 'hideTable' => true, 'readOnly' => true, 'security' => ['ignorePageTypeRestriction' => true]],
    'columns' => ['attachment_references' => ['label' => 'Prywatne zdjęcie', 'config' => [
        'type' => 'file', 'allowed' => 'jpg,jpeg,png,webp', 'maxitems' => 1, 'readOnly' => true,
    ]]],
    'types' => ['0' => ['showitem' => '']],
];
