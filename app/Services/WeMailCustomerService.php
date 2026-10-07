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
        $mailContext=null;
        if(\App\Tenancy\LeadTenantMode::enabled()) {
            try{$mailContext=LeadMailTenantContext::resolve($pdo,$currentUserId,(int)($mailbox['connection_id']??0),$mailboxId);}catch(Throwable){return [];}
        }
        $refs = []; $originalRefs=[];
        foreach ($rows as $message) {
            $refs[] = \App\Services\LeadMailMessageService::sourceReference($currentUserId, $message, $mailboxId, $mailbox ? (string)$mailbox['mailbox_address'] : '');
        }
        if($mailContext) {foreach($refs as $ref)$originalRefs[$mailContext->reference($ref)]=$ref;$refs=array_merge($refs,array_keys($originalRefs));}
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
        $filter=$mailContext?->access->filter(false,true)??['where'=>'1=1','params'=>[]];
        $params+=$filter['params'];
        $st = $pdo->prepare('SELECT l.id,l.source_reference FROM leads l WHERE l.source=:mail_source AND l.source_reference IN ('.implode(',', $placeholders).') AND '.$filter['where']);
        $st->execute($params);
        foreach ($st->fetchAll() ?: [] as $row) {
            $existing[$originalRefs[(string)$row['source_reference']]??(string)$row['source_reference']] = (int)$row['id'];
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
