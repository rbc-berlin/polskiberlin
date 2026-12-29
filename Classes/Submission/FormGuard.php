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

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\RateLimiter\RateLimiterFactory;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

final readonly class FormGuard
{
    public function __construct(private RateLimiterFactory $limits) {}

    public function token(FrontendUserAuthentication $session, string $purpose): string
    {
        $secret = $session->getSessionData('pb-form-secret');
        if (!is_string($secret)) {
            $secret = bin2hex(random_bytes(32));
            $session->setAndSaveSessionData('pb-form-secret', $secret);
        }
        $body = time() . '.' . bin2hex(random_bytes(16));
        return $body . '.' . hash_hmac('sha256', $purpose . ':' . $body, $secret);
    }

    public function verify(ServerRequestInterface $request, array $post, string $purpose, string $bucket = 'public-forms', int $limit = 20): string
    {
        $limiter = $this->limits->createRequestBasedLimiter($request, [
            'id' => 'polskiberlin-' . $bucket, 'policy' => 'sliding_window', 'limit' => $limit, 'interval' => '15 minutes',
        ]);
        $token = $post['token'] ?? '';
        if (!$limiter->consume()->isAccepted()) {
            throw new \DomainException('Wysłano już kilka formularzy. Spróbuj ponownie później.');
        }
        $secret = $request->getAttribute('frontend.user')->getSessionData('pb-form-secret');
        if (!is_string($secret) || !is_string($token) || ($post['company_fax'] ?? '') !== ''
            || !preg_match('/^([0-9]{10})\.([0-9a-f]{32})\.([0-9a-f]{64})$/D', $token, $m)
            || (int)$m[1] > time() || time() - (int)$m[1] > 7200
            || !hash_equals(hash_hmac('sha256', $purpose . ':' . $m[1] . '.' . $m[2], $secret), $m[3])) {
            throw new \DomainException('Formularz wygasł lub żądanie jest nieprawidłowe. Sprawdź dane i wyślij ponownie.');
        }
        // Bardzo szybkie ponowienia zużywają dodatkowy limit; samo tempo nie blokuje pierwszego zgłoszenia.
        if ($bucket === 'public-forms' && time() - (int)$m[1] < 2) {
            $limiter->consume();
        }
        return hash('sha256', $token);
    }
}
