<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class SignatureTemplateService
{
    public static function templateHtml(PDO $pdo): string {
        return \App\Views\UserSignatureRenderer::normalizeTemplateHtml(OfferSettingStore::get($pdo, 'signature_template_html', \App\Views\UserSignatureRenderer::defaultHtml()));
    }

    public static function saveTemplateHtml(PDO $pdo, string $html): void {
        $html = trim($html);
        if ($html === '') { $html = \App\Views\UserSignatureRenderer::defaultHtml(); }
        \App\Services\OfferSettingStore::save($pdo, 'signature_template_html', \App\Views\UserSignatureRenderer::normalizeTemplateHtml($html), 'text', 'Signatur HTML-Template', 'Outlook-kompatibles HTML-Template mit Platzhaltern.');
    }

    public static function renderHtml(PDO $pdo, array $values, ?string $template = null): string {
        $template = $template ?? \App\Services\SignatureTemplateService::templateHtml($pdo);
        $website = \App\Services\SignatureTemplateService::websiteValues($pdo, (string)($values['url'] ?? $values['website'] ?? ''));
        $values['website'] = $website['website'];
        $values['url'] = $website['url'];
        $values['logo_url'] = MailLogoService::signatureUrl((string)($values['logo_url'] ?? ''));
        return \App\Views\UserSignatureRenderer::html($values, $template);
    }

    public static function websiteValues(PDO $pdo, string $configured = ''): array {
        $configured = trim($configured !== '' ? $configured : (string)OfferSettingStore::get($pdo, 'signature_website_url', 'https://wenzel-logistics.com'));
        if (!preg_match('~^https?://~i', $configured)) { $configured = 'https://'.ltrim($configured, '/'); }
        $parts = parse_url($configured);
        $host = strtolower(trim((string)($parts['host'] ?? '')));
        $host = preg_replace('/^www\./i', '', $host) ?? $host;
        if ($host === '' || !filter_var('https://'.$host, FILTER_VALIDATE_URL)) { $host = 'wenzel-logistics.com'; }
        $path = (string)($parts['path'] ?? '');
        $path = $path === '/' ? '' : '/'.ltrim($path, '/');
        $query = isset($parts['query']) && (string)$parts['query'] !== '' ? '?'.(string)$parts['query'] : '';
        return ['website'=>$host, 'url'=>'https://'.$host.$path.$query];
    }
}
