<?php
declare(strict_types=1);
namespace App\Services;
use RuntimeException;
use Throwable;

final class WeMailCustomerService
{
    public static function existingLeadMap(mixed $pdo, array $rows, int $currentUserId, int $mailboxId, ?array $mailbox): array
    {
        if (!$rows) {
            return [];
        }
        $refs = [];
        foreach ($rows as $message) {
            $refs[] = \App\Services\LeadMailMessageService::sourceReference($currentUserId, $message, $mailboxId, $mailbox ? (string)$mailbox['mailbox_address'] : '');
        }
        $placeholders = [];
        $params = [':mail_source' => 'outlook_mail'];
        foreach ($refs as $index => $ref) {
            $key = ':mail_ref_'.$index;
            $placeholders[] = $key;
            $params[$key] = $ref;
        }
        if (!$placeholders) {
            return [];
        }
        $existing = [];
        $st = $pdo->prepare('SELECT id,source_reference FROM leads WHERE source=:mail_source AND source_reference IN ('.implode(',', $placeholders).')');
        $st->execute($params);
        foreach ($st->fetchAll() ?: [] as $row) {
            $existing[(string)$row['source_reference']] = (int)$row['id'];
        }
        return $existing;
    }

    public static function senderAvatarContext(mixed $pdo, string $email): array
    {
        $email = mb_strtolower(trim($email), 'UTF-8');
        $match = \App\Services\LeadMailCustomerService::matchSender($pdo, $email);
        if ((string)($match['match_type'] ?? '') === 'contact_email') {
            $contactName = trim((string)($match['contact_name'] ?? ''));
            return ['class'=>'is-contact', 'label'=>'Kontakt in WeConnect'.($contactName !== '' ? ': '.$contactName : '')];
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'users')) {
            try {
                $columns = \App\Core\DatabaseSchema::cachedColumns($pdo, 'users');
                if (isset($columns['email'])) {
                    $statusSql = isset($columns['status']) ? " AND status='active'" : '';
                    $statement = $pdo->prepare('SELECT name FROM users WHERE LOWER(TRIM(email))=:email'.$statusSql.' ORDER BY id ASC LIMIT 1');
                    $statement->execute([':email'=>$email]);
                    $userName = trim((string)($statement->fetchColumn() ?: ''));
                    if ($userName !== '') { return ['class'=>'is-contact', 'label'=>'Kontakt in WeConnect: '.$userName]; }
                }
            } catch (Throwable) {
                // Die Kunden-/Domainzuordnung bleibt auch bei älteren Benutzerschemata verfügbar.
            }
        }
        if ((int)($match['customer_id'] ?? 0) > 0) {
            $customerName = trim((string)($match['customer_name'] ?? ''));
            return ['class'=>'is-company', 'label'=>'Unternehmensdomain in WeConnect'.($customerName !== '' ? ': '.$customerName : '')];
        }
        return ['class'=>'is-unknown', 'label'=>'Absender nicht in WeConnect'];
    }
}
