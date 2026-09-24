<?php
declare(strict_types=1);

namespace App\Services;

/** Personal Outlook status shared by the initial list and live search. */
final class CustomerContactSyncStatusService
{
    public static function forContact(array $contact, array $context): array
    {
        $badge = static fn(string $state, string $label, string $class = ''): array => [
            'state' => $state, 'label' => $label, 'class' => $class,
        ];
        if (!$context) {
            return $badge('unknown', 'Outlook: Status unbekannt');
        }
        if (empty($context['is_field_sales']) || !in_array((int)($contact['customer_id'] ?? 0), array_map('intval', $context['eligible_customer_ids'] ?? []), true)) {
            return $badge('not_eligible', 'Outlook: Nicht zugeordnet');
        }
        $row = $context['statuses'][(int)($contact['id'] ?? 0)] ?? [];
        $queue = (string)($row['queue_status'] ?? '');
        if (in_array($queue, ['queued', 'running'], true)) {
            return $badge('pending', 'Outlook: Ausstehend', 'uk-label-warning');
        }
        if ($queue === 'failed' || ($row['last_status'] ?? '') === 'error') {
            return $badge('error', 'Outlook: Fehler', 'uk-label-danger');
        }
        if (empty($context['available']) || $queue === 'skipped' || ($row['last_status'] ?? '') !== 'synced' || empty($row['synced_at'])) {
            return $badge('not_synced', 'Outlook: Nicht synchronisiert');
        }
        if ((string)($contact['updated_at'] ?? '') > (string)$row['synced_at']) {
            return $badge('pending', 'Outlook: Änderungen ausstehend', 'uk-label-warning');
        }
        return $badge('synced', 'Outlook: Synchronisiert', 'uk-label-success');
    }
}
