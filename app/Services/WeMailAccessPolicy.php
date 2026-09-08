<?php
declare(strict_types=1);
namespace App\Services;
use RuntimeException;
use Throwable;

final class WeMailAccessPolicy
{
    public static function mailWriteAccess(array $selection, ?array $mailbox): array
    {
        $connectionId = (int)($selection['connection_id'] ?? 0);
        $connection = null;
        foreach ((array)($selection['connections'] ?? []) as $candidate) {
            if ((int)($candidate['id'] ?? 0) === $connectionId) { $connection = $candidate; break; }
        }
        $shared = (string)($mailbox['mailbox_type'] ?? 'personal') === 'shared';
        $requiredScope = $shared ? 'Mail.ReadWrite.Shared' : 'Mail.ReadWrite';
        $scopes = (string)($connection['granted_scopes'] ?? '');

        return [
            'allowed'=>$connection !== null && \App\Services\M365ScopeService::has($scopes, $requiredScope),
            'connection_id'=>$connectionId,
            'email'=>trim((string)($connection['microsoft_email'] ?? '')),
            'required_scope'=>$requiredScope,
        ];
    }

    public static function isGraphAccessDenied(Throwable $exception): bool
    {
        $message = strtolower($exception->getMessage());
        return $exception->getCode() === 403
            || str_contains($message, 'access is denied')
            || str_contains($message, 'erroraccessdenied')
            || str_contains($message, 'authorization_requestdenied');
    }
}
