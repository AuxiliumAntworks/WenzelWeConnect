<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use Throwable;

final class SignatureBrandingService
{
    public static function values(?PDO $pdo, ?string $root = null): array
    {
        $defaults = [
            'color_primary'=>'#82BC21', 'color_background_dark'=>'#111429',
            'color_background_light'=>'#F4F6F8', 'color_text'=>'#111429', 'color_surface'=>'#FFFFFF',
            'button_primary_text_color'=>'#111429', 'button_primary_background_color'=>'#82BC21',
            'button_primary_border_color'=>'#82BC21', 'button_primary_hover_text_color'=>'#111429',
            'button_primary_hover_background_color'=>'#78AD1F', 'button_primary_hover_border_color'=>'#78AD1F',
            'button_focus_color'=>'#82BC21',
        ];
        $colors = [];
        foreach ($defaults as $key=>$fallback) {
            $value = trim(SettingsReader::design($pdo, $key, $fallback));
            $colors[$key] = preg_match('/^#[a-f0-9]{6}$/i', $value) ? $value : $fallback;
        }
        $font = SettingsReader::design($pdo, 'font_family', 'Arial, sans-serif');
        if (strlen($font) > 180 || !preg_match('/^[a-z0-9 ,\'"-]+$/i', $font)) { $font = 'Arial, sans-serif'; }
        $company = json_decode(SettingsReader::offer($pdo, 'wenzel_company_contact_central_json', '{}'), true);
        $name = is_array($company) && is_string($company['company_name'] ?? null) ? trim($company['company_name']) : '';
        $name = $name ?: 'Wenzel Logistics';
        $css = '';
        foreach ($colors as $key=>$color) { $css .= '--tenant-'.str_replace('_', '-', $key).':'.$color.';'; }
        $css .= '--tenant-font:'.$font.';';
        $rgb = sscanf($colors['color_background_dark'], '#%02x%02x%02x');
        $css .= '--tenant-on-dark:'.(($rgb[0]*.299+$rgb[1]*.587+$rgb[2]*.114)>150 ? '#111429' : '#FFFFFF').';';
        return ['name'=>$name, 'css'=>$css, 'logo'=>self::logo($pdo, $root ?? dirname(__DIR__, 2))];
    }

    private static function logo(?PDO $pdo, string $projectRoot): string
    {
        if (!$pdo) { return ''; }
        try {
            $stmt = $pdo->prepare('SELECT file_path FROM branding_assets WHERE asset_key=:key AND is_active=1 LIMIT 1');
            $stmt->execute([':key'=>'main_logo']);
            $relative = $stmt->fetchColumn();
            if (!is_string($relative) || $relative === '' || str_contains($relative, "\0")) { return ''; }
            $root = realpath($projectRoot.'/storage/branding');
            $file = realpath($projectRoot.'/'.$relative);
            if (!$root || !$file || !str_starts_with($file, $root.DIRECTORY_SEPARATOR) || !is_file($file)
                || !is_readable($file) || filesize($file) > 5*1024*1024) { return ''; }
            if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'svg') {
                return 'data:image/svg+xml;base64,'.base64_encode(SvgSanitizer::sanitizeFile($file));
            }
            $info = @getimagesize($file);
            $mime = $info['mime'] ?? '';
            if (!in_array($mime, ['image/png','image/jpeg','image/webp','image/gif'], true)) { return ''; }
            $bytes = file_get_contents($file);
            return $bytes === false ? '' : 'data:'.$mime.';base64,'.base64_encode($bytes);
        } catch (Throwable) { return ''; }
    }
}
