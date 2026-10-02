<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void { if(str_starts_with($class,'App\\'))require dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php'; });
function e(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function csrf_field():string{return '<input type="hidden" name="_csrf" value="synthetic">';}
function page_start(string $title,string $subtitle=''):void {echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js"></script></head><body class="wc-design-system"><main class="uk-container"><h1>'.e($title).'</h1>';}
function page_end():void {echo '</main></body></html>';}
$edit=true;$embedded=false;$tenant=1;$id=1;$fields=['context'=>'synthetic','signature'=>'synthetic'];
$customer=['id'=>1,'name'=>'Synthetisches Musterunternehmen mit langem Unternehmensnamen','number'=>'TEST-001','city'=>'Wien','zip'=>'1010'];
$contacts=[['id'=>1,'name'=>'Maximilian Mustermann mit langem Ansprechpartnernamen','subline'=>'Disposition · maximilian.mustermann@example.invalid','email'=>'maximilian.mustermann@example.invalid'],['id'=>2,'name'=>'Erika Beispiel','subline'=>'Vertrieb · erika@example.invalid','email'=>'erika@example.invalid']];$contactsReady=true;
$processor=['id'=>0,'name'=>''];$portals=[['id'=>1,'name'=>'Unternehmensportal mit langem Portalnamen','url'=>'https://portal.example.invalid','is_active'=>1]];
$row=['title'=>'Synthetische Ausschreibung für die Abgabeart','description'=>'Isolierte Prüfung mit synthetischen Daten.','status_code'=>'draft','priority_code'=>'normal','submission_deadline'=>'2026-10-20 15:00:00','category_code'=>'annual','customer_contact_id'=>1];
$categories=[''=>'Ohne Kategorie','annual'=>'Jahresausschreibungen'];$statuses=['draft'=>'Entwurf'];
$portalData=['portal_id'=>0,'tender_link'=>'https://portal.example.invalid/ausschreibung','portal_username'=>'synthetische-kennung-mit-laengerem-namen','has_password'=>true];
$submissionData=['submission_type'=>in_array($_GET['mode']??'', ['portal','mail','other'],true)?$_GET['mode']:'','submission_email'=>!empty($_GET['empty'])?'':'maximilian.mustermann@example.invalid','expected'=>''];
if(!empty($_GET['empty'])){$contacts=[];$portalData=['portal_id'=>0,'tender_link'=>'','portal_username'=>'','has_password'=>false];}
require dirname(__DIR__,2).'/app/Views/tenancy/tender-form.php';
