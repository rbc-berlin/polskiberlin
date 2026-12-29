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

use Rbc\Polskiberlin\Backend\PortalScope;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

ExtensionManagementUtility::addTCAcolumns('sys_category', [
    PortalScope::CATEGORY_FIELD => [
        'label' => 'Kod kategorii polski.berlin',
        'description' => 'Trwały identyfikator słownika.',
        'exclude' => true,
        'displayCond' => 'FIELD:' . PortalScope::CATEGORY_FIELD . ':REQ:true',
        'config' => [
            'type' => 'input',
            'nullable' => true,
            'default' => null,
            'max' => 191,
            'readOnly' => true,
        ],
    ],
]);

ExtensionManagementUtility::addToAllTCAtypes('sys_category', PortalScope::CATEGORY_FIELD, '', 'after:title');
