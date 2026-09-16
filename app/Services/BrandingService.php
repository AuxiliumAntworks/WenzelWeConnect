<?php
namespace App\Services;
use PDO;
use Throwable;
use App\Core\Env;
use App\Core\Database;
use App\Admin\Layout;

final class BrandingService
{
    public static function loginLogoStyle(): string {
    $settings = Layout::settings();
    $h = (int)($settings['login_logo_height'] ?? 92);
    if ($h < 40 || $h > 260) { $h = 92; }
    $w = max(180, min(620, $h * 4));
    return 'height:'.$h.'px !important;width:auto !important;max-width:min(52vw,620px) !important;max-height:none !important;object-fit:contain;object-position:left center;display:block;flex:0 0 auto;';
}

    public static function adminTitle(?PDO $pdo): string { return trim((string)\App\Services\SettingsReader::design($pdo, 'admin_brand_title', 'Wenzel Admin')) ?: 'Wenzel Admin'; }

    public static function adminSubtitle(?PDO $pdo): string { return trim((string)\App\Services\SettingsReader::design($pdo, 'admin_brand_subtitle', 'Angebots- und Kalkulationstool')) ?: 'Angebots- und Kalkulationstool'; }

    public static function loginSubtitle(?PDO $pdo): string { return trim((string)\App\Services\SettingsReader::design($pdo, 'login_brand_subtitle', 'Einheitlicher Backend-Zugang')) ?: 'Einheitlicher Backend-Zugang'; }

}
