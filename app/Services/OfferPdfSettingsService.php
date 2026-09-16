<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use Throwable;

final class OfferPdfSettingsService
{
    public static function listIconSource(): ?string {
        // Für mPDF wird bevorzugt der lokale Dateipfad verwendet. Dadurch funktioniert das Icon
        // auch bei geschützten Admin-Assets und unabhängig von der Domain-/HTTPS-Konfiguration.
        return \App\Services\StoredAssetService::branding(\App\Core\Database::optionalPdo(), 'main_icon');
    }

    public static function listIconSizeMm(): float {
        $value = str_replace(',', '.', (string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_list_icon_size_mm', '3.2'));
        $size = (float)$value;
        return max(1.0, min(12.0, $size));
    }

    public static function baseFontSize(): float {
        $value = str_replace(',', '.', (string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_font_size_base', '10'));
        $size = (float)$value;
        return max(6.0, min(18.0, $size > 0 ? $size : 10.0));
    }

    public static function descriptionFontSize(): float {
        $base = self::baseFontSize();
        $default = max(5.0, $base - 1.0);
        $value = str_replace(',', '.', (string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_font_size_description', (string)$default));
        $size = (float)$value;
        if ($size <= 0) {
            $size = $default;
        }
        // Beschreibungstext soll bewusst kleiner als der Standardtext bleiben.
        return max(5.0, min($base, $size));
    }

    public static function termsFontSize(): float {
        $default = self::baseFontSize();
        $value = str_replace(',', '.', (string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_font_size_offer_terms', (string)$default));
        $size = (float)$value;
        return max(5.0, min(18.0, $size > 0 ? $size : $default));
    }

    public static function termsListIconSizeMm(): float {
        $default = self::listIconSizeMm();
        $value = str_replace(',', '.', (string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_terms_list_icon_size_mm', (string)$default));
        $size = (float)$value;
        return max(1.0, min(12.0, $size > 0 ? $size : $default));
    }

    public static function freightMatrixRowPaddingMm(): float {
        $value = str_replace(',', '.', (string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_freight_matrix_row_padding_mm', '2'));
        $padding = (float)$value;
        return max(0.0, min(10.0, $padding));
    }

    public static function smallTextFontSize(): float {
        // Zentrale kleine PDF-Schrift. Wird u. a. fuer Beschreibungstexte verwendet.
        return self::descriptionFontSize();
    }

    public static function footerEnabled(): bool {
        return \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_footer_enabled', '1') === '1';
    }

    public static function footerFontSize(): float {
        $raw = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_font_size_footer', '');

        // Kompatibilitäts-Fallback: Falls die Einstellung auf einer älteren Installation
        // versehentlich in design_settings gelandet ist, trotzdem übernehmen.
        if ($raw === '') {
            try {
                $stmt = Database::pdo()->prepare('SELECT setting_value FROM design_settings WHERE setting_key=:k LIMIT 1');
                $stmt->execute([':k' => 'pdf_font_size_footer']);
                $fallback = $stmt->fetchColumn();
                if ($fallback !== false && $fallback !== null && $fallback !== '') {
                    $raw = (string)$fallback;
                }
            } catch (Throwable) {}
        }

        $size = (float)str_replace(',', '.', (string)($raw !== '' ? $raw : '7.5'));
        if ($size < 5.0) { $size = 5.0; }
        if ($size > 12.0) { $size = 12.0; }
        return $size;
    }

    public static function tocEnabled(): bool {
        return \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_toc_enabled', '0') === '1';
    }

    public static function footerAccentColor(): string {
        return (string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_footer_accent_color', '#82BC21');
    }

    public static function debugLoggingEnabled(): bool {
        return \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_debug_logging_enabled', '0') === '1';
    }
}
