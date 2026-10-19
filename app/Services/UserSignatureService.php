<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use Throwable;

final class UserSignatureService
{
    public static function defaults(PDO $pdo, int $userId): array {
        $cols = DatabaseSchema::columns($pdo, 'users');
        $select = ['id'];
        foreach (['name','email','m365_display_name'] as $col) {
            if (isset($cols[$col])) { $select[] = $col; }
        }
        $stmt = $pdo->prepare('SELECT '.implode(',', $select).' FROM users WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $name = trim((string)($user['m365_display_name'] ?? '')) ?: trim((string)($user['name'] ?? ''));
        $email = trim((string)($user['email'] ?? ''));
        $website = \App\Services\SignatureTemplateService::websiteValues($pdo);
        return [
            'name' => $name,
            'position' => '',
            'email' => $email,
            'phone' => '',
            'mobile' => '',
            'office' => '',
            'company' => OfferSettingStore::get($pdo, 'signature_company_name', OfferSettingStore::get($pdo, 'offer_mail_from_name', 'Wenzel Logistics')),
            'website' => $website['website'],
            'url' => $website['url'],
            'logo_url' => OfferSettingStore::get($pdo, 'signature_logo_url', '/system/asset?key=main_logo&fallback=%2Fasset%2Fpublic-logo'),
            'extra' => '',
            'photo_url' => OfferSettingStore::get($pdo, 'signature_default_photo_url', ''),
        ];
    }

    /** Read-only consumers skip schema maintenance and need only stored field values. */
    public static function values(PDO $pdo, int $userId, bool $prepareSchema = true): array {
        if ($prepareSchema) \App\Services\UserSignatureSchemaService::ensure($pdo);
        if ($userId < 1 || !DatabaseSchema::tableExists($pdo, 'user_signature_values')) { return []; }
        $fields = $prepareSchema ? 'field_key,value_text,pending_ad_value,ad_status,ad_error_text' : 'field_key,value_text';
        $stmt = $pdo->prepare('SELECT '.$fields.' FROM user_signature_values WHERE user_id=:user_id');
        $stmt->execute([':user_id'=>$userId]);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[(string)$row['field_key']] = $row;
        }
        return $rows;
    }

    public static function effectiveValues(PDO $pdo, int $userId, bool $prepareSchema = true): array {
        $values = \App\Services\UserSignatureService::defaults($pdo, $userId);
        foreach (\App\Services\UserSignatureService::values($pdo, $userId, $prepareSchema) as $key => $row) {
            $value = (string)($row['value_text'] ?? '');
            if ($value !== '') { $values[$key] = $value; }
        }
        return $values;
    }

    public static function saveValues(PDO $pdo, int $userId, array $values, array $adRequests, int $actorId): void {
        \App\Services\UserSignatureSchemaService::ensure($pdo);
        $rules = \App\Services\SignatureFieldService::rules($pdo);
        $stmt = $pdo->prepare('INSERT INTO user_signature_values (user_id,field_key,value_text,pending_ad_value,ad_status,ad_error_text,updated_by,created_at,updated_at)
        VALUES (:user_id,:field_key,:value_text,:pending_ad_value,:ad_status,NULL,:updated_by,NOW(),NOW())
        ON DUPLICATE KEY UPDATE value_text=VALUES(value_text), pending_ad_value=VALUES(pending_ad_value), ad_status=VALUES(ad_status), ad_error_text=NULL, updated_by=VALUES(updated_by), updated_at=NOW()');
        foreach ($rules as $key => $rule) {
            if (empty($rule['editable'])) { continue; }
            $value = trim((string)($values[$key] ?? ''));
            $adRequested = !empty($adRequests[$key]) && !empty($rule['writeback']) && (string)($rule['ad_attribute'] ?? '') !== '';
            $stmt->execute([
                ':user_id'=>$userId,
                ':field_key'=>$key,
                ':value_text'=>$value,
                ':pending_ad_value'=>$adRequested ? $value : null,
                ':ad_status'=>$adRequested ? (!empty($rule['approval']) ? 'pending_approval' : 'pending_sync') : 'local',
                ':updated_by'=>$actorId ?: null,
            ]);
        }
        $plain = \App\Views\UserSignatureRenderer::plain(\App\Services\UserSignatureService::effectiveValues($pdo, $userId));
        try {
            $pdo->prepare('UPDATE users SET signature_text=:signature_text WHERE id=:id')->execute([':signature_text'=>$plain, ':id'=>$userId]);
        } catch (Throwable) {}
    }
}
