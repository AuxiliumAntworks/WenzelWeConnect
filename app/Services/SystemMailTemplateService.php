<?php
declare(strict_types=1);

namespace App\Services;


final class SystemMailTemplateService
{
    public static function plainToHtml(string $body): string
    {
        return \App\Views\SystemMailRenderer::plainToHtml($body, MailStyleService::base('1.65'));
    }

    public static function logoUrl(): string {
        $configured = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'system_mail_template_logo_url', ''));
        if ($configured !== '' && !str_contains($configured, '<') && !str_contains($configured, '>')) { return $configured; }
        $pdo=\App\Core\Database::optionalPdo();
        // Nutzerauftrag 09.11.2026: without an explicit URL the dark mail bar uses the tenant's „Logo für Mail – dunkler Balken“.
        $darkBar=$pdo?TenantMailLogoService::darkBarUrl($pdo,TenantMailConfiguration::tenant($pdo)):'';
        if($darkBar!=='')return $darkBar;
        if($pdo&&TenantMailConfiguration::active($pdo)&&TenantMailConfiguration::tenant($pdo)!==(int)TenantMailConfiguration::binding($pdo)['legacy_tenant_id'])return '';
        return \App\Services\PublicRequestMailService::customerLogoUrl();
    }

    public static function primary(): string {
        $primary = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'system_mail_template_primary', ''));
        if ($primary === '') { $primary = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'public_request_customer_mail_primary', '#82BC21')); }
        return preg_match('/^#[0-9a-fA-F]{6}$/', $primary) ? $primary : '#82BC21';
    }

    public static function html(string $subject, string $bodyHtml, string $eyebrowOverride = '', ?array $heading = null, ?array $footerOverride = null): string
    {
        $primary = \App\Services\SystemMailTemplateService::primary();
        $logoUrl = \App\Services\SystemMailTemplateService::logoUrl();
        $logoHeight = max(28, min(140, (int)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'system_mail_template_logo_height', \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'public_request_customer_mail_logo_height', '64'))));
        $hideEyebrow = trim($eyebrowOverride) === '__WENZEL_NO_BADGE__';
        $eyebrow = $hideEyebrow ? '' : (trim($eyebrowOverride) !== '' ? trim($eyebrowOverride) : trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'system_mail_template_eyebrow', 'WENZEL WeConnect')));
        $footer = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'system_mail_template_footer', 'wenzel-logistics.com'));
        $baseStyle = MailStyleService::base('1.65');
        $pdo=\App\Core\Database::optionalPdo();
        $brandName='Wenzel Logistics';
        if($pdo&&TenantMailConfiguration::active($pdo)){
            $tenant=TenantMailConfiguration::tenant($pdo);
            $company=MailCompanyVariableService::values($pdo,[],$tenant);
            $footer=MailEditorService::applyMap($footer,$company);
            if($tenant!==(int)TenantMailConfiguration::binding($pdo)['legacy_tenant_id'])$brandName=trim((string)($company['{company.name}']??''))?:'WeConnect';
        }
        $footerHtml = MailEditorService::html($footer);
        if ($footerOverride !== null) { $footer = $footerOverride['html']; $footerHtml = $footerOverride['html']; }
        return \App\Views\SystemMailRenderer::html($subject, $bodyHtml, compact('primary', 'logoUrl', 'logoHeight', 'eyebrow', 'footer', 'footerHtml', 'baseStyle', 'heading', 'brandName'));
    }

    public static function prepare(string $subject, string $body, bool $html, ?array $heading = null): array {
        $footer = MailFooterService::extract($body);
        if (\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'system_mail_template_enabled', '1') !== '1') {
            if ($footer !== null) $body = \App\Views\MailFooterRenderer::appendToBody($body, $footer, $html);
            return [$body, $html];
        }
        $eyebrow = \App\Services\MailBadgeService::extract($body);
        if (str_contains($body, '<html') || str_contains($body, 'max-width:760px;width:100%;background:#ffffff;border:1px solid #dfe5ec;border-radius:18px')) {
            return [$body, true];
        }
        $bodyHtml = $html || $body !== strip_tags($body) ? $body : \App\Views\SystemMailRenderer::plainToHtml($body, MailStyleService::base('1.65'));
        return [self::html($subject, $bodyHtml, $eyebrow, $heading, $footer), true];
    }
}
