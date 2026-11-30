<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/** Stores identifiers and changed field names only; never values or request data. */
final class CompactChangeLog
{
    public static function fieldNames(array $fields): array
    {
        $names = [];
        foreach ($fields as $field) {
            if (is_string($field) && preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,63}$/D', $field)) {
                $names[$field] = true;
            }
        }
        return array_keys($names);
    }

    public static function write(PDO $pdo, string $entityType, string $entityId, ?int $userId, string $eventType, array $meta, array $fields): void
    {
        // Nutzerentscheidung 28.11.2026 (GM-5, Migration 568): Einträge tragen den Arbeitsmandanten; ohne Kontext NULL.
        $tenant = DatabaseSchema::cachedHasColumn($pdo, 'change_logs', 'tenant_id');
        $statement = $pdo->prepare('INSERT INTO change_logs
            (user_id,event_type,entity_type,entity_id,table_name,record_id,changed_fields,'.($tenant ? 'tenant_id,' : '').'created_at)
            VALUES (:uid,:event,:entity,:id,:table_name,:record_id,:fields,'.($tenant ? ':tenant,' : '').'NOW())');
        // NULL also in the Grundmandant-Kontext „Verwaltung“ (ZM-2a).
        $values = $tenant ? [':tenant' => \App\Tenancy\TenantRequestContext::tenantId()] : [];
        $statement->execute($values + [
            ':uid' => $userId,
            ':event' => $eventType,
            ':entity' => $entityType,
            ':id' => $entityId,
            ':table_name' => $meta['table_name'] ?? null,
            ':record_id' => $meta['record_id'] ?? null,
            ':fields' => json_encode(self::fieldNames($fields), JSON_THROW_ON_ERROR),
        ]);
    }

    /** Supports historical field maps and new lists without exposing old values. */
    public static function decodeFields(?string $json): array
    {
        $decoded = json_decode($json ?? '', true);
        if (!is_array($decoded)) { return []; }
        return self::fieldNames(array_is_list($decoded) ? $decoded : array_keys($decoded));
    }
}
