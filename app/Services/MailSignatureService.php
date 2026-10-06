<?php
declare(strict_types=1);

namespace App\Services;


final class MailSignatureService
{
    public static function html(array $offer = [], array $user = [], ?array $settings = null): string {
        $pdo=\App\Core\Database::optionalPdo();
        $tenant=$pdo?((int)($offer['tenant_id']??0)?: (TenantMailTemplateStore::explicitTenant($pdo)??TenantMailTemplateStore::forRecord($pdo,$offer))):null;
        if($pdo&&$tenant&&TenantMailConfiguration::active($pdo)&&TenantMailTemplateStore::explicitTenant($pdo)!==$tenant)return TenantMailTemplateStore::within($pdo,$tenant,fn()=>self::html($offer,$user,$settings));

        if ($tenant && empty($offer['tenant_id']) && empty($offer['id']) && empty($offer['offer_id'])) { $offer['tenant_id'] = $tenant; }

        $get = static fn(string $key, string $default): string => $settings !== null && array_key_exists($key, $settings)
            ? (string)$settings[$key] : SettingsReader::offer($pdo, $key, $default);
        $enabled = $get('offer_mail_signature_enabled', '1') === '1';
        if (!$enabled) { return ''; }
    
        $textRaw = trim((string)$get('offer_mail_signature_text', ''));
        $logoUrl = trim((string)$get('offer_mail_signature_logo_url', ''));
        $companySignatureValues = \App\Services\OfferCompanySignatureService::values(\App\Core\Database::pdo(), $offer, [], $_SERVER);
        if (trim((string)($companySignatureValues['logo_url'] ?? '')) !== '') {
            $logoUrl = trim((string)$companySignatureValues['logo_url']);
        }
        $logoUrl = MailLogoService::signatureUrl($logoUrl);
        $logoHeight = max(20, min(180, (int)$get('offer_mail_signature_logo_height', '52')));
    
        $map = $textRaw !== '' ? OfferMailTemplateDataService::values($offer, $user) : [];
        return self::render($textRaw, $logoUrl, $logoHeight,
            MailStyleService::signature($settings === null ? null : (float)$get('offer_mail_font_size_pt', '10.5')), $map);
    }

    /** Existing markup over already authorized inputs; no data reads or signature capture. */
    public static function render(string $textRaw, string $logoUrl, int $logoHeight, string $style, array $map): string
    {
        $textHtml = '';
        if ($textRaw !== '') {
            $textHtml = MailEditorService::htmlWithMap($textRaw, $map);
            if ($logoUrl !== '' && $logoUrl === ($map['{company.logo_url}'] ?? '')
                && str_contains($textHtml, 'class="w-mail-company-logo"')) { $logoUrl = ''; }
        }
    
        if ($textHtml === '' && $logoUrl === '') { return ''; }
    
        return \App\Views\MailSignatureRenderer::html($textHtml, $logoUrl, $logoHeight, $style);
    }

    public static function apply(string $html, array $offer = [], array $user = []): string {
        $signature = self::html($offer, $user);
        return self::append($html, $signature);
    }

    public static function append(string $html, string $signature): string
    {
        if ($signature === '') { return $html; }
        if (stripos($html, 'w-mail-signature') !== false) { return $html; }
        return rtrim($html) . $signature;
    }
}
