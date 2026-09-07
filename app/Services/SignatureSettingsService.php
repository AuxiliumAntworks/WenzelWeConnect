<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;
use App\Core\Audit;
final class SignatureSettingsService
{
    public static function save(PDO $pdo, array $input, ?int $actorId): array
    {
            if ((string)($input['action'] ?? '') === 'ad_status') {
                $id = max(0, (int)($input['id'] ?? 0));
                $status = (string)($input['status'] ?? 'local');
                if ($id > 0 && in_array($status, ['pending_sync','local','synced','failed'], true)) {
                    $rowStmt = $pdo->prepare('SELECT * FROM user_signature_values WHERE id=:id LIMIT 1');
                    $rowStmt->execute([':id'=>$id]);
                    $row = $rowStmt->fetch() ?: null;
                    if ($row && $status === 'pending_sync') {
                        try {
                            $rules = \App\Services\SignatureFieldService::rules($pdo);
                            $fieldKey = (string)($row['field_key'] ?? '');
                            $rule = is_array($rules[$fieldKey] ?? null) ? $rules[$fieldKey] : [];
                            $value = trim((string)($row['pending_ad_value'] ?? ''));
                            if ($value === '') { $value = trim((string)($row['value_text'] ?? '')); }
                            $result = \App\Services\SignatureAdWritebackService::write($pdo, (int)$row['user_id'], $fieldKey, $value, $rule);
                            $stmt = $pdo->prepare('UPDATE user_signature_values SET pending_ad_value=NULL, ad_status="synced", ad_error_text=NULL, updated_by=:updated_by, updated_at=NOW() WHERE id=:id');
                            $stmt->execute([':updated_by'=>$actorId, ':id'=>$id]);
                            Audit::log('signature.ad_writeback.synced', $actorId, 'user_signature_values', (string)$id, $result);
                            return ['query'=>['ad_synced'=>1], 'anchor'=>'ad-writeback'];
                        } catch (Throwable $e) {
                            $stmt = $pdo->prepare('UPDATE user_signature_values SET ad_status="failed", ad_error_text=:error, updated_by=:updated_by, updated_at=NOW() WHERE id=:id');
                            $stmt->execute([':error'=>mb_substr($e->getMessage(), 0, 2000), ':updated_by'=>$actorId, ':id'=>$id]);
                            Audit::log('signature.ad_writeback.failed', $actorId, 'user_signature_values', (string)$id, ['error'=>$e->getMessage()]);
                            return ['query'=>['ad_sync_error'=>$e->getMessage()], 'anchor'=>'ad-writeback'];
                        }
                    }
                    $stmt = $pdo->prepare('UPDATE user_signature_values SET pending_ad_value=NULL, ad_status=:status, ad_error_text=NULL, updated_by=:updated_by, updated_at=NOW() WHERE id=:id');
                    $stmt->execute([':status'=>$status, ':updated_by'=>$actorId, ':id'=>$id]);
                    Audit::log('signature.ad_status.updated', $actorId, 'user_signature_values', (string)$id, ['status'=>$status]);
                }
                return ['query'=>['saved'=>1], 'anchor'=>'ad-writeback'];
            }
            \App\Services\SignatureTemplateService::saveTemplateHtml($pdo, (string)($input['template_html'] ?? ''));
            \App\Services\OfferSettingStore::save($pdo, 'signature_company_name', trim((string)($input['company_name'] ?? '')), 'text', 'Signatur Firma', 'Standardwert fuer Signaturen.');
            \App\Services\OfferSettingStore::save($pdo, 'signature_website_url', trim((string)($input['website_url'] ?? '')), 'text', 'Signatur Website', 'Standardwert fuer Signaturen.');
            $logoChoice = trim((string)($input['logo_choice'] ?? ''));
            $logoCustom = trim((string)($input['logo_url_custom'] ?? ''));
            $logoOptions = \App\Services\SignatureFieldService::logoOptions($pdo);
            $logoUrl = $logoChoice === '__custom__' ? $logoCustom : (array_key_exists($logoChoice, $logoOptions) ? $logoChoice : '');
            \App\Services\OfferSettingStore::save($pdo, 'signature_logo_url', trim($logoUrl), 'text', 'Signatur Logo', 'Oeffentliche Logo-URL fuer Outlook-Signaturen.');
            \App\Services\OfferSettingStore::save($pdo, 'signature_default_photo_url', trim((string)($input['default_photo_url'] ?? '')), 'text', 'Signatur Standardbild', 'Oeffentliche HTTPS-Bild-URL.');
            \App\Services\SignatureFieldService::saveRules($pdo, is_array($input['fields'] ?? null) ? $input['fields'] : []);
            Audit::log('signature.settings.updated', $actorId, 'offer_settings', 'signature');
            return ['query'=>['saved'=>1], 'anchor'=>''];
    }
    public static function pending(PDO $pdo): array
    {
        try {
            $stmt = $pdo->query("SELECT v.id,v.user_id,v.field_key,v.value_text,v.pending_ad_value,v.ad_status,v.ad_error_text,u.name,u.email FROM user_signature_values v LEFT JOIN users u ON u.id=v.user_id WHERE v.ad_status IN ('pending_approval','pending_sync','failed') ORDER BY v.updated_at DESC LIMIT 100");
            return $stmt ? ($stmt->fetchAll() ?: []) : [];
        } catch (Throwable) { return []; }
    }
}
