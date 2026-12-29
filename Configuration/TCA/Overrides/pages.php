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

use Rbc\Polskiberlin\Backend\CatalogTca;
use Rbc\Polskiberlin\Backend\PortalScope;
use Rbc\Polskiberlin\Search\EditorialSearchSource;
use Rbc\Polskiberlin\Search\PageDistrict;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

$districtItems = [['label' => '', 'value' => '']];
foreach (PortalScope::DISTRICTS as $code => $label) {
    $districtItems[] = ['label' => $label . ' (' . $code . ')', 'value' => $code];
}

ExtensionManagementUtility::addTCAcolumns('pages', [
    PageDistrict::FIELD => [
        'label' => 'Dzielnica w polski.berlin',
        'description' => 'Automatyczny wybór korzysta z głównej strony dzielnicy. Ręczny wybór zostaje zachowany po przeniesieniu strony.',
        'exclude' => true,
        'displayCond' => 'USER:' . PortalScope::class . '->showPageDistrictAssignment',
        'config' => [
            'type' => 'select',
            'renderType' => 'selectSingle',
            'items' => [
                ['label' => 'Automatycznie z drzewa stron', 'value' => ''],
                ['label' => 'Bez przypisania do dzielnicy', 'value' => PageDistrict::NONE],
                ...array_slice($districtItems, 1),
            ],
            'default' => '',
        ],
    ],
    EditorialSearchSource::TOPIC_FIELD => CatalogTca::pageTopics() + [
        'displayCond' => 'USER:' . PortalScope::class . '->showPageSearchFields',
    ],
    PortalScope::DISTRICT_FIELD => [
        'label' => 'Kod dzielnicy polski.berlin',
        'exclude' => true,
        'displayCond' => 'USER:' . PortalScope::class . '->showDistrictField',
        'config' => [
            'type' => 'select',
            'renderType' => 'selectSingle',
            'items' => $districtItems,
            'default' => '',
            'readOnly' => true,
        ],
    ],
]);

ExtensionManagementUtility::addFieldsToPalette('pages', 'title', PortalScope::DISTRICT_FIELD, 'after:slug');
ExtensionManagementUtility::addFieldsToPalette('pages', 'title', PageDistrict::FIELD, 'after:' . PortalScope::DISTRICT_FIELD);
ExtensionManagementUtility::addToAllTCAtypes('pages', EditorialSearchSource::TOPIC_FIELD, '1', 'after:categories');
