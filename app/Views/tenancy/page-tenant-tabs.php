<?php
// ZM-2b (Nutzerentscheidung 30.11.2026): tenant choice of superadmin pages in the Grundmandant-Kontext „Verwaltung“.
// Same pattern as the design and global variables pages. Expects $pageTenantTabs (array<int,string>), $pageTenant (int)
// and $pageTenantPath (path of the page); renders nothing outside Verwaltung (no tabs).
$pageTenantTabs = $pageTenantTabs ?? [];
if (!\App\Tenancy\TenantRequestContext::base()) return;
if ($pageTenantTabs === []) { echo \App\Admin\Ui::alert('In der Verwaltung zeigt diese Seite die Daten eines Mandanten, in dem Sie aktives Mitglied sind. Für Ihr Konto ist keine Mitgliedschaft hinterlegt.', 'warning', 'Kein Mandant'); return; }
?>
<div class="w-tabs-shell"><nav class="w-tabs-nav wc-tenant-switcher" aria-label="Mandant"><?php foreach ($pageTenantTabs as $tabTenant => $tabName): ?><a class="w-tab-button" href="<?= e($pageTenantPath.'?tenant='.(int)$tabTenant) ?>" <?= (int)$tabTenant === (int)($pageTenant ?? 0) ? 'aria-current="page"' : '' ?>><?= e($tabName) ?></a><?php endforeach; ?></nav></div>
