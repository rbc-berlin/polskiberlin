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

use Rbc\Polskiberlin\Domain\Event\EventTime;
use TYPO3\CMS\Backend\Form\Element\DatetimeElement;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Utility\StringUtility;

final class EventDatetimeElement extends DatetimeElement
{
    private const TIME_ANCHOR = '2000-02-15';

    public function render(): array
    {
        $data = $this->data;
        $parameters = $data['parameterArray'];
        $value = $parameters['itemFormElValue'];
        $berlin = $value instanceof \DateTimeInterface ? EventTime::berlin($value) : null;
        $name = $parameters['itemFormElName'];
        $allDayName = '';
        if ($data['tableName'] === CatalogTca::EVENT_OCCURRENCE) {
            $allDayName = substr($name, 0, strrpos($name, '[')) . '[is_all_day]';
        }
        $allDay = $allDayName !== '' && !empty($data['databaseRow']['is_all_day']);
        if ($allDay && $data['fieldName'] === 'ends_at') {
            $berlin = $berlin?->modify('-1 day');
        }
        if ($parameters['fieldConf']['config']['readOnly'] ?? false) {
            $result = $this->initializeResultArray();
            $result['html'] = '<label class="form-label">' . htmlspecialchars((string)$parameters['fieldConf']['label'])
                . '</label><div class="form-control-plaintext">'
                . htmlspecialchars($berlin?->format($allDay ? 'Y-m-d' : 'Y-m-d H:i P') ?? '') . '</div>';
            return $result;
        }

        // Rozdzielenie daty i godziny zapobiega zmianie godziny przez strefę przeglądarki.
        $date = $this->renderPart($parameters, 'date', $berlin?->setTime(12, 0), ' - data');
        $anchor = new \DateTimeImmutable(self::TIME_ANCHOR, new \DateTimeZone('UTC'));
        $anchor = $anchor->setTime((int)$berlin?->format('H'), (int)$berlin?->format('i'));
        $time = $this->renderPart($parameters, 'time', $berlin === null && $data['fieldName'] === 'ends_at' ? null : $anchor, ' - godzina');
        $this->data = $data;

        $choice = $berlin === null ? '' : EventTime::occurrenceChoice($berlin);
        $selectId = StringUtility::getUniqueId('polskiberlin-datetime-choice-');
        $foldName = substr($name, 0, -1) . '_pb_fold]';
        $result = $this->mergeChildReturnIntoExistingResult($date, $time, false);
        $result['html'] = '<polskiberlin-berlin-datetime class="d-block" data-time-anchor="' . self::TIME_ANCHOR
            . '" data-all-day-name="' . htmlspecialchars($allDayName) . '">'
            . '<div data-pb-date>' . $date['html'] . '</div>'
            . '<div class="mt-2" data-pb-time' . ($allDay ? ' hidden' : '') . '>' . $time['html'] . '</div>'
            . '<div class="mt-2" data-pb-fold' . ($choice === '' || $allDay ? ' hidden' : '') . '>'
            . '<label class="form-label" for="' . $selectId . '">Wystąpienie powtarzającej się godziny</label>'
            . '<select class="form-select" id="' . $selectId . '" name="' . htmlspecialchars($foldName) . '">'
            . '<option value="">Wybierz wystąpienie</option>'
            . '<option value="earlier"' . ($choice === 'earlier' ? ' selected' : '') . '>Pierwsze wystąpienie (czas letni, CEST)</option>'
            . '<option value="later"' . ($choice === 'later' ? ' selected' : '') . '>Drugie wystąpienie (czas zimowy, CET)</option>'
            . '</select></div><div class="text-danger mt-1" role="status" data-pb-gap hidden>'
            . 'Ta godzina nie istnieje w Berlinie w dniu zmiany czasu. Wybierz inną godzinę.'
            . '</div></polskiberlin-berlin-datetime>';
        $result['javaScriptModules'][] = JavaScriptModuleInstruction::create('@rbc/polskiberlin/berlin-datetime.js');
        return $result;
    }

    private function renderPart(array $parameters, string $format, ?\DateTimeImmutable $value, string $suffix): array
    {
        $parameters['itemFormElName'] = substr($parameters['itemFormElName'], 0, -1) . '_pb_' . $format . ']';
        $parameters['itemFormElValue'] = $value;
        $parameters['fieldConf']['label'] .= $suffix;
        $parameters['fieldConf']['config']['format'] = $format;
        unset($parameters['fieldConf']['config']['placeholder']);
        if ($format === 'time') {
            unset($parameters['fieldConf']['config']['range'], $parameters['fieldConf']['config']['required']);
            unset($parameters['fieldConf']['description']);
        }
        $this->data['parameterArray'] = $parameters;
        return parent::render();
    }

    public function label(array &$parameters): void
    {
        $start = $parameters['row']['starts_at'] ?? null;
        if (is_numeric($start)) {
            $start = new \DateTimeImmutable('@' . $start);
        }
        $parameters['title'] = $start instanceof \DateTimeInterface
            ? EventTime::berlin($start)->format(!empty($parameters['row']['is_all_day']) ? 'Y-m-d' : 'Y-m-d H:i T')
            : 'Termin bez daty';
    }
}
