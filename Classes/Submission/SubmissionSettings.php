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

namespace Rbc\Polskiberlin\Submission;

use Rbc\Polskiberlin\Backend\PortalScope;
use TYPO3\CMS\Core\Registry;

final readonly class SubmissionSettings
{
    private const NAMESPACE = 'tx_polskiberlin.site.' . PortalScope::SITE;
    private const REQUIRE_LOGIN = 'submissions.requireLogin';

    public function __construct(private Registry $registry) {}

    public function requiresLogin(): bool
    {
        return (bool)$this->registry->get(self::NAMESPACE, self::REQUIRE_LOGIN, false);
    }

    public function saveRequireLogin(bool $enabled): void
    {
        $this->registry->set(self::NAMESPACE, self::REQUIRE_LOGIN, $enabled);
    }
}
