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

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once dirname(__DIR__, 2) . '/Classes/Submission/PortalMail.php';
$method = new ReflectionMethod(\Rbc\Polskiberlin\Submission\PortalMail::class, 'resolveRecipient');
$count = 0;
foreach ([[], ['recipientEmail' => ''], ['recipientEmail' => ['a']], ['recipientEmail' => 'invalid']] as $config) {
    try {
        $method->invoke(null, $config, null);
        throw new LogicException('Brak odmowy wysyłki przy niezdefiniowanym odbiorcy.');
    } catch (RuntimeException) {
        ++$count;
    }
}
foreach ([
    [['recipientEmail' => 'editor@example.invalid'], null, 'editor@example.invalid'],
    [[], 'account@example.invalid', 'account@example.invalid'],
    [['recipientEmail' => 'editor@example.invalid'], 'account@example.invalid', 'account@example.invalid'],
] as [$config, $recipient, $expected]) {
    if ($method->invoke(null, $config, $recipient) !== $expected) {
        throw new LogicException('Niewłaściwy odbiorca wiadomości.');
    }
    ++$count;
}
echo "PASS: $count prób odbiorcy bez połączenia SMTP.\n";
