<?php
declare(strict_types=1);
require __DIR__.'/tender_portal_bootstrap.php';
function page_start(string $title,string $subtitle=''): void {echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js"></script></head><body class="wc-design-system"><main class="uk-container"><h1>'.e($title).'</h1><p>'.e($subtitle).'</p>';}
function page_end(): void {echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
if(!empty($_GET['form_demo'])){
 $edit=false;$tenant=1;$id=0;$fields=[];$customer=['id'=>1,'name'=>'Musterunternehmen mit langem Firmennamen','number'=>'K000001','city'=>'Wien','zip'=>'1010'];$contacts=[['id'=>1,'name'=>'Mustermann, Maximilian','subline'=>'Disposition · maximilian@example.invalid']];$contactsReady=true;$portals=[['id'=>1,'name'=>'Unternehmensportal','url'=>'https://portal.example.invalid','is_active'=>1]];
 $row=['title'=>'Synthetische Ausschreibung mit langem Titel für die Portalprüfung','description'=>'Technische Darstellungskontrolle ohne Speicherung.','status_code'=>'draft','priority_code'=>'normal','submission_deadline'=>'2026-10-20 15:00:00'];
 $categories=[''=>'Ohne Kategorie','annual'=>'Jahresausschreibungen','project'=>'Projektausschreibungen','spot'=>'Spot-Ausschreibung'];$statuses=['draft'=>'Entwurf','not_offered'=>'Nicht angeboten'];$portalData=['tender_link'=>'https://portal.example.invalid/ausschreibung','portal_username'=>'synthetische-kennung-mit-laengerem-namen','has_password'=>true];
 require __DIR__.'/../../app/Views/tenancy/tender-form.php';return;
}
$pdo=portalFixture();$service=new App\Services\TenderPortalService();$id=$service->save($pdo,portalInput(),1);
$record=[];$error='';$query='';$dueOnly=false;$listing=$service->listing($pdo);$users=$service->users($pdo);$canEdit=true;$canReveal=true;$currentUserId=1;
if(!empty($_GET['tenant_demo'])){
 $tenant=1;
 $portalFields=static function(string $action,array $row=[]):string{$fields=App\Tenancy\PermissionFormContext::sign(['actor'=>1,'tenant'=>1,'workspace'=>'synthetic','type'=>'tender_portal_'.$action,'subject'=>(int)($row['id']??0),'revision'=>(int)($row['revision']??0)],'synthetic-browser-only-key');$out='';foreach($fields as $key=>$value)$out.='<input type="hidden" name="'.e($key).'" value="'.e($value).'">';return $out;};
}
require __DIR__.'/../../app/Views/tenders/portals/index.php';
