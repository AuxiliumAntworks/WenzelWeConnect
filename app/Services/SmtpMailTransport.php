<?php
declare(strict_types=1);

namespace App\Services;

use Closure;
use RuntimeException;
use Throwable;

final class SmtpMailTransport implements MailTransport
{
    private Closure $connect;

    public function __construct(?callable $connect = null, private readonly ?array $settings = null, private readonly ?MailLogService $logger = null)
    {
        $this->connect = Closure::fromCallable($connect ?? static fn(array $settings): SmtpConnection => new SmtpSocketConnection($settings));
    }

    public function send(MailMessage $mail): bool
    {
        return ($this->logger ?? new MailLogService())->send($mail, 'smtp', fn(?MailMessage $prepared = null): bool => $this->deliver($prepared ?? $mail));
    }

    private function deliver(MailMessage $mail): bool
    {
        $settings = $this->settings ?? self::settings();
        if ($mail->fromEmail === '' || !filter_var($mail->fromEmail, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('SMTP-Absenderadresse ist ungültig.');
        }
        $recipients = $mail->recipients();
        if (!$recipients) { throw new RuntimeException('Keine gültigen SMTP-Empfänger.'); }
        $connection = $this->open($settings);
        try {
            self::handshake($connection, $settings);
            [, $message] = $mail->mime(false);
            self::command($connection, 'MAIL FROM:<'.$mail->fromEmail.'>', ['250']);
            foreach ($recipients as $recipient) { self::command($connection, 'RCPT TO:<'.$recipient.'>', ['250','251']); }
            self::command($connection, 'DATA', ['354']);
            $message = str_replace("\n.", "\n..", str_replace("\r\n", "\n", $message));
            $connection->write(str_replace("\n", "\r\n", $message)."\r\n.\r\n");
            $response = $connection->read();
            if (substr($response, 0, 3) !== '250') { throw new RuntimeException('SMTP DATA wurde nicht angenommen: '.trim($response)); }
            self::command($connection, 'QUIT', ['221','250']);
            return true;
        } catch (Throwable $error) {
            try { $connection->write("QUIT\r\n"); } catch (Throwable) {}
            throw $error;
        } finally {
            $connection->close();
        }
    }

    public static function command(SmtpConnection $connection, string $command, array $expectedCodes = ['250']): string
    {
        $connection->write($command."\r\n");
        $response = $connection->read();
        if (!in_array(substr($response, 0, 3), $expectedCodes, true)) {
            throw new RuntimeException('SMTP-Fehler bei "'.$command.'": '.trim($response));
        }
        return $response;
    }

    private function open(array $settings): SmtpConnection
    {
        if ($settings['host'] === '') { throw new RuntimeException('SMTP-Host ist nicht gesetzt.'); }
        return ($this->connect)($settings);
    }

    private static function handshake(SmtpConnection $connection, array $settings): array
    {
        $greeting = $connection->read();
        if (substr($greeting, 0, 3) !== '220') { throw new RuntimeException('SMTP-Server meldet keinen 220-Gruß: '.trim($greeting)); }
        $steps = ['Server-Gruß: '.trim($greeting)];
        self::command($connection, 'EHLO '.$settings['helo'], ['250']);
        $steps[] = 'EHLO OK';
        if ($settings['encryption'] === 'tls') {
            self::command($connection, 'STARTTLS', ['220']);
            if (!$connection->startTls()) { throw new RuntimeException('SMTP STARTTLS konnte nicht aktiviert werden.'); }
            $steps[] = 'STARTTLS OK';
            self::command($connection, 'EHLO '.$settings['helo'], ['250']);
            $steps[] = 'EHLO nach STARTTLS OK';
        }
        if ($settings['username'] !== '' || $settings['password'] !== '') {
            self::command($connection, 'AUTH LOGIN', ['334']);
            self::command($connection, base64_encode($settings['username']), ['334']);
            self::command($connection, base64_encode($settings['password']), ['235']);
            $steps[] = 'SMTP AUTH OK';
        } else { $steps[] = 'Keine SMTP-Authentifizierung konfiguriert.'; }
        return $steps;
    }

    public static function connectionTest(?callable $connect = null, ?array $settings = null): array
    {
        $started = microtime(true);
        $settings ??= self::settings();
        $connection = (new self($connect, $settings))->open($settings);
        try {
            $steps = self::handshake($connection, $settings);
            self::command($connection, 'QUIT', ['221','250']);
            return ['ok'=>true, 'message'=>'SMTP-Verbindung erfolgreich geprüft.',
                'duration_ms'=>(int)round((microtime(true) - $started) * 1000), 'steps'=>$steps];
        } finally { $connection->close(); }
    }

    public static function settings(): array
    {
        return [
            'host'=>trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_smtp_host', '')),
            'port'=>(int)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_smtp_port', '587'),
            'encryption'=>trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_smtp_encryption', 'tls')),
            'username'=>trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_smtp_username', '')),
            'password'=>(string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_smtp_password', ''),
            'timeout'=>max(5, (int)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_smtp_timeout', '20')),
            'helo'=>trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_smtp_helo', 'wenzel.auxilium.at')) ?: 'localhost',
        ];
    }
}
