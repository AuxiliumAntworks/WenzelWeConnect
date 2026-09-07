<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class SignatureM365ProfileService
{
    public static function values(array $profile): array {
        $businessPhones = $profile['businessPhones'] ?? [];
        $phone = '';
        if (is_array($businessPhones)) {
            foreach ($businessPhones as $candidate) {
                $candidate = trim((string)$candidate);
                if ($candidate !== '') { $phone = $candidate; break; }
            }
        } else {
            $phone = trim((string)$businessPhones);
        }
        return [
            'name' => trim((string)($profile['displayName'] ?? '')),
            'position' => trim((string)($profile['jobTitle'] ?? '')),
            'email' => trim((string)($profile['mail'] ?? $profile['userPrincipalName'] ?? '')),
            'phone' => $phone,
            'mobile' => trim((string)($profile['mobilePhone'] ?? '')),
            'office' => trim((string)($profile['officeLocation'] ?? '')),
            'company' => trim((string)($profile['companyName'] ?? '')),
        ];
    }

    public static function import(PDO $pdo, int $userId, array $profile, int $actorId): int {
        \App\Services\UserSignatureSchemaService::ensure($pdo);
        $rules = \App\Services\SignatureFieldService::rules($pdo);
        $values = \App\Services\SignatureM365ProfileService::values($profile);
        $stmt = $pdo->prepare('INSERT INTO user_signature_values (user_id,field_key,value_text,pending_ad_value,ad_status,ad_error_text,updated_by,created_at,updated_at)
        VALUES (:user_id,:field_key,:value_text,NULL,:ad_status,NULL,:updated_by,NOW(),NOW())
        ON DUPLICATE KEY UPDATE value_text=VALUES(value_text), ad_status=VALUES(ad_status), ad_error_text=NULL, updated_by=VALUES(updated_by), updated_at=NOW()');
        $count = 0;
        foreach ($values as $key => $value) {
            if ($value === '') { continue; }
            $rule = $rules[$key] ?? null;
            if (!$rule || (string)($rule['source'] ?? '') !== 'ad') { continue; }
            $stmt->execute([
                ':user_id'=>$userId,
                ':field_key'=>$key,
                ':value_text'=>$value,
                ':ad_status'=>'ad_imported',
                ':updated_by'=>$actorId ?: null,
            ]);
            $count++;
        }
        $plain = \App\Views\UserSignatureRenderer::plain(\App\Services\UserSignatureService::effectiveValues($pdo, $userId));
        try {
            $pdo->prepare('UPDATE users SET signature_text=:signature_text WHERE id=:id')->execute([':signature_text'=>$plain, ':id'=>$userId]);
        } catch (Throwable) {}
        return $count;
    }
}
