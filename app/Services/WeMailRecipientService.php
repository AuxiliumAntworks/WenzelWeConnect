<?php
declare(strict_types=1);
namespace App\Services;
use RuntimeException;
use Throwable;

final class WeMailRecipientService
{
    public static function graphRecipientEmails(mixed $recipients): array
    {
        $emails = [];
        foreach (is_array($recipients) ? $recipients : [] as $recipient) {
            $email = strtolower(trim((string)($recipient['emailAddress']['address'] ?? '')));
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) { $emails[$email] = $email; }
        }
        return array_values($emails);
    }

    public static function graphRecipientLabel(mixed $recipient): string
    {
        $name = trim((string)($recipient['emailAddress']['name'] ?? ''));
        $email = trim((string)($recipient['emailAddress']['address'] ?? ''));
        return $name !== '' ? $name.($email !== '' ? ' <'.$email.'>' : '') : $email;
    }

    public static function uniqueEmails(array $emails): array
    {
        $unique = [];
        foreach ($emails as $email) {
            $email = strtolower(trim($email));
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) { $unique[$email] = $email; }
        }
        return array_values($unique);
    }

    public static function composeRecipientList(string $value, string $label): array
    {
        $emails = [];
        foreach (preg_split('/[,;\r\n]+/', $value) ?: [] as $candidate) {
            $candidate = trim($candidate);
            if ($candidate === '') { continue; }
            if (!filter_var($candidate, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException($label.' enthält eine ungültige E-Mail-Adresse: '.$candidate); }
            $emails[strtolower($candidate)] = $candidate;
        }
        return array_values($emails);
    }

    public static function graphRecipientPayload(array $emails): array
    {
        return array_map(static fn(string $email): array => ['emailAddress'=>['address'=>$email]], $emails);
    }
}
