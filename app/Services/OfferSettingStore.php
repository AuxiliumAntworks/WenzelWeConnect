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

    public static function get(PDO $pdo, string $key, string $default = '', ?int $tenant = null): string {
        if (\App\Tenancy\TenantDesignParameterContext::contains($key)) return \App\Tenancy\TenantDesignParameterContext::value($key,$default);
        if ($pdo && TenantMailConfiguration::contains($key) && TenantMailConfiguration::active($pdo)) return TenantMailConfiguration::read($pdo,$key,$default,$tenant);
        if ($pdo && TenantMailTemplateStore::contains($key) && TenantMailTemplateStore::active($pdo)) { return TenantMailTemplateStore::read($pdo, $key, $default, $tenant); }
        try {
            $stmt = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=:k AND is_active=1 LIMIT 1');
            $stmt->execute([':k'=>$key]);
            $v = $stmt->fetchColumn();
            return $v !== false && $v !== null && $v !== '' ? (string)$v : $default;
        } catch (Throwable) {
            return $default;
        }
    }
    public static function normalizeType(string $type): string {
    $type = strtolower(trim($type));
    // Bestehende Installationen haben offer_settings.setting_type oft noch als ENUM('text','number','bool','json').
    // Deshalb niemals UI-Typen wie email/select/password/textarea/boolean direkt speichern.
    if ($type === 'boolean') { return 'bool'; }
    if (in_array($type, ['text','number','bool','json'], true)) { return $type; }
    return 'text';
}

    public static function save(PDO $pdo, string $key, string $value, string $type = 'text', string $label = '', string $description = ''): void {
    if (!DatabaseSchema::tableExists($pdo, 'offer_settings')) { return; }
    $stmt = $pdo->prepare('INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
        VALUES (:k,:v,:t,:l,:d,1,NOW(),NOW())
        ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), setting_type=VALUES(setting_type), label=VALUES(label), description=VALUES(description), updated_at=NOW()');
    $stmt->execute([':k'=>$key, ':v'=>$value, ':t'=>self::normalizeType($type), ':l'=>($label ?: $key), ':d'=>$description]);
}

}
