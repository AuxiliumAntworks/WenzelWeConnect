<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
$html=App\Views\SubmenuLinkRenderer::item('/system/offers?scope=mine&name=%C3%96','Größe & <Test>','file-text',true);
$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($dom);
$links=$xp->query('//li/a');
if($links->length!==2||$xp->query('//a//a')->length)throw new RuntimeException('Two sibling links required');
if($links[0]->hasAttribute('target')||$links[1]->getAttribute('target')!=='_blank'||$links[1]->getAttribute('rel')!=='noopener')throw new RuntimeException('Separate navigation target semantics');
if($links[0]->getAttribute('href')!==$links[1]->getAttribute('href'))throw new RuntimeException('Target including query preserved');
if(!str_contains($html,'Größe &amp; &lt;Test&gt;')||!str_contains($html,'uk-active'))throw new RuntimeException('Escaping and active state');
if($links[1]->getAttribute('aria-label')!=='Größe & <Test> – In neuem Tab öffnen')throw new RuntimeException('Accessible link label');
$fixture=__DIR__.'/support/submenu_navigation_page.php';
foreach (['','restricted=1','no_settings=1','settings_active=1','user_active=1'] as $query) {
    $output=[];$code=0;
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($fixture).' '.escapeshellarg($query),$output,$code);
    if ($code!==0) { throw new RuntimeException('Navigation fixture failed'); }
    $nav=new DOMDocument();@$nav->loadHTML('<?xml encoding="UTF-8">'.implode("\n",$output));$xpath=new DOMXPath($nav);
    if ($xpath->query('//a[@href="/system/tools/customer-data-compare"]')->length) { throw new RuntimeException('MSSQL comparison removed from desktop and mobile navigation'); }
    $settingsExpected=in_array($query,['restricted=1','no_settings=1'],true)?0:2;
    foreach (['//details[@class="w-user-menu"]','//details[@data-mobile-nav-group="user"]'] as $personalMenu) {
        if ($xpath->query($personalMenu.'//a[@href="/system/settings/offers"]')->length!==0) throw new RuntimeException('No settings in personal menus');
        foreach (['/system/signature', '/system/system/compatibility'] as $removedTarget) {
            if ($xpath->query($personalMenu.'//a[@href="'.$removedTarget.'"]')->length!==0) throw new RuntimeException('Removed personal menu entry: '.$removedTarget);
        }
        $syncLinks = $xpath->query($personalMenu.'//a[@href="/system/address-book-sync"]');
        if ($syncLinks->length!==($query==='restricted=1' ? 0 : 2)) throw new RuntimeException('Address book menu permission preserved');
        if ($syncLinks->length) {
            $syncLabel = 'Adressbuch-Synchronisierung';
            if (trim($syncLinks[0]->textContent)!==$syncLabel || $syncLinks[1]->getAttribute('aria-label')!==$syncLabel.' – In neuem Tab öffnen') throw new RuntimeException('Address book label and accessible new-tab label match menu variant');
        }
    }
    if ($xpath->query('//div[@id="wc-settings-menu"]//a[@href="/system/settings/offers"]')->length!==$settingsExpected) throw new RuntimeException('Settings icon respects permission');
    if ($xpath->query('//button[@aria-controls="wc-settings-menu"]')->length!==($settingsExpected ? 1 : 0)) throw new RuntimeException('Accessible settings trigger');
    if ($query==='settings_active=1' && $xpath->query('//button[@aria-controls="wc-settings-menu" and contains(@class,"uk-active")]')->length!==1) throw new RuntimeException('Settings active marker');
    $openGroups = [];
    foreach ($xpath->query('//details[@data-mobile-nav-group and @open]') as $group) $openGroups[] = $group->getAttribute('data-mobile-nav-group');
    if ($openGroups !== [$query === 'settings_active=1' ? 'settings' : ($query === 'user_active=1' ? 'user' : 'offers')]) throw new RuntimeException('Only the current mobile group starts open');
    if ($xpath->query('//div[@id="w-offcanvas"]/div/ul/li[last()]/details[@data-mobile-nav-group="user"]/summary/span[text()="Benutzermenü"]')->length !== 1) throw new RuntimeException('User menu is the final mobile main item');
    $desktopUser = $xpath->query('//details[@class="w-user-menu"]//a');
    $mobileUser = $xpath->query('//details[@data-mobile-nav-group="user"]//a');
    $linkValues = static function ($links): array {
        $result = [];
        foreach ($links as $link) $result[] = [$link->getAttribute('href'), trim($link->textContent), $link->getAttribute('target'), $link->getAttribute('aria-label')];
        return $result;
    };
    if ($linkValues($desktopUser) !== $linkValues($mobileUser)) throw new RuntimeException('Entire user menu keeps desktop links, permissions and order');
    foreach (['/system/profile', '/system/leads/mail-accounts', '/system/address-book-sync'] as $href) {
        if ($xpath->query('//div[@id="w-offcanvas"]//a[@href="'.$href.'" and not(ancestor::details[@data-mobile-nav-group="user"])]')->length) throw new RuntimeException('No duplicate personal entries outside user group');
    }
    $mailExpected=$query==='restricted=1'?0:1;
    if ($xpath->query('//div[@class="wc-nav-actions"]/a[@href="/mail" and @target="wenzel-wemail" and @aria-label="WeMail öffnen"]/preceding-sibling::*[1][@data-nav-search]')->length!==$mailExpected) throw new RuntimeException('WeMail icon follows search with existing permission and named window');
    if ($xpath->query('//ul[@class="uk-navbar-nav"]//a[@href="/mail"]')->length) throw new RuntimeException('WeMail moved from main navigation to action icons');
    if ($xpath->query('//ul[@class="uk-navbar-nav"]//a[starts-with(@href,"/system/settings/")]')->length) throw new RuntimeException('No settings in main navigation');
    if ($xpath->query('//div[@id="w-offcanvas"]//details[@data-mobile-nav-group="settings"]/summary/span[@class="wc-mobile-nav__title" and text()="Einstellungen"]')->length!==($settingsExpected ? 1 : 0)) throw new RuntimeException('Mobile settings accordion respects permission');
    foreach (['customers','leads','tools'] as $panel) {
        $base='//div[contains(concat(" ",normalize-space(@class)," ")," wc-nav-panel--'.$panel.' ")]';
        if ($xpath->query($base.'/div[@class="w-dropdown-intro"]')->length!==1) throw new RuntimeException('Full-width title must be separate from columns: '.$panel);
    }
    $leadColumns=$xpath->query('//div[contains(@class,"wc-nav-panel--leads")]/ul[contains(@class,"wc-nav-lead-section")]');
    if ($leadColumns->length!==2 || $xpath->query('.//a[@href="/system/documents"]',$leadColumns[0])->length!==0 || $xpath->query('.//a[@href="/system/documents"]',$leadColumns[1])->length!==2) throw new RuntimeException('Documents belong in the second lead column');
    if (str_contains($nav->textContent,'Import & Eingang') || str_contains($nav->textContent,'Zuletzt aktualisierte offene Leads')) throw new RuntimeException('Removed lead menu text must not be rendered');
    if ($xpath->query('//ul[contains(@class,"wc-nav-tool-section")]')->length!==3) throw new RuntimeException('Three tool columns required');
    $target='a[@href="/system/transport-requests/create"]';
    $expected=$query==='restricted=1'?0:2;
    if ($xpath->query('//div[contains(concat(" ",normalize-space(@class)," ")," wc-nav-panel--tools ")]//'.$target)->length!==$expected) { throw new RuntimeException('Internal request must be in Tools with permission guard'); }
    if ($xpath->query('//div[contains(concat(" ",normalize-space(@class)," ")," wc-nav-panel--leads ")]//'.$target)->length!==0) { throw new RuntimeException('Internal request must not remain in Leads submenu'); }
    if ($xpath->query('//'.$target)->length!==$expected*2) { throw new RuntimeException('Desktop and mobile navigation must both include the permitted Tools link'); }
}
// The Tools entry is restricted in the shared catalog before tenant preferences render it.
foreach (['', 'non_sysadmin=1', 'restricted=1', 'non_sysadmin=1&menu_preview=1'] as $query) {
    $output=[];$code=0;
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($fixture).' '.escapeshellarg($query),$output,$code);
    if ($code!==0) throw new RuntimeException('Trailer menu fixture failed');
    $nav=new DOMDocument();@$nav->loadHTML('<?xml encoding="UTF-8">'.implode("\n",$output));$xpath=new DOMXPath($nav);
    foreach (['//div[contains(@class,"wc-nav-panel--tools")]', '//details[@data-mobile-nav-group="tools"]'] as $surface) {
        if ($xpath->query($surface.'//a[@href="/system/tools/trailer-loading"]')->length!==($query==='' ? 2 : 0)) throw new RuntimeException('Trailerauslastung must only appear for sysadmins: '.$query);
        if ($xpath->query($surface.'//a[@href="/system/tools/route-distance"]')->length!==($query==='restricted=1'?0:2)) throw new RuntimeException('Entfernungsberechnung permission must match route access');
        foreach (['excel-compare','fuel-table','exchange-rates','european-holidays'] as $slug) {
            if ($xpath->query($surface.'//a[@href="/system/tools/'.$slug.'"]')->length!==2) throw new RuntimeException('Other Tools entries must remain: '.$slug);
        }
    }
}
echo "submenu navigation tests passed\n";

$preview=App\Views\TenantWorkspaceRenderer::render(['id'=>1]);
if (!str_contains($preview,'disabled') || !str_contains($preview,'WZ') || str_contains($preview,'<form') || str_contains($preview,'data-tenant-workspace')) throw new RuntimeException('Inactive tenant preview must be visible without switching behavior');
