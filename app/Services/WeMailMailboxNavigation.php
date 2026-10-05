<?php
declare(strict_types=1);

namespace App\Services;

final class WeMailMailboxNavigation
{
    /** Uses only the current user's mailboxes supplied by M365SelectionService. */
    public static function choices(array $selection): array
    {
        $choices = [];
        foreach ((array)($selection['mailboxes'] ?? []) as $mailbox) {
            if (!M365MailboxService::canRead($mailbox)) {
                continue;
            }
            $id = (int)($mailbox['id'] ?? 0);
            $connectionId = (int)($mailbox['connection_id'] ?? 0);
            if ($id < 1 || $connectionId < 1) {
                continue;
            }
            $address = trim((string)($mailbox['mailbox_address'] ?? ''));
            $name = trim((string)($mailbox['display_name'] ?? '')) ?: $address;
            $kind = ($mailbox['mailbox_type'] ?? 'personal') === 'shared' ? 'Shared Mailbox' : 'Persönlich';
            $label = $name.' · '.$address.' · '.$kind;
            $account = trim((string)($mailbox['connection_email'] ?? ''));
            if ($account !== '' && $account !== $address) {
                $label .= ' · Konto '.$account;
            }
            $choices[] = [
                'url' => '/mail?'.http_build_query(['connection_id'=>$connectionId, 'mailbox_id'=>$id, 'folder_id'=>'inbox']),
                'label' => $label,
                'selected' => $id === (int)($selection['mailbox_id'] ?? 0) && $connectionId === (int)($selection['connection_id'] ?? 0),
            ];
        }
        return $choices;
    }
}
