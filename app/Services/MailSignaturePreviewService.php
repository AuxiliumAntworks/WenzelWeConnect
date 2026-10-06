<?php
declare(strict_types=1);
namespace App\Services;

use InvalidArgumentException;
use PDO;

/** Read-only rendering of the five signature fields; never saves or sends mail. */
final class MailSignaturePreviewService
{
    public const FIELDS = [
        'offer_mail_signature_enabled', 'offer_mail_signature_text',
        'offer_mail_signature_logo_url', 'offer_mail_signature_logo_height',
        'offer_mail_font_size_pt',
    ];

    public static function values(array $input, ?array $base = null): array
    {
        $sources = $input['sources'] ?? [];
        if (!is_array($sources)) throw new InvalidArgumentException('Ungültige Einstellungsquelle.');
        $values = [];
        foreach (self::FIELDS as $key) {
            $source = $base === null ? 'own' : ($sources[$key] ?? null);
            if (!in_array($source, ['own', 'base'], true)) throw new InvalidArgumentException('Einstellungsquelle fehlt.');
            $value = $source === 'base' ? ($base[$key] ?? TenantMailConfiguration::DEFAULTS[$key]) : ($input[$key] ?? null);
            if (!is_string($value) || strlen($value) > 1000000 || !mb_check_encoding($value, 'UTF-8')) {
                throw new InvalidArgumentException('Ungültiger Signaturwert.');
            }
            $values[$key] = $value;
        }
        if (!in_array($values['offer_mail_signature_enabled'], ['0', '1'], true)) throw new InvalidArgumentException('Ungültiger Signaturstatus.');
        $values['offer_mail_signature_logo_height'] = (string)max(20, min(180, (int)$values['offer_mail_signature_logo_height']));
        $raw = str_replace(',', '.', $values['offer_mail_font_size_pt']);
        $values['offer_mail_font_size_pt'] = number_format(max(8, min(14, is_numeric($raw) ? (float)$raw : 10.5)), 1, '.', '');
        return $values;
    }

    public static function html(PDO $pdo, ?int $tenant, array $values, array $user): string
    {
        if ($tenant === 0) return TenantMailSettingsActions::basePreview($values + TenantMailConfiguration::DEFAULTS)[1];
        $render = static fn(): string => MailSignatureService::html($tenant === null ? [] : ['tenant_id'=>$tenant], $user, $values);
        return $tenant === null ? $render() : TenantMailTemplateStore::within($pdo, $tenant, $render);
    }
}
