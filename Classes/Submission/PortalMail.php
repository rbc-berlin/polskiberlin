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

use Psr\Log\LoggerInterface;
use Rbc\Polskiberlin\Domain\Model\ContentSubmission as S;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Mail\MailMessage;

final readonly class PortalMail
{
    public function __construct(private UriBuilder $uris, private LoggerInterface $logger) {}

    private function send(MailMessage $message, ?string $recipient = null): void
    {
        $path = Environment::getConfigPath() . '/system/polskiberlin-mail.php';
        $config = is_file($path) ? require $path : null;
        if (!is_array($config)) {
            throw new \RuntimeException('Brak konfiguracji SMTP polski.berlin.');
        }
        $recipient = self::resolveRecipient($config, $recipient);
        foreach (['host', 'username', 'password', 'fromEmail', 'fromName'] as $key) {
            if (!is_string($config[$key] ?? null) || trim($config[$key]) === '') {
                throw new \RuntimeException('Niekompletna konfiguracja SMTP polski.berlin.');
            }
        }
        $port = filter_var($config['port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ($port === false) {
            throw new \RuntimeException('Nieprawidłowy port SMTP polski.berlin.');
        }

        $transport = new EsmtpTransport($config['host'], $port, $port === 465);
        $transport->setRequireTls(true)->setUsername($config['username'])->setPassword($config['password']);
        $transport->getStream()->setTimeout(15);
        if (isset($config['caPath'])) {
            if (!is_string($config['caPath']) || !is_dir($config['caPath'])) {
                throw new \RuntimeException('Nieprawidłowy katalog certyfikatów CA dla SMTP polski.berlin.');
            }
            $transport->getStream()->setStreamOptions(['ssl' => [
                'capath' => $config['caPath'],
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ]]);
        }
        try {
            $transport->send($message->from(new Address($config['fromEmail'], $config['fromName']))->to($recipient));
        } catch (TransportExceptionInterface $exception) {
            // Komunikaty transportu mogą zawierać adresy i nazwę konta SMTP.
            $detail = strtolower($exception->getMessage());
            $reason = match (true) {
                str_contains($detail, 'certificate verify failed') => 'certificate_verification',
                str_contains($detail, 'starttls'), str_contains($detail, 'tls required') => 'tls',
                str_contains($detail, 'getaddrinfo') => 'dns',
                str_contains($detail, 'authenticator') => 'authentication',
                str_contains($detail, 'connection could not be established') => 'connection',
                default => 'smtp_response',
            };
            $this->logger->error('Błąd transportu SMTP polski.berlin.', ['reason' => $reason, 'smtpCode' => $exception->getCode()]);
            throw $exception;
        }
    }

    // Powiadomienia redakcyjne nigdy nie trafiają domyślnie do skrzynki pierwotnego portalu.
    private static function resolveRecipient(array $config, ?string $recipient): string
    {
        if ($recipient !== null) {
            return $recipient;
        }
        $address = $config['recipientEmail'] ?? null;
        if (!is_string($address) || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            throw new \RuntimeException('Brak prawidłowej konfiguracji odbiorcy poczty polski.berlin.');
        }

        return $address;
    }

    public function account(string $recipient, string $purpose, string $link, int $minutes): void
    {
        $title = match ($purpose) {
            'activate' => 'Aktywuj konto', 'reset' => 'Ustaw nowe hasło',
            'email' => 'Potwierdź nowy adres e-mail', 'delete' => 'Potwierdź usunięcie konta',
        };
        $intro = 'Otwórz stronę i potwierdź operację. Link jest ważny przez ' . $minutes . ' min.';
        $footer = 'Jeśli to nie Twoja prośba, możesz pominąć tę wiadomość.';
        $html = '<div lang="pl" style="max-width:560px;font:16px/1.6 Arial;color:#25232b">'
            . '<strong>polski.berlin</strong><h1>' . $title . '</h1><p>' . $intro . '</p><p><a style="color:#a71932" href="'
            . htmlspecialchars($link, ENT_QUOTES) . '">' . $title . '</a></p><p>' . $footer . '</p></div>';
        $this->send((new MailMessage())->subject($title . ' | polski.berlin')
            ->text($intro . "\n\n" . $link . "\n\n" . $footer)->html($html), $recipient);
    }

    public function submission(int $id, array $data): void
    {
        $url = $this->uris->buildUriFromRoute('polskiberlin_submissions', ['submission' => $id], UriBuilder::SHAREABLE_URL);
        $date = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin')))->format('d.m.Y H:i');
        $label = S::ACTIONS[$data['action']] . ' / ' . S::TYPES[$data['submission_type']];
        $this->send((new MailMessage())->subject('Nowe zgłoszenie polski.berlin #' . $id)
            ->text($label . "\n" . $data['payload']['name'] . "\nData: " . $date . "\nNumer: " . $id . "\nOtwórz w TYPO3: " . $url));
    }

    public function contact(string $name, string $email, string $subject, string $message, string $canonical): void
    {
        $this->send((new MailMessage())->replyTo($email)->subject('Kontakt polski.berlin: ' . $subject)
            ->text('Imię: ' . $name . "\n\n" . $message . ($canonical === '' ? '' : "\n\nZgłaszana strona: " . $canonical)));
    }
}
