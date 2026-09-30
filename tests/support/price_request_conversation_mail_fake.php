<?php
declare(strict_types=1);
namespace App\Services;

// Never load the real mail transport in conversation tests.
final class M365SenderService
{
    public static bool $fail = false;
    public static function context(\PDO $pdo, int $userId, int $mailboxId, array $user): array {
        if (self::$fail) throw new \RuntimeException('Sender unavailable');
        $email=$userId===1?'office@example.test':'dispatch@example.test';
        return [$email, 'WeConnect Test', $email, ['id'=>$userId,'mailbox_address'=>$email]];
    }
}
final class MailDeliveryService
{
    public static array $sent = [];
    public static array $fail = [];
    public static bool $throw = false;
    public static function text(string $to, string $subject, string $body, string $fromEmail, string $fromName,
        string $replyTo, string $cc = '', string $bcc = '', bool $html = false, ?array $m365Sender = null): bool
    {
        self::$sent[] = compact('to', 'subject', 'body', 'fromEmail', 'fromName', 'replyTo', 'cc', 'bcc', 'html', 'm365Sender');
        if (in_array($to, self::$fail, true)) {
            if (self::$throw) throw new \RuntimeException('Test transport failure');
            return false;
        }
        return true;
    }
}
