<?php
declare(strict_types=1);

namespace App\Views;

final class OfferDestinationRenderer
{
    public static function iconAssetKey(string $role): string {
        return $role === 'pickup' ? 'pdf_destination_pickup_icon_asset' : 'pdf_destination_delivery_icon_asset';
    }

    public static function iconFallbackGlyph(string $role = ''): string {
        return $role === 'pickup' ? '↗' : ($role === 'delivery' ? '↘' : '•');
    }

    public static function iconPath(string $role): ?string {
        static $cache = [];
        $key = self::iconAssetKey($role);
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        return $cache[$key] = branding_asset_path($key);
    }

    public static function pdfIconHtml(string $role, int $size = 15): string {
        $size = max(8, min(28, $size));
        $path = self::iconPath($role);
        if ($path && is_file($path)) {
            $safe = htmlspecialchars($path, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            return '<img src="'.$safe.'" style="width:'.$size.'pt;height:'.$size.'pt;object-fit:contain;display:block;border:0;" alt="">';
        }

        $glyph = self::iconFallbackGlyph($role);
        return '<span style="font-family:DejaVu Sans,Arial,sans-serif;font-weight:bold;font-style:normal;font-size:'.$size.'pt;line-height:1;color:#111429;display:inline-block;vertical-align:top;">'.htmlspecialchars($glyph, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</span>';
    }

    public static function yesNo(bool $value): string {
        return $value ? 'Ja' : 'Nein';
    }

    public static function countryLabel(?string $code): string {
        $code = strtoupper(trim((string)$code));
        if ($code === '') { return ''; }

        $label = is_callable([\App\Services\CountryCatalogService::class, 'name']) ? trim((string)\App\Services\CountryCatalogService::name(\App\Core\Database::pdo(), $code)) : $code;
        if ($label !== '') {
            // \App\Services\CountryCatalogService::name(\App\Core\Database::pdo()) liefert für Selects oft "Österreich (AT)".
            // In der Ausgabe soll das Land ausgeschrieben erscheinen, ohne reines Kürzel.
            $label = trim((string)preg_replace('/\s*\([A-Z]{2}\)\s*$/', '', $label));
        }

        $fallback = [
            'AT' => 'Österreich', 'DE' => 'Deutschland', 'CH' => 'Schweiz', 'IT' => 'Italien',
            'SI' => 'Slowenien', 'HU' => 'Ungarn', 'CZ' => 'Tschechien', 'SK' => 'Slowakei',
            'HR' => 'Kroatien', 'PL' => 'Polen', 'NL' => 'Niederlande', 'BE' => 'Belgien',
            'FR' => 'Frankreich', 'ES' => 'Spanien', 'PT' => 'Portugal', 'RO' => 'Rumänien',
            'BG' => 'Bulgarien', 'DK' => 'Dänemark', 'SE' => 'Schweden', 'NO' => 'Norwegen',
            'FI' => 'Finnland', 'IE' => 'Irland', 'GB' => 'Vereinigtes Königreich', 'UK' => 'Vereinigtes Königreich',
        ];

        if ($label === '' || $label === $code) {
            $label = $fallback[$code] ?? $code;
        }
        return $label;
    }

    public static function placeCountryLine(array $row): string {
        $zip = trim((string)($row['zip'] ?? ''));
        $city = trim((string)($row['city'] ?? ''));
        $country = self::countryLabel((string)($row['country'] ?? ''));

        $place = trim($zip . ' ' . $city);
        $parts = [];
        if ($place !== '') { $parts[] = $place; }
        if ($country !== '') { $parts[] = $country; }
        return implode(', ', $parts);
    }

    public static function addressLine(array $row): string {
        $parts = [];
        $street = trim((string)($row['street'] ?? ''));
        if ($street !== '') { $parts[] = $street; }
        $placeCountry = self::placeCountryLine($row);
        if ($placeCountry !== '') { $parts[] = $placeCountry; }
        return implode(', ', $parts);
    }

    public static function rowsForOutput(array $data): array {
        $dest = \App\Services\OfferDestinationService::normalize($data);
        return [$dest['pickup'], $dest['delivery']];
    }

    public static function formHtml(string $prefix, array $row, string $headline, int $offerCustomerId = 0, array $countryOptions = []): string {
        $row = \App\Services\OfferDestinationService::normalizeRow($row, str_contains($prefix, 'pickup') ? 'pickup' : 'delivery');
        $safePrefix = htmlspecialchars($prefix, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return (new ViewRenderer())->render('offers/destination/address-form', compact('prefix', 'row', 'headline', 'offerCustomerId', 'safePrefix', 'countryOptions'));
    }

    public static function plain(array $data): string {
        $out = [];
        foreach (self::rowsForOutput($data) as $row) {
            $typeLabel = ($row['type'] ?? '') === 'pickup' ? 'Abholung' : 'Lieferung';
            $name = trim((string)($row['name'] ?? ''));
            $label = trim((string)($row['label'] ?? ''));
            $address = self::addressLine($row);
            $lines = [$typeLabel];
            if ($label !== '') { $lines[] = 'Bezeichnung: '.$label; }
            if ($name !== '') { $lines[] = 'Name/Firma: '.$name; }
            if ($address !== '') { $lines[] = 'Adresse: '.$address; }
            $out[] = implode("\n", $lines);
        }
        return implode("\n\n", $out);
    }

    public static function pdfHtml(array $data): string {
        $destinations = \App\Services\OfferDestinationService::normalize($data);
        $pickupHtml = self::addressPdfHtml($destinations['pickup'], 'Abholung / ausgehend', 'pickup');
        $deliveryHtml = self::addressPdfHtml($destinations['delivery'], 'Lieferung / eintreffend', 'delivery');
        return (new ViewRenderer())->render('offers/destination/pdf', compact('pickupHtml', 'deliveryHtml'));
    }

    private static function addressPdfHtml(array $row, string $roleLabel, string $role): string {
        $label = trim((string)($row['label'] ?? ''));
        $name = trim((string)($row['name'] ?? ''));
        $street = trim((string)($row['street'] ?? ''));
        $placeCountry = self::placeCountryLine($row);
        $iconHtml = self::pdfIconHtml($role, 15);
        return (new ViewRenderer())->render('offers/destination/address-pdf', compact('roleLabel', 'label', 'name', 'street', 'placeCountry', 'iconHtml'));
    }

    public static function editorHtml(array $data, int $offerCustomerId, array $countryOptions = []): string {
        $destinations = \App\Services\OfferDestinationService::normalize($data);
        return (new ViewRenderer())->render('offers/destination/editor', compact('destinations', 'offerCustomerId', 'countryOptions'));
    }
}
