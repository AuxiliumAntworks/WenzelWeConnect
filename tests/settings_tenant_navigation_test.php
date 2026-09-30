<?php
declare(strict_types=1);
namespace App\Http {
    final class OfferModuleAccess { public static function requireReady(): void {} }
}
namespace App\Auth {
    final class Auth {
        public static function can(string $permission): bool { return true; }
        public static bool $superadmin = true;
        public static function isSuperadmin(): bool { return self::$superadmin; }
        public static bool $sysadmin = true;
        public static function isSysadmin(): bool { return self::$sysadmin; }
        public static bool $viewAs = false;
        public static bool $impersonating = false;
        public static function isViewAsActive(): bool { return self::$viewAs; }
        public static function isImpersonating(): bool { return self::$impersonating; }
    }
}
namespace App\Http\Controller {
    final class TenantDesignController { public static function enabled(): bool { return false; } }
    abstract class AbstractController {
        protected function render(string $view, array $data = []): string {
            return json_encode($data['settingsGroups'], JSON_THROW_ON_ERROR);
        }
    }
}
namespace {
    require __DIR__.'/../app/Core/Env.php';
    require __DIR__.'/../app/Tenancy/TenantAdministrationAvailability.php';
    require __DIR__.'/../app/Admin/SettingsNavigationCatalog.php';
    require __DIR__.'/../app/Admin/NavigationCatalog.php';
    require __DIR__.'/../app/Views/ViewRenderer.php';
    require __DIR__.'/../app/Views/SubmenuLinkRenderer.php';
    require __DIR__.'/../app/Tenancy/TenantMenuStructure.php';
    function e(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
    function page_start(...$args): void {}
    function page_end(): void {}
    function alert_saved(): void {}
    require __DIR__.'/../app/Http/Controller/OfferSettingsController.php';
    function current_user_is_superadmin(): bool { return true; }
    function current_user_is_sysadmin(): bool { return true; }
    foreach ([['local','1',false,false,true], ['production','1',false,false,true], ['production','0',false,false,false], ['production','1',true,false,false], ['production','1',false,true,false], ['production','',false,false,false], ['local','0',false,false,false], ['local','1',true,false,false], ['local','1',false,true,false]] as [$env,$flag,$viewAs,$impersonating,$visible]) {
        $_ENV['APP_ENV'] = $env;
        $_ENV['TENANT_PERMISSION_UI'] = $flag;
        \App\Auth\Auth::$viewAs = $viewAs;
        \App\Auth\Auth::$impersonating = $impersonating;
        $groups = json_decode((new \App\Http\Controller\OfferSettingsController())->index(), true, 512, JSON_THROW_ON_ERROR);
        if (isset($groups['Mandanten & Rechte']) !== $visible) throw new \RuntimeException('Unexpected tenant navigation visibility');
        if (!isset($groups['Grundeinstellungen'], $groups['System'])) throw new \RuntimeException('Existing navigation lost');
        foreach ($groups as $cards) {
            if (in_array('/system/settings/zone-model-import', array_column($cards, 0), true)) throw new \RuntimeException('Obsolete zone import entry still visible');
        }
        $aiLog = array_values(array_filter($groups['Protokollierung'], static fn(array $card): bool => $card[0] === '/system/settings/ai-request-log'));
        if (count($aiLog) !== 1 || $aiLog[0][1] !== 'KI-Protokoll') throw new \RuntimeException('AI log navigation missing');
        $mailLog = array_values(array_filter($groups['Protokollierung'], static fn(array $card): bool => $card[0] === '/system/settings/mail-log'));
        if (count($mailLog) !== 1 || $mailLog[0][1] !== 'Mail-Log') throw new \RuntimeException('Mail log navigation missing');
        $aiSettings = array_values(array_filter($groups['System'], static fn(array $card): bool => $card[0] === '/system/settings/ai'));
        if (count($aiSettings) !== 1 || $aiSettings[0][1] !== 'KI-Einstellungen') throw new \RuntimeException('AI settings entry missing');
        $structure = array_values(array_filter($groups['Grundeinstellungen'], static fn(array $card): bool => $card[0] === '/system/settings/offer-structure'));
        if (count($structure) !== 1 || $structure[0][1] !== 'Angebotsstruktur') throw new \RuntimeException('Existing offer structure settings entry lost');
        $reasons = array_values(array_filter($groups['Grundeinstellungen'], static fn(array $card): bool => $card[0] === '/system/settings/offer-rejection-reasons'));
        if (count($reasons) !== 1 || $reasons[0][1] !== 'Ablehnungsgründe') throw new \RuntimeException('Missing rejection reason settings entry');
        $types = array_values(array_filter($groups['Grundeinstellungen'], static fn(array $card): bool => $card[0] === '/system/settings/customer-types'));
        if (count($types) !== 1 || $types[0][1] !== 'Kundenarten') throw new \RuntimeException('Customer types settings entry missing');
        $sections = \App\Admin\NavigationCatalog::groups(['id'=>1])['settings']['sections'];
        $expected = array_map(static fn(array $cards): array => array_map(static fn(array $card): array => [$card[0],$card[1],$card[3]], $cards), $groups);
        if ($sections !== $expected) throw new \RuntimeException('Menu catalog differs from settings overview');
        $preferences = [hash('sha256', 'settings|/system/settings/offer-structure')=>['label'=>'Struktur & Reihenfolge','section'=>'Angebote','order'=>0,'hidden'=>0]];
        $preferences[hash('sha256', 'settings|/system/settings/zone-model-import')] = ['label'=>'Zonenmodell-Import','section'=>'Angebote','order'=>1,'hidden'=>0];
        foreach ([[], $preferences] as $values) {
            $cards = \App\Tenancy\TenantMenuStructure::apply(['settings'=>['sections'=>$groups]], $values)['settings']['sections'];
            $menu = \App\Tenancy\TenantMenuStructure::apply(['settings'=>['sections'=>$sections]], $values)['settings']['sections'];
            $view = new \App\Views\ViewRenderer();
            $overviewHtml = $view->render('settings/offers', ['settingsGroups'=>$cards]);
            if (str_contains($overviewHtml, '/system/settings/zone-model-import')) throw new \RuntimeException('Tenant preference restored obsolete zone import entry');
            $dom = new \DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">'.$overviewHtml);
            $xpath = new \DOMXPath($dom);
            if ($xpath->query('//a[@href="/system/networks"]//span[@uk-icon="lock"]')->length !== 1) throw new \RuntimeException('Settings overview lost the existing security lock icon');
            $expectedLinks = [];
            foreach ($xpath->query('//a') as $link) $expectedLinks[] = [$link->getAttribute('href'), $xpath->query('.//strong', $link)->item(0)->textContent];
            foreach ([false,true] as $mobile) {
                $html = $view->render('navigation/settings-sections', ['settingsSections'=>$menu,'mobile'=>$mobile,'isActive'=>static fn(string $href): bool=>false]);
                $dom = new \DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>');
                $xpath = new \DOMXPath($dom); $actualLinks = [];
                if ($xpath->query('//a[@class="w-submenu-link" and @href="/system/networks"]//span[@uk-icon="lock"]')->length !== 1) throw new \RuntimeException('Settings menu lost the existing security lock icon');
                foreach ($xpath->query('//a[@class="w-submenu-link"]') as $link) $actualLinks[] = [$link->getAttribute('href'), $link->textContent];
                if ($actualLinks !== $expectedLinks) throw new \RuntimeException('Rendered settings menu differs from overview');
                $headings = [];
                foreach ($xpath->query('//*[@class="'.($mobile ? 'w-offcanvas-section-label' : 'w-settings-dropdown-title').'"]') as $heading) $headings[] = $heading->textContent;
                if ($headings !== array_keys($cards)) throw new \RuntimeException('Settings group order differs');
            }
        }
        if ($visible) {
            if (array_key_first($groups) !== 'Mandanten & Rechte') throw new \RuntimeException('Tenant navigation must be easy to find');
            $paths = array_column($groups['Mandanten & Rechte'], 0);
            if ($paths !== ['/system/settings/tenant-rights','/system/settings/tenants','/system/settings/tenant-memberships']) throw new \RuntimeException('Missing tenant destination');
        }
    }
    $freightCheckPath = '/system/system/offer-freight-snapshot-check';
    $sysadminCards = array_values(array_filter(\App\Admin\SettingsNavigationCatalog::groups()['System'], static fn(array $card): bool => $card[0] === $freightCheckPath));
    if (count($sysadminCards) !== 1 || $sysadminCards[0][1] !== 'Angebots-Frachtprüfung') throw new \RuntimeException('Sysadmin freight check navigation missing');
    \App\Auth\Auth::$sysadmin = false;
    $restrictedPaths = array_column(\App\Admin\SettingsNavigationCatalog::groups()['System'], 0);
    if (in_array($freightCheckPath, $restrictedPaths, true)) throw new \RuntimeException('Freight check navigation visible without Sysadmin access');
    \App\Auth\Auth::$superadmin = false;
    $restrictedGroups = json_decode((new \App\Http\Controller\OfferSettingsController())->index(), true, 512, JSON_THROW_ON_ERROR);
    if (in_array('/system/settings/ai', array_column($restrictedGroups['System'], 0), true)) throw new \RuntimeException('AI settings visible without Superadmin access');
    if (in_array('/system/settings/ai-request-log', array_column($restrictedGroups['Protokollierung'], 0), true)) throw new \RuntimeException('AI log visible without Superadmin access');
    if (in_array('/system/settings/mail-log', array_column($restrictedGroups['Protokollierung'], 0), true)) throw new \RuntimeException('Mail log visible without Superadmin access');
    $restrictedMenu = \App\Admin\NavigationCatalog::groups(['id'=>1])['settings']['sections'];
    $expectedRestricted = array_map(static fn(array $cards): array => array_map(static fn(array $card): array => [$card[0],$card[1],$card[3]], $cards), $restrictedGroups);
    if ($restrictedMenu !== $expectedRestricted) throw new \RuntimeException('Restricted menu differs from overview');
    echo "Settings tenant navigation and visibility gates passed.\n";
}
