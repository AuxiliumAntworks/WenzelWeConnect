<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use App\Tenancy\TenantCustomerDefaults;
use DomainException;
use PDO;

/** Dimensions only. Existing asset ownership and PDF authorization remain with the callers. */
final class OfferCustomerLogoService
{
    public const WIDTH_KEY = 'pdf_customer_logo_max_width_mm';
    public const HEIGHT_KEY = 'pdf_customer_logo_max_height_mm';

    public static function limits(array $values = []): array
    {
        $result = [];
        foreach (['width' => [self::WIDTH_KEY, 60.0, 100.0], 'height' => [self::HEIGHT_KEY, 18.0, 60.0]] as $axis => [$key, $default, $max]) {
            $raw = $values[$key] ?? $default;
            $raw = is_scalar($raw) ? str_replace(',', '.', (string)$raw) : '';
            $number = is_numeric($raw) ? (float)$raw : $default;
            $result[$axis] = is_finite($number) && $number >= 1.0 && $number <= $max ? $number : $default;
        }
        return $result;
    }

    public static function forOffer(array $offer): array
    {
        $pdo = Database::optionalPdo();
        if (!$pdo) return self::limits();
        if (TenantPdfFooterTemplateReader::active($pdo)) {
            $tenant = (int)($offer['tenant_id'] ?? 0);
            if ($tenant < 1) $tenant = (new TenantCustomerDefaults($pdo))->currentTenant();
            return self::read($pdo, $tenant);
        }
        return self::read($pdo, 0, true);
    }

    /** Called inside the PDF snapshot transaction, or by the authorized legacy offer path. */
    public static function read(PDO $pdo, int $tenant, bool $legacy = false): array
    {
        if (TenantPdfFooterTemplateReader::active($pdo)) {
            $query = $pdo->prepare('SELECT b.values_json base_values,p.values_json own_values FROM app_tenants t JOIN tenant_design_parameter_profiles b ON b.scope_id=0 LEFT JOIN tenant_design_parameter_profiles p ON p.scope_id=t.id WHERE t.id=?');
            $query->execute([$tenant]);
            $row = $query->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new DomainException('PDF-Logoprofil fehlt.');
            $base = json_decode($row['base_values'], true, 512, JSON_THROW_ON_ERROR);
            $own = json_decode($row['own_values'] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($base) || !is_array($own)) throw new DomainException('Ungültiges PDF-Logoprofil.');
            return self::limits(array_replace($base, $own));
        }
        if (!$legacy) return self::limits();
        // No request cache: a repeated snapshot must see changes to the two settings.
        $query = $pdo->prepare('SELECT setting_key,setting_value FROM offer_settings WHERE is_active=1 AND setting_key IN (?,?)');
        $query->execute([self::WIDTH_KEY, self::HEIGHT_KEY]);
        return self::limits($query->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    public static function captured(array $stand): array
    {
        $settings = $stand['pdf_settings'] ?? null;
        if ($settings !== null && (!is_array($settings) || (int)($settings['tenant_id'] ?? 0) !== (int)($stand['tenant_id'] ?? 0))) {
            throw new DomainException('Fremder PDF-Logostand.');
        }
        $limits = $settings['customer_logo_limits'] ?? null;
        if ($limits === null) return self::limits(); // Compatible with earlier captured documents.
        if (!is_array($limits) || !isset($limits['width'], $limits['height'])) throw new DomainException('Ungültige PDF-Logomaße.');
        return self::limits([self::WIDTH_KEY => $limits['width'], self::HEIGHT_KEY => $limits['height']]);
    }

    public static function imageStyle(array $limits): string
    {
        $limits = self::limits([self::WIDTH_KEY => $limits['width'] ?? null, self::HEIGHT_KEY => $limits['height'] ?? null]);
        return 'width:auto;height:auto;max-width:'.number_format($limits['width'], 2, '.', '').'mm;max-height:'.number_format($limits['height'], 2, '.', '').'mm;';
    }
}
