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
/*
 * Oznaczenie obejmuje autorski kod i zmiany polski.berlin; pozostałości szkieletu Sitepackage Builder zachowują MIT (LICENSES/Sitepackage-Builder-MIT.txt).
 */

defined('TYPO3') or die('Access denied.');

$GLOBALS['TYPO3_CONF_VARS']['BE']['customPermOptions']['polskiberlin'] = [
    'header' => 'polski.berlin',
    'items' => ['moderate' => ['Moderacja zgłoszeń polski.berlin', 'actions-document']],
];

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1795510124] = [
    'nodeName' => 'polskiberlinEventDatetime',
    'priority' => 40,
    'class' => \Rbc\Polskiberlin\Backend\EventDatetimeElement::class,
];

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1795510125] = [
    'nodeName' => 'polskiberlinPlacePoint',
    'priority' => 40,
    'class' => \Rbc\Polskiberlin\Backend\PlacePointElement::class,
];

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][] = \Rbc\Polskiberlin\Backend\FrontendAccountBlock::class;

// Add default RTE configuration
$GLOBALS['TYPO3_CONF_VARS']['RTE']['Presets']['polskiberlin'] = 'EXT:polskiberlin/Configuration/RTE/Default.yaml';

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][] = \Rbc\Polskiberlin\Backend\RecordGuard::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass'][] = \Rbc\Polskiberlin\Backend\RecordGuard::class;

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][] = \Rbc\Polskiberlin\Backend\CatalogGuard::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass'][] = \Rbc\Polskiberlin\Backend\CatalogGuard::class;

foreach ([
    'EventList' => 'listEvents',
    'OrganizationList' => 'listOrganizations',
    'PlaceList' => 'listPlaces',
    'EventDetail' => 'showEvent',
    'OrganizationDetail' => 'showOrganization',
    'PlaceDetail' => 'showPlace',
    'DistrictStatistics' => 'statistics',
    'DistrictRecordList' => 'districtList',
] as $plugin => $action) {
    \TYPO3\CMS\Extbase\Utility\ExtensionUtility::configurePlugin(
        'Polskiberlin',
        $plugin,
        [\Rbc\Polskiberlin\Controller\CatalogController::class => $action],
    );
}

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][] = \Rbc\Polskiberlin\Backend\CatalogSlugRedirects::class;

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][] = \Rbc\Polskiberlin\Backend\SearchIndexUpdates::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass'][] = \Rbc\Polskiberlin\Backend\SearchIndexUpdates::class;
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['ke_search']['getQueryParts'][] = \Rbc\Polskiberlin\Search\SearchCandidates::class;

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][] = \Rbc\Polskiberlin\Backend\EditorialPages::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass'][] = \Rbc\Polskiberlin\Backend\EditorialPages::class;

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][] = \Rbc\Polskiberlin\Backend\InvalidatePublicPages::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass'][] = \Rbc\Polskiberlin\Backend\InvalidatePublicPages::class;
