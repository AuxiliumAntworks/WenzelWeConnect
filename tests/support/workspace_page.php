<?php
declare(strict_types=1);
function e(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function csrf_token():string{return 'workspace-test-csrf';}
$tenant=1;$workspace='test-workspace';$version='test';
?><!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/admin/navigation-panel.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></head><body class="wc-design-system"><nav class="uk-navbar-container w-top"><div class="uk-container w-container" uk-navbar><div class="uk-navbar-left"><a class="uk-navbar-item uk-logo" href="/system/test-workspace">WeConnect</a></div><div class="uk-navbar-right"><ul class="uk-navbar-nav"><li><a href="/system/test-workspace">Dashboard</a></li><li><a href="/system/test-workspace">Kunden</a></li><li><a href="/system/test-workspace">Leads</a></li><li><a href="/system/test-workspace">Angebote</a></li></ul><?php require __DIR__.'/../../app/Views/workspace/search-trigger.php'; ?></div></div></nav><main class="uk-container w-container"><header><h1>WeConnect · Testarbeitsplatz</h1></header>
<?php require __DIR__.'/../../app/Views/workspace/shell.php'; ?>
<table class="uk-table uk-table-divider"><tbody>
<tr id="lead-row" data-row-link="/system/leads/show?id=1"><td>Telefonat Musterkunde</td><td><a href="/system/leads/show?id=1">Lead öffnen</a></td></tr>
<tr id="contact-row" data-row-link="/system/customer-contact/edit?customer_id=1&amp;id=2"><td>Anna Muster</td><td><a href="/system/customer-contact/edit?customer_id=1&amp;id=2">Kontakt öffnen</a></td></tr>
<tr id="offer-row" data-row-link="/system/offers/show?id=3"><td>Angebot A-100</td><td><a href="/system/offers/show?id=3">Angebot öffnen</a></td></tr>
<tr id="tender-row" data-row-link="/system/tenders/show?id=4"><td>Ausschreibung Herbst</td><td><a href="/system/tenders/show?id=4">Ausschreibung öffnen</a></td></tr>
</tbody></table>
<?php require __DIR__.'/../../app/Views/workspace/today.php'; ?>
</main></body></html>
