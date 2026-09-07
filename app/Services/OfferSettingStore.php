<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class OfferSettingStore
{
    public static function ensure(PDO $pdo, string $key, string $value, string $type = 'text', string $label = '', string $description = ''): void {
        if (!DatabaseSchema::tableExists($pdo, 'offer_settings')) { return; }
        $cols = DatabaseSchema::columns($pdo, 'offer_settings');
        if (!isset($cols['setting_key']) || !isset($cols['setting_value'])) { return; }

        $data = [
            'setting_key' => $key,
            'setting_value' => $value,
            'setting_type' => $type,
            'label' => $label,
            'description' => $description,
            'is_active' => 1,
        ];
        $insertCols = [];
        $placeholders = [];
        $params = [];
        foreach ($data as $column => $val) {
            if (isset($cols[$column])) {
                $insertCols[] = '`' . $column . '`';
                $placeholders[] = ':' . $column;
                $params[':' . $column] = $val;
            }
        }
        foreach (['created_at','updated_at'] as $ts) {
            if (isset($cols[$ts])) { $insertCols[] = '`' . $ts . '`'; $placeholders[] = 'NOW()'; }
        }
        if (!$insertCols) { return; }
        $updates = [];
        foreach (['setting_type','label','description','is_active','updated_at'] as $column) {
            if (isset($cols[$column])) {
                $updates[] = '`' . $column . '`=' . ($column === 'updated_at' ? 'NOW()' : 'VALUES(`' . $column . '`)');
            }
        }
        if (!$updates && isset($cols['setting_value'])) { $updates[] = '`setting_value`=`setting_value`'; }
        $sql = 'INSERT INTO offer_settings (' . implode(',', $insertCols) . ') VALUES (' . implode(',', $placeholders) . ') ON DUPLICATE KEY UPDATE ' . implode(',', $updates);
        $pdo->prepare($sql)->execute($params);
    }

    public static function get(PDO $pdo, string $key, string $default = ''): string {
        try {
            $stmt = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=:k AND is_active=1 LIMIT 1');
            $stmt->execute([':k'=>$key]);
            $v = $stmt->fetchColumn();
            return $v !== false && $v !== null && $v !== '' ? (string)$v : $default;
        } catch (Throwable) {
            return $default;
        }
    }
}
