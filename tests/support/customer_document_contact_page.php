<?php
// Synthetic visual fixture; never reads .env or application bootstrap.
declare(strict_types=1);
spl_autoload_register(static function(string $class):void {if(str_starts_with($class,'App\\')) require_once dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
function e($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function selected($a,$b):string{return (string)$a===(string)$b?' selected':'';}
function csrf_field():string{return '<input type="hidden" name="csrf" value="synthetic-only">';}
function page_back_action($url,$label):void{$GLOBALS['back']=[$url,$label];}
function page_start($title,$subtitle):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
 foreach(['/vendor/uikit/uikit.min.css','/assets/design-system/wc-design-system.css','/assets/admin/admin-pro.css','/assets/admin/company-picker.css'] as $css)echo '<link rel="stylesheet" href="'.$css.'">';
 echo '<script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/company-picker.js"></script></head><body class="wc-design-system"><main class="uk-container"><header class="wc-page-header"><div><h1>'.e($title).'</h1><p>'.e($subtitle).'</p><a class="wc-page-header__back" href="'.e($GLOBALS['back'][0]).'">'.e($GLOBALS['back'][1]).'</a></div></header>';
}
function page_end():void{echo '</main></body></html>';}
$document=['id'=>1,'document_number'=>'TEST-001','customer_id'=>1,'customer_contact_id'=>0,'offer_id'=>0,'offer_company_id'=>1,'title'=>'Synthetisches Anschreiben','subject'=>'Synthetischer Briefbetreff','document_date'=>'2026-10-14','body_html'=>'<p>Guten Tag,</p><p>Dies ist eine isolierte Prüfung mit synthetischen Daten.</p><p>{user.name}</p><p>{user.signature}</p>','created_by_name'=>'Anna Beispiel','responsible_user_id'=>isset($_GET['selected'])?2:null];
$offerCompanies=[['id'=>1,'name'=>'Testunternehmen GmbH','number_prefix'=>'TEST']];
$selectedCustomer=['name'=>'Testkunde mit langem Unternehmensnamen GmbH','main_customer_number'=>'TEST-100','city'=>'Graz','zip'=>'8010'];$selectedContact=$selectedOffer=null;
$errors=isset($_GET['error'])?['Der Ansprechpartner wurde inzwischen geändert. Bitte das Anschreiben neu laden.']:[];
$uploads=$versions=$selectedAttachmentIds=[];$documentResponsibleReady=true;$responsibleOriginal=(string)($document['responsible_user_id']??'');
$responsibleUsers=[['id'=>1,'name'=>'Beispiel, Anna','email'=>'anna@example.invalid','status'=>'active'],['id'=>2,'name'=>isset($_GET['long'])?'Mustermann mit besonders langem Doppelnamen, Maximilian Alexander':'Mustermann, Max','email'=>isset($_GET['long'])?'maximilian.alexander.mustermann@example.invalid':'max@example.invalid','status'=>'active']];
require dirname(__DIR__,2).'/app/Views/documents/edit.php';
