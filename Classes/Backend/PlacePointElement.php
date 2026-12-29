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

use TYPO3\CMS\Backend\Form\Element\InputTextElement;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Utility\PathUtility;

final class PlacePointElement extends InputTextElement
{
    public function render(): array
    {
        $result = parent::render();
        $parameters = $this->data['parameterArray'];
        if ($parameters['fieldConf']['config']['readOnly'] ?? false) {
            return $result;
        }
        $picker = PathUtility::getPublicResourceWebPath('EXT:polskiberlin/Resources/Public/JavaScript/Backend/place-picker.html');
        $site = \TYPO3\CMS\Core\Utility\GeneralUtility::makeInstance(\TYPO3\CMS\Core\Site\SiteFinder::class)->getSiteByIdentifier(PortalScope::SITE);
        $style = $site->getSettings()->get('polskiberlin.map.style', 'https://tiles.openfreemap.org/styles/liberty');
        $result['javaScriptModules'][] = JavaScriptModuleInstruction::create('@rbc/polskiberlin/place-point.js');
        $result['html'] .= '<pb-place-point data-field="' . htmlspecialchars($parameters['itemFormElName']) . '" data-picker="'
            . htmlspecialchars($picker) . '" data-style="' . htmlspecialchars($style) . '"><button type="button" class="btn btn-default mt-2">Wskaż punkt na mapie</button>'
            . '<div class="mt-2" hidden style="height:320px"></div><p role="status"></p></pb-place-point>';
        if (in_array($this->data['tableName'], [CatalogTca::EVENT, CatalogTca::EVENT_OCCURRENCE], true)) {
            $fields = CatalogTca::eventLocation($this->data['tableName'] === CatalogTca::EVENT_OCCURRENCE);
            $custom = array_diff(array_keys($fields), ['location_mode', 'default_place', 'location_note', 'place_override']);
            $result['html'] .= '<pb-event-location data-field="' . htmlspecialchars($parameters['itemFormElName'])
                . '" data-custom="' . implode(',', $custom) . '"></pb-event-location>';
        }
        return $result;
    }
}
