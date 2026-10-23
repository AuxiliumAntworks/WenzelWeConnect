<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use DomainException;
use PDO;

/** Reads one PDF presentation value per document; renderers use captured values only. */
final class FreightMatrixPdfSpacingService
{
    public const KEY = 'pdf_freight_matrix_large_row_padding_mm';
    public const DEFAULT_MM = 0.5;

    public static function normalize(mixed $value): float
    {
        $raw = is_scalar($value) ? str_replace(',', '.', trim((string)$value)) : '';
        $number = is_numeric($raw) ? (float)$raw : self::DEFAULT_MM;
        return is_finite($number) && $number >= 0 && $number <= 10 ? $number : self::DEFAULT_MM;
    }

    /** Same live role/permission policy as the existing PDF line settings, with atomic audit. */
    public static function saveLegacy(PDO $pdo, int $actor, array $input): void
    {
        if (!array_key_exists(self::KEY, $input)) return; // Older open forms preserve this value.
        $raw = is_scalar($input[self::KEY]) ? str_replace(',', '.', trim((string)$input[self::KEY])) : '';
        if (!is_numeric($raw) || !is_finite((float)$raw) || (float)$raw < 0 || (float)$raw > 10) {
            throw new \InvalidArgumentException('Zeilenabstand Frachtmatrix über 10 Zeilen: 0 bis 10 mm erforderlich.');
        }
        $value = rtrim(rtrim(number_format((float)$raw, 2, '.', ''), '0'), '.');
        if ($pdo->inTransaction()) throw new \LogicException('Matrix spacing requires its own atomic write');
        $pdo->beginTransaction();
        try {
            if (!\App\Auth\SysadminAccess::allows($pdo, $actor, true)) {
                $query = $pdo->prepare("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id WHERE u.id=? AND u.status='active' AND (p.code='settings.design' OR LOWER(r.code)='superadmin' OR LOWER(r.name)='superadmin') FOR UPDATE");
                $query->execute([$actor]);
                if (!$query->fetchColumn()) throw new DomainException('Keine Berechtigung für PDF-Einstellungen.');
            }
            OfferSettingStore::save($pdo, self::KEY, $value, 'number', 'PDF-Zeilenabstand Frachtmatrix über 10 Zeilen');
            $query = $pdo->prepare("INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,'design.pdf_matrix_spacing.updated','settings','pdf_matrix_spacing',?,NOW())");
            $query->execute([$actor, json_encode([self::KEY => $value], JSON_THROW_ON_ERROR)]);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    public static function forOffer(?array $offer = null): float
    {
        $pdo = Database::optionalPdo();
        if ($pdo && $offer !== null) return self::read($pdo, (int)($offer['tenant_id'] ?? 0), true);
        return self::normalize(SettingsReader::offer($pdo, self::KEY, (string)self::DEFAULT_MM));
    }

    /** The caller supplies the authorized offer tenant, including during snapshot capture. */
    public static function read(PDO $pdo, int $tenant, bool $legacy = false): float
    {
        if (TenantPdfFooterTemplateReader::active($pdo)) {
            if ($tenant < 1) throw new DomainException('PDF-Matrixmandant fehlt.');
            $query = $pdo->prepare('SELECT b.values_json base_values,p.values_json own_values FROM app_tenants t JOIN tenant_design_parameter_profiles b ON b.scope_id=0 LEFT JOIN tenant_design_parameter_profiles p ON p.scope_id=t.id WHERE t.id=?');
            $query->execute([$tenant]);
            $row = $query->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new DomainException('PDF-Matrixprofil fehlt.');
            $base = json_decode($row['base_values'], true, 512, JSON_THROW_ON_ERROR);
            $own = json_decode($row['own_values'] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($base) || !is_array($own)) throw new DomainException('Ungültiges PDF-Matrixprofil.');
            return self::normalize(array_replace($base, $own)[self::KEY] ?? self::DEFAULT_MM);
        }
        if (!$legacy) return self::DEFAULT_MM;
        $query = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=? AND is_active=1 LIMIT 1');
        $query->execute([self::KEY]);
        $value = $query->fetchColumn();
        return self::normalize($value === false ? self::DEFAULT_MM : $value);
    }

    public static function captured(array $stand): ?float
    {
        $settings = $stand['pdf_settings'] ?? null;
        if ($settings !== null && (!is_array($settings) || (int)($settings['tenant_id'] ?? 0) !== (int)($stand['tenant_id'] ?? 0))) {
            throw new DomainException('Fremder PDF-Matrixeinstellungsstand.');
        }
        if (!array_key_exists('freight_matrix_large_row_padding_mm', $settings ?? [])) return null;
        return self::normalize($settings['freight_matrix_large_row_padding_mm']);
    }
}
