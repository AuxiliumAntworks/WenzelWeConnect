<?php

namespace App\Services;

use PDO;
use Throwable;

final class UserPreferenceService
{
    public const CUSTOMER_REVENUE_ONLY = 'customers.revenue_only';

    /**
     * Zentrale Definition aller vom Benutzer selbst pflegbaren Einstellungen.
     * Neue Präferenzen werden hier ergänzt und dadurch automatisch im Profil verfügbar.
     *
     * @return array<string,array{input_name:string,type:string,default:bool,label:string,description:string,group:string,permission:?string}>
     */
    public static function definitions(): array
    {
        return [
            self::CUSTOMER_REVENUE_ONLY => [
                'input_name' => 'customers_revenue_only',
                'type' => 'boolean',
                'default' => true,
                'label' => '„Nur mit Umsatz“ standardmäßig aktivieren',
                'description' => 'Derzeit ohne Wirkung: Die Kundenübersicht verwendet wegen unvollständiger Umsatzimporte keine Umsätze. Die gespeicherte Präferenz bleibt erhalten.',
                'group' => 'Kundenübersicht',
                'permission' => 'revenue.view',
            ],
        ] + UserNotificationPreferenceService::definitions();
    }

    /** @return array<string,string> */
    public static function storedValues(PDO $pdo, int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        try {
            $stmt = $pdo->prepare('SELECT preference_key, preference_value FROM user_preferences WHERE user_id=:user_id');
            $stmt->execute([':user_id' => $userId]);
            $values = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $values[(string)$row['preference_key']] = (string)$row['preference_value'];
            }
            return $values;
        } catch (Throwable) {
            return [];
        }
    }

    /** @param array<string,string> $storedValues */
    public static function booleanValue(array $storedValues, string $key): bool
    {
        $definition = self::definitions()[$key] ?? null;
        $default = (bool)($definition['default'] ?? false);
        if (!array_key_exists($key, $storedValues)) {
            return $default;
        }

        return in_array(strtolower(trim($storedValues[$key])), ['1', 'true', 'yes', 'on'], true);
    }

    public static function boolean(PDO $pdo, int $userId, string $key): bool
    {
        return self::booleanValue(self::storedValues($pdo, $userId), $key);
    }

    /**
     * @param array<string,mixed> $input
     * @param list<string> $allowedKeys
     * @return array<string,bool>
     */
    public static function saveDefined(PDO $pdo, int $userId, array $input, array $allowedKeys): array
    {
        if ($userId <= 0) {
            throw new \InvalidArgumentException('Ungültiger Benutzer.');
        }

        $definitions = self::definitions();
        $saved = [];
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $stmt = $pdo->prepare('INSERT INTO user_preferences (user_id,preference_key,preference_value,created_at,updated_at) VALUES (:user_id,:preference_key,:preference_value,NOW(),NOW()) ON DUPLICATE KEY UPDATE preference_value=VALUES(preference_value),updated_at=NOW()');
            foreach ($allowedKeys as $key) {
                $definition = $definitions[$key] ?? null;
                if (!$definition || $definition['type'] !== 'boolean') {
                    continue;
                }
                $inputName = (string)$definition['input_name'];
                $value = isset($input[$inputName]) && is_scalar($input[$inputName]) && in_array(strtolower(trim((string)$input[$inputName])), ['1', 'true', 'yes', 'on'], true);
                $stmt->execute([
                    ':user_id' => $userId,
                    ':preference_key' => $key,
                    ':preference_value' => $value ? '1' : '0',
                ]);
                $saved[$key] = $value;
            }
            if ($ownsTransaction) {
                $pdo->commit();
            }
            return $saved;
        } catch (Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
