<?php
declare(strict_types=1);

namespace App\Services;


final class MailStyleService
{
    public static function fontSizePt(): float {
        $raw = str_replace(',', '.', trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_font_size_pt', '10.5')));
        $value = is_numeric($raw) ? (float)$raw : 10.5;
        return max(8.0, min(14.0, $value));
    }

    public static function fontSizeCss(): string {
        $value = number_format(\App\Services\MailStyleService::fontSizePt(), 1, '.', '');
        return rtrim(rtrim($value, '0'), '.').'pt';
    }

    public static function base(string $lineHeight = '1.58'): string {
        return 'font-family:Montserrat,Arial,sans-serif;font-size:'.\App\Services\MailStyleService::fontSizeCss().';line-height:'.$lineHeight.';color:#111429';
    }

    public static function signature(?float $fontSizePt = null): string {
        $signatureSize = max(8.0, ($fontSizePt === null ? self::fontSizePt() : max(8.0, min(14.0, $fontSizePt))) - 1.0);
        $value = rtrim(rtrim(number_format($signatureSize, 1, '.', ''), '0'), '.').'pt';
        return 'margin-top:26px;padding-top:16px;border-top:1px solid #dfe5ec;font-family:Montserrat,Arial,sans-serif;color:#111429;font-size:'.$value.';line-height:1.45;';
    }
}
