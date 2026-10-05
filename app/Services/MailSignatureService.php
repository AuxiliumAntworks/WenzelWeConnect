<?php
declare(strict_types=1);

namespace App\Services;


final class MailSignatureService
{
    public static function html(array $offer = [], array $user = []): string {
        $pdo=\App\Core\Database::optionalPdo();
        $tenant=$pdo?((int)($offer['tenant_id']??0)?: (TenantMailTemplateStore::explicitTenant($pdo)??TenantMailTemplateStore::forRecord($pdo,$offer))):null;
        if($pdo&&$tenant&&TenantMailConfiguration::active($pdo)&&TenantMailTemplateStore::explicitTenant($pdo)!==$tenant)return TenantMailTemplateStore::within($pdo,$tenant,fn()=>self::html($offer,$user));

        $enabled = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_signature_enabled', '1') === '1';
        if (!$enabled) { return ''; }
    
        $textRaw = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_signature_text', ''));
        $logoUrl = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_signature_logo_url', ''));
        $companySignatureValues = \App\Services\OfferCompanySignatureService::values(\App\Core\Database::pdo(), $offer, [], $_SERVER);
        if (trim((string)($companySignatureValues['logo_url'] ?? '')) !== '') {
            $logoUrl = trim((string)$companySignatureValues['logo_url']);
        }
        $logoUrl = MailLogoService::signatureUrl($logoUrl);
        $logoHeight = max(20, min(180, (int)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_signature_logo_height', '52')));
    
        $textHtml = '';
        if ($textRaw !== '') {
            $textRaw = MailEditorService::applyMap($textRaw, \App\Services\OfferMailTemplateDataService::values($offer, $user));
            $textHtml = \App\Services\MailEditorService::html($textRaw);
        }
    
        if ($textHtml === '' && $logoUrl === '') { return ''; }
    
        return \App\Views\MailSignatureRenderer::html($textHtml, $logoUrl, $logoHeight, MailStyleService::signature());
    }

    public static function apply(string $html, array $offer = [], array $user = []): string {
        $signature = self::html($offer, $user);
        if ($signature === '') { return $html; }
        if (stripos($html, 'w-mail-signature') !== false) { return $html; }
        return rtrim($html) . $signature;
    }
}
