<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Env;
use App\Tenancy\TenantDomain;
use PDO;

/** Public branding follows the entry domain, never an internal user's workspace. */
final class CustomerPortalPresentationService
{
    public static function forHost(PDO $pdo, string $host): array
    {
        $result = ['label'=>'Kundenportal', 'logo'=>'', 'css'=>'', 'footer'=>[
            'label'=>'Kundenportal', 'text'=>'', 'website_label'=>'', 'website_url'=>'',
            'imprint_label'=>'', 'imprint_url'=>'',
        ]];
        $codes = TenantDomain::tenants($host, Env::get('APP_ENV') === 'local', $pdo);
        if (count($codes) !== 1) return $result;
        $s = $pdo->prepare('SELECT name FROM app_tenants WHERE code=? AND access_enabled=1');
        $s->execute([$codes[0]]);
        $name = $s->fetchColumn();
        if (!$name) return $result;
        $result['label'] = $result['footer']['label'] = (string)$name;
        // The existing portal/logo/footer settings belong to the legacy owner only.
        try { $ownerCode = \App\Tenancy\TenantLegacyOwner::code($pdo); } catch (\DomainException) { return $result; }
        if ($codes[0] !== $ownerCode) return $result;
        $result['logo'] = '/asset/portal-logo';
        $result['footer'] = OfferPortalPresentationService::footerSettings($pdo);
        foreach (['website_url','imprint_url'] as $key) {
            if (!preg_match('~^https?://~i', $result['footer'][$key])) $result['footer'][$key] = '';
        }
        $map = ['color_primary'=>'--wc-color-primary', 'color_background_dark'=>'--wc-color-dark',
            'color_background_light'=>'--wc-color-background', 'color_text'=>'--wc-color-text',
            'color_surface'=>'--wc-color-surface'];
        $declarations = [];
        foreach ($map as $key=>$property) {
            $value = SettingsReader::design($pdo, $key);
            if (preg_match('/^#[a-f0-9]{6}$/iD', $value)) $declarations[] = $property.':'.$value;
        }
        $font = SettingsReader::design($pdo, 'font_family');
        if (in_array($font, \App\Tenancy\TenantDesignCatalog::FONTS, true)) {
            $declarations[] = '--wc-font-family:"'.$font.'",sans-serif';
        }
        $declarations[] = '--wc-portal-logo-height:'.OfferPortalPresentationService::logoHeight($pdo).'px';
        $result['css'] = ':root{'.implode(';', $declarations).'}';
        return $result;
    }

    public static function asset(string $path): string
    {
        return $path.'?v='.substr(hash_file('sha256', dirname(__DIR__,2).'/public'.$path),0,16);
    }
}
