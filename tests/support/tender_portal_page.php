<?php
declare(strict_types=1);
require __DIR__.'/tender_portal_bootstrap.php';
function page_start(string $title,string $subtitle=''): void {echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js"></script></head><body class="wc-design-system"><main class="uk-container"><h1>'.e($title).'</h1><p>'.e($subtitle).'</p>';}
function page_end(): void {echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
$pdo=portalFixture();$service=new App\Services\TenderPortalService();$id=$service->save($pdo,portalInput(),1);
$record=[];$error='';$query='';$dueOnly=false;$listing=$service->listing($pdo);$users=$service->users($pdo);$canEdit=true;$canReveal=true;$currentUserId=1;
require __DIR__.'/../../app/Views/tenders/portals/index.php';
