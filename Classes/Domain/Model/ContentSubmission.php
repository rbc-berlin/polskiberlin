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

namespace Rbc\Polskiberlin\Domain\Model;

use Rbc\Polskiberlin\Backend\CatalogTca;

final class ContentSubmission
{
    public const TABLE = CatalogTca::PREFIX . 'contentsubmission';
    public const SOURCE_KEY = '_submission_source';
    public const TYPES = ['event' => 'Wydarzenie', 'organization' => 'Organizacja', 'place' => 'Miejsce'];
    public const ACTIONS = ['create' => 'Nowy wpis', 'correction' => 'Korekta'];
    public const STATES = ['new' => 'Nowe', 'in_review' => 'W rozpatrzeniu', 'accepted' => 'Zaakceptowane', 'rejected' => 'Odrzucone'];
}
