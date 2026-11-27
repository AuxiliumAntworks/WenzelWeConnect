<?php
declare(strict_types=1);
namespace App\Core {
    final class Database { public static bool $available = true; public static function optionalPdo(): ?\PDO { return self::$available ? self::pdo() : null; } public static function pdo(): \PDO { return new \PDO('sqlite::memory:'); } }
}
namespace App\Tenancy { final class TenantContactScope { public static bool $active=false; public static function enabled():bool{return self::$active;} }
    // Nutzerauftrag 26.11.2026: Zugriffsregel selbst ist in tenant_m365_sender_grants_mariadb_test.php nativ geprüft.
    final class TenantM365SenderAdministration { public static bool $visible=false; public static int $calls=0; public static function menuVisible(\PDO $pdo,int $actor):bool{self::$calls++;return self::$visible;} }
}
namespace App\Services {
    final class SmsAccess { public static function menu(bool $settings=false):bool{return false;} }
    final class TenantMailTemplateStore {
        public static bool $enabled = false;
        public static function active(\PDO $pdo): bool { return self::$enabled; }
    }
}
namespace App\Http {
    final class OfferModuleAccess { public static function requireReady(): void {} }
}
namespace App\Auth {
    final class Auth {
        public static bool $tariffs = true;
        public static function can(string $permission): bool { return $permission !== 'offers.tariffs' || self::$tariffs; }
        public static bool $superadmin = true;
        public static function isSuperadmin(): bool { return self::$superadmin; }
        public static bool $sysadmin = true;
        public static function isSysadmin(): bool { return self::$sysadmin; }
        public static ?array $user = null;
        public static function user(): ?array { return self::$user; }
        public static bool $viewAs = false;
        public static bool $impersonating = false;
        public static function isViewAsActive(): bool { return self::$viewAs; }
        public static function isImpersonating(): bool { return self::$impersonating; }
    }
}
namespace App\Http\Controller {
    final class TenantDesignController { public static bool $available = false; public static function enabled(): bool { return self::$available; } }
    abstract class AbstractController {
        protected function render(string $view, array $data = []): string {
            return json_encode($data['settingsGroups'], JSON_THROW_ON_ERROR);
        }
    }
}
namespace {
    require __DIR__.'/support/newsletter_test_autoload.php';
    require __DIR__.'/../app/Core/Env.php';
    require __DIR__.'/../app/Tenancy/TenantDesignParameters.php';
    $_ENV['TENANT_DESIGN_PARAMETERS'] = '0';
    require __DIR__.'/../app/Tenancy/TenantAdministrationAvailability.php';
    require __DIR__.'/../app/Admin/SettingsNavigationCatalog.php';
    require __DIR__.'/../app/Admin/Ui.php';
    require __DIR__.'/../app/Admin/NavigationCatalog.php';
    require __DIR__.'/../app/Views/ViewRenderer.php';
    require __DIR__.'/../app/Views/SubmenuLinkRenderer.php';
    require __DIR__.'/../app/Views/SettingsScopeBadge.php';
    require __DIR__.'/../app/Tenancy/TenantMenuStructure.php';
    function e(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
    function page_start(...$args): void {}
    function page_end(): void {}
    function alert_saved(): void {}
    require __DIR__.'/../app/Http/Controller/OfferSettingsController.php';
    function current_user_is_superadmin(): bool { return true; }
    function current_user_is_sysadmin(): bool { return true; }
    foreach ([false, true] as $designParameters) {
    $_ENV['TENANT_DESIGN_PARAMETERS'] = $designParameters ? '1' : '0';
    foreach ([false, true] as $mailActive) {
    \App\Services\TenantMailTemplateStore::$enabled = $mailActive;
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
        if (array_slice(array_column($groups['Kontaktdaten'], 0), -2) !== ['/system/users', '/system/roles']) throw new \RuntimeException('User and permission administration must follow existing contact settings');
        if (array_column($groups['Mail'] ?? [], 0) !== ['/system/settings/mail', '/system/settings/mail-templates']) throw new \RuntimeException('Dedicated Mail group must retain both destinations in order');
        foreach (['/system/users', '/system/roles', '/system/settings/mail', '/system/settings/mail-templates'] as $movedPath) {
            $allPaths = array_merge(...array_map(static fn(array $cards): array => array_column($cards, 0), array_values($groups)));
            if (count(array_keys($allPaths, $movedPath, true)) !== 1 || in_array($movedPath, array_column($groups['System'], 0), true)) throw new \RuntimeException('Moved destination duplicated or still in System');
        }
        $sections = \App\Admin\NavigationCatalog::groups(['id'=>1])['settings']['sections'];
        $expected = array_map(static fn(array $cards): array => array_map(static fn(array $card): array => [$card[0],$card[1],$card[3]], $cards), $groups);
        if ($sections !== $expected) throw new \RuntimeException('Menu catalog differs from settings overview');
        $preferences = [hash('sha256', 'settings|/system/settings/offer-structure')=>['label'=>'Struktur & Reihenfolge','section'=>'Angebote','order'=>0,'hidden'=>0]];
        $preferences[hash('sha256', 'settings|/system/settings/customer-defaults')] = ['label'=>'Unternehmensvorgaben für einen Mandanten mit langem Namen','section'=>'Eigene Vorgaben','order'=>2,'hidden'=>0];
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
            $expectedLinks = []; $expectedBadges = [];
            foreach ($xpath->query('//a[.//span[contains(@class,"wc-badge")]]') as $link) $expectedBadges[] = $link->getAttribute('href');
            $marked = array_map(static fn(string $slug): string => '/system/settings/'.$slug, ['departments','contact-roles','customer-types','tariff-countries','country-regions','offer-statuses','tender-statuses','lead-statuses','offer-rejection-reasons','tender-categories','package-sizes','bulkiness-units','freight-price-units','service-parameters','intermodal-terminals','special-transport','offer-structure','offer-validation','block-templates','global-variables','block-groups','service-categories','services','blocks','sectors','ai']);
            $marked = array_merge($marked, ['/system/settings/customer-defaults','/system/settings/offer-numbering','/system/settings/warehouse-logistics','/system/settings/pdf-templates','/system/settings/text-templates']);
            if ($visible) $marked = array_merge(['/system/settings/tenant-rights','/system/settings/tenants','/system/settings/tenant-memberships'], $marked);
            if ($visible && \App\Auth\Auth::isSysadmin()) $marked[] = '/system/settings/tenant-releases';
            if ($designParameters) foreach (['design-patterns','design','design-system','project-colors','customer-portal'] as $slug) $marked[] = '/system/settings/'.$slug;
            if ($mailActive) $marked[] = '/system/settings/mail-templates';
            foreach ($xpath->query('//a[.//span[contains(@class,"wc-badge")]]') as $link) {
                $code = \App\Admin\SettingsNavigationCatalog::scopeCode($link->getAttribute('href'));
                $badge = $xpath->query('.//span[contains(@class,"wc-badge")]', $link)->item(0);
                if ($badge->textContent !== $code) throw new \RuntimeException('Wrong scope code on card');
            }
            $sortedBadges = $expectedBadges; sort($sortedBadges); sort($marked);
            if ($sortedBadges !== $marked) throw new \RuntimeException('Wrong tenant capability classification: '.json_encode([array_diff($sortedBadges,$marked),array_diff($marked,$sortedBadges)]));
            foreach ($xpath->query('//a') as $link) $expectedLinks[] = [$link->getAttribute('href'), $xpath->query('.//strong', $link)->item(0)->textContent];
            foreach ([false,true] as $mobile) {
                $html = $view->render('navigation/settings-sections', ['settingsSections'=>$menu,'mobile'=>$mobile,'isActive'=>static fn(string $href): bool=>false]);
                $dom = new \DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>');
                $xpath = new \DOMXPath($dom); $actualLinks = [];
                if ($xpath->query('//a[@class="w-submenu-link" and @href="/system/networks"]//span[@uk-icon="lock"]')->length !== 1) throw new \RuntimeException('Settings menu lost the existing security lock icon');
                foreach ($xpath->query('//a[@class="w-submenu-link"]') as $link) $actualLinks[] = [$link->getAttribute('href'), trim($xpath->query('./span[not(@uk-icon)]/text()', $link)->item(0)->textContent)];
                 $actualBadges = [];
                foreach ($xpath->query('//a[@class="w-submenu-link" and .//span[contains(@class,"wc-badge")]]') as $link) $actualBadges[] = $link->getAttribute('href');
                if ($xpath->query('//a[@class="w-submenu-link"]/span[@class="w-submenu-label--scope"]/span[contains(@class,"wc-settings-scope-badge")]')->length !== count($expectedBadges)) throw new \RuntimeException('Scope badges must use compact right-aligned label layout');
                if ($actualBadges !== $expectedBadges) throw new \RuntimeException('Menu badges differ from overview');
                if ($xpath->query('//a[@target="_blank"]//span[contains(@class,"wc-badge")]')->length !== 0) throw new \RuntimeException('Duplicate badge on new-tab action');
                if ($actualLinks !== $expectedLinks) throw new \RuntimeException('Rendered settings menu differs from overview');
                $headings = [];
                foreach ($xpath->query('//*[@class="'.($mobile ? 'w-offcanvas-section-label' : 'w-settings-dropdown-title').'"]') as $heading) $headings[] = $heading->textContent;
                if ($headings !== array_keys($cards)) throw new \RuntimeException('Settings group order differs');
            }
        }
        if ($visible) {
            if (array_key_first($groups) !== 'Mandanten & Rechte') throw new \RuntimeException('Tenant navigation must be easy to find');
            $paths = array_column($groups['Mandanten & Rechte'], 0);
            $expectedPaths = ['/system/settings/tenant-rights','/system/settings/tenants','/system/settings/tenant-memberships'];
            if (\App\Auth\Auth::isSysadmin()) $expectedPaths[] = '/system/settings/tenant-releases';
            if ($paths !== $expectedPaths) throw new \RuntimeException('Missing tenant destination');
        }
    }
    }
    }
    $_ENV['TENANT_DESIGN_PARAMETERS'] = '0';
    // Nutzerauftrag 26.11.2026: Absenderpostfächer in Gruppe Mail nach Mailvorlagen, nur wer die Seite öffnen darf, Menü = Übersicht.
    $_ENV['APP_ENV'] = 'local'; $_ENV['TENANT_PERMISSION_UI'] = '1'; \App\Auth\Auth::$viewAs = false; \App\Auth\Auth::$impersonating = false;
    $mailPaths = static fn(): array => array_column(json_decode((new \App\Http\Controller\OfferSettingsController())->index(), true, 512, JSON_THROW_ON_ERROR)['Mail'] ?? [], 0);
    \App\Auth\Auth::$user = ['id'=>41]; \App\Tenancy\TenantM365SenderAdministration::$visible = true;
    if ($mailPaths() !== ['/system/settings/mail', '/system/settings/mail-templates', '/system/settings/mail-senders']) throw new \RuntimeException('Sender mailbox entry missing or wrong position');
    $senderGroups = \App\Admin\SettingsNavigationCatalog::groups();
    $senderCard = array_values(array_filter($senderGroups['Mail'], static fn(array $card): bool => $card[0] === '/system/settings/mail-senders'));
    if ($senderCard !== [['/system/settings/mail-senders','Absenderpostfächer','Microsoft-Postfächer je Mandant als Absender freigeben.','mail']]) throw new \RuntimeException('Sender mailbox card text changed');
    if (\App\Tenancy\TenantM365SenderAdministration::$calls !== 1) throw new \RuntimeException('Sender mailbox visibility not memoised per request');
    $senderMenu = \App\Admin\NavigationCatalog::groups(['id'=>41])['settings']['sections'];
    if ($senderMenu !== array_map(static fn(array $cards): array => array_map(static fn(array $card): array => [$card[0],$card[1],$card[3]], $cards), $senderGroups)) throw new \RuntimeException('Sender mailbox menu differs from overview');
    if (\App\Admin\SettingsNavigationCatalog::scopeCode('/system/settings/mail-senders?tenant=2') !== 'M') throw new \RuntimeException('Sender mailbox entry must be marked tenant-bound');
    foreach ([false,true] as $mobile) {
        $html = (new \App\Views\ViewRenderer())->render('navigation/settings-sections', ['settingsSections'=>$senderMenu,'mobile'=>$mobile,'isActive'=>static fn(string $href): bool=>false]);
        if (substr_count($html, 'class="w-submenu-link" href="/system/settings/mail-senders"') !== 1 || !str_contains($html, 'Absenderpostfächer')) throw new \RuntimeException('Sender mailbox entry missing in rendered menu');
    }
    $overview = (new \App\Views\ViewRenderer())->render('settings/offers', ['settingsGroups'=>$senderGroups]);
    if (substr_count($overview, 'href="/system/settings/mail-senders"') !== 1) throw new \RuntimeException('Sender mailbox entry missing in overview');
    \App\Auth\Auth::$viewAs = true; if (in_array('/system/settings/mail-senders', $mailPaths(), true)) throw new \RuntimeException('Sender mailbox entry in view-as'); \App\Auth\Auth::$viewAs = false;
    \App\Auth\Auth::$impersonating = true; if (in_array('/system/settings/mail-senders', $mailPaths(), true)) throw new \RuntimeException('Sender mailbox entry while impersonating'); \App\Auth\Auth::$impersonating = false;
    \App\Auth\Auth::$user = ['id'=>42]; \App\Tenancy\TenantM365SenderAdministration::$visible = false;
    if ($mailPaths() !== ['/system/settings/mail', '/system/settings/mail-templates']) throw new \RuntimeException('Sender mailbox entry without page access');
    \App\Auth\Auth::$user = null;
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
    if (!\App\Admin\SettingsNavigationCatalog::tenantCapable('/system/settings/customer-defaults?tenant=2')) throw new \RuntimeException('Tenant query must preserve badge');
    foreach (['design','mail','offer-structure','offer-statuses','lead-statuses','contacts','customer-types','sectors','ai','unknown'] as $global) {
        if (\App\Admin\SettingsNavigationCatalog::tenantCapable('/system/settings/'.$global)) throw new \RuntimeException('Global or unknown settings mislabeled');
    }
    \App\Core\Database::$available = false;
    if (\App\Admin\SettingsNavigationCatalog::tenantCapable('/system/settings/mail-templates')) throw new \RuntimeException('Unavailable database must not claim tenant mail support');
    \App\Http\Controller\TenantDesignController::$available = true;
    if (!\App\Admin\SettingsNavigationCatalog::tenantCapable('/system/settings/design-patterns')) throw new \RuntimeException('Active tenant design preview must be marked');
    \App\Http\Controller\TenantDesignController::$available = false;
    if (\App\Admin\SettingsNavigationCatalog::tenantCapable('/system/settings/design-patterns')) throw new \RuntimeException('Global design preview must not be marked');
    foreach (['departments','contact-roles','customer-types','tariff-countries','country-regions','offer-statuses','tender-statuses','lead-statuses','offer-rejection-reasons','tender-categories','package-sizes','bulkiness-units','freight-price-units','service-parameters','intermodal-terminals','special-transport','offer-structure','offer-validation','block-templates','global-variables','block-groups','service-categories','services','blocks','sectors','ai'] as $slug) {
        if (\App\Admin\SettingsNavigationCatalog::scopeCode('/system/settings/'.$slug.'?tenant=9#edit') !== 'G') throw new \RuntimeException('Global reference scope missing');
    }
    foreach (['mail','unknown'] as $slug) {
        if (\App\Admin\SettingsNavigationCatalog::scopeCode('/system/settings/'.$slug) !== '') throw new \RuntimeException('Unconfirmed scope classified');
    }
    if (\App\Admin\SettingsNavigationCatalog::scopeCode('/system/settings/customer-defaults') !== 'M') throw new \RuntimeException('Inheritance confused with global validity');
    foreach ([false, true] as $legacyDesign) {
        \App\Http\Controller\TenantDesignController::$available = $legacyDesign;
        foreach (['0','1'] as $parameters) {
            $_ENV['TENANT_DESIGN_PARAMETERS'] = $parameters;
            foreach (['design-patterns','design','design-system','project-colors','customer-portal'] as $slug) {
                $expected = $parameters === '1' || ($legacyDesign && $slug === 'design-patterns') ? 'M' : '';
                foreach (['', '?scope=0', '/?scope=2#preview'] as $suffix) {
                    if (\App\Admin\SettingsNavigationCatalog::scopeCode('/system/settings/'.$slug.$suffix) !== $expected) throw new \RuntimeException('Design capability flag mismatch: '.$slug);
                }
            }
        }
    }
    foreach (['M'=>'info','G'=>'warning'] as $code=>$color) {
        $html=\App\Views\SettingsScopeBadge::render($code);
        if (!str_contains($html,'wc-badge--'.$color) || !str_contains($html,'aria-label=') || !str_contains($html,'>'.$code.'</span>')) throw new \RuntimeException('Scope color or accessible meaning missing');
    }
    if (\App\Views\SettingsScopeBadge::render('<script>') !== '') throw new \RuntimeException('Unknown code rendered');
    \App\Tenancy\TenantContactScope::$active=true;
    foreach(['contacts','responsibilities','order-mail'] as $slug)if(\App\Admin\SettingsNavigationCatalog::scopeCode('/system/settings/'.$slug.'?tenant=2')!=='M')throw new \RuntimeException('Contact tenant scope missing');
    $zoneCards = array_values(array_filter(\App\Admin\SettingsNavigationCatalog::groups()['Grundeinstellungen'], static fn(array $card): bool => $card[0] === '/system/settings/zone-models'));
    // Nutzerauftrag 23.11.2026: Zonenmodell-Seite entfällt (Frachtmatrix nur im Angebot).
    if ($zoneCards !== []) throw new \RuntimeException('Removed zone models navigation still listed');
    \App\Auth\Auth::$tariffs = false;
    $restrictedGroups = \App\Admin\SettingsNavigationCatalog::groups();
    if (in_array('/system/settings/bulkiness-units', array_column($restrictedGroups['Bausteine & Preise'],0), true)) throw new \RuntimeException('Units catalog visible without tariff permission');
    if (in_array('/system/settings/zone-models', array_column($restrictedGroups['Grundeinstellungen'],0), true)) throw new \RuntimeException('Zone models visible without tariff permission');
    \App\Auth\Auth::$tariffs = true;
    echo "Settings tenant navigation and visibility gates passed.\n";
}
