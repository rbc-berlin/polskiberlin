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

use TYPO3\CMS\Extbase\Utility\ExtensionUtility;

defined('TYPO3') or die();

foreach ([
    'DistrictStatistics' => ['Statystyki dzielnicy', 'Liczniki wydarzeń, miejsc i organizacji.'],
    'DistrictRecordList' => ['Lista katalogowa dzielnicy', 'Wydarzenia, miejsca lub organizacje z wybranej dzielnicy.'],
] as $plugin => [$title, $description]) {
    ExtensionUtility::registerPlugin(
        'Polskiberlin',
        $plugin,
        $title,
        'mimetypes-x-sys_category',
        'plugins',
        $description,
        'FILE:EXT:polskiberlin/Configuration/FlexForms/' . $plugin . '.xml',
    );
}
