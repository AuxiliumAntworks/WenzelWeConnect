<?php
declare(strict_types=1);
// Synthetic full-view fixture. No application bootstrap, environment file or external integrations.
require dirname(__DIR__,2).'/vendor/autoload.php';
session_name('offerCreationTemplatePreview');session_start();
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function selected(mixed $a,mixed $b):string{return (string)$a===(string)$b?' selected':'';}
function checked(mixed $v):string{return $v?' checked':'';}
function current_user_is_superadmin():bool{return false;}
function editorjs_plain_text(string $v):string{return strip_tags($v);}
function csrf_field():string{$_SESSION['csrf']??=bin2hex(random_bytes(24));return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">';}
function alert_saved():void{if(isset($_GET['saved']))echo '<p role="status">Synthetischen Formularstand gespeichert und neu geladen.</p>';}
function page_back_action(string $url,string $label='Zurück'):void{$GLOBALS['fixture_back']=[$url,$label];}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).' · isolierte Vorschau</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/company-picker.css','assets/admin/offer-create-livesearch.css'] as $asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml='';
 if(isset($GLOBALS['fixture_back']))$headerAsideHtml=App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
 $source=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($source,"echo '<header class=\"w-page-hero");$end=strpos($source,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($source,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/company-picker.js"></script></body></html>';}
$id=isset($_GET['edit'])?7:0;$offerReturnTo='/system/offers?q=muster&page=1&per_page=100&offer_company_id=0';
$offer=['offer_number'=>'TEST26-001','offer_company_id'=>1,'customer_id'=>1,'customer_contact_id'=>11,'customer_address_id'=>0,'template_id'=>$id?101:0,'title'=>'Prüfangebot','project_name'=>'','status'=>'draft','currency'=>'EUR','offer_date'=>'2026-10-13','valid_until'=>'2026-10-27','customer_reminder_days'=>0,'sales_reminder_days'=>7,'customer_note'=>'','internal_note'=>'','ai_assistant_note'=>'','load_securing_mode'=>'customer','load_securing_requirements'=>'','show_load_securing'=>0];
if(isset($_GET['saved'])&&!empty($_SESSION['saved'])){$offer=array_replace($offer,$_SESSION['saved']);$id=7;}
if(isset($_GET['historical']))$offer['template_id']=0;
$creationTemplatePrevious=(int)$offer['template_id'];
$validFromEnabled=!isset($_GET['baseline']);$offer['valid_from']??=isset($_GET['filled'])?'2027-01-01':'';
$offerFormMessage='';
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 if(!hash_equals((string)($_SESSION['csrf']??''),(string)($_POST['csrf']??''))){http_response_code(403);exit('CSRF');}
 $offer=App\Services\OfferCreationTemplatePostback::values($offer,$_POST);
 if(!in_array((int)($offer['template_id']??0),[101,102],true)){$offerFormMessage='Bitte eine Vorlage auswählen: Jahresofferte oder Tagespreisofferte. Ihre Eingaben bleiben erhalten.';http_response_code(422);}
 else{$_SESSION['saved']=$offer;header('Location: /system/offers/create?edit=1&saved=1');exit;}
}
$offerMailImportNotice=$offerMailImportError=$offerMailMessageId=$offerMailFolderId=$offerMailSubject='';$offerMailConnectionId=$offerMailMailboxId=0;
$offerCompanies=[['id'=>1,'name'=>'Wenzel Logistics GmbH','number_prefix'=>'TEST','number_preview'=>'TEST26-001','service_scope'=>'all']];
$customers=[['id'=>1,'name'=>isset($_GET['long'])?'Synthetische Internationale Transport- und Handelsgesellschaft mit sehr langem Firmennamen GmbH':'Synthetisches Unternehmen','main_customer_number'=>'TEST-1','city'=>'Wien','zip'=>'1010','internal_note'=>'']];
$contacts=[['id'=>11,'customer_id'=>1,'customer_address_id'=>0,'first_name'=>'Anna','last_name'=>'Muster','name'=>'Anna Muster','email'=>'anna@example.invalid','position'=>'Disposition','department'=>'Transport','phone'=>'+43 000 000','mobile'=>'','receive_email'=>1]];
$wenzelOfferContactRoles=['processor'=>['label'=>'Innendienst','required'=>true,'contacts'=>[['id'=>21,'name'=>'Synthetische Bearbeiterin mit langem Nachnamen','email'=>'intern@example.invalid']]],'sales'=>['label'=>'Kundenbetreuer','required'=>false,'contacts'=>[]],'dispatcher'=>['label'=>'Disponenten','required'=>false,'multiple'=>true,'contacts'=>[]]];
$canManageSales=true;$assignedWenzelContacts=['processor'=>[21],'sales'=>[],'dispatcher'=>[]];$assignedWenzelPdf=[];$contactPdfRoles=['area_lead'=>0];$offerContactDepartments=['options'=>[],'selected'=>[],'derivations'=>[]];$dispatcherDerivations=$derivedAreaLeadContexts=$derivedOrderMailContexts=$hiddenOrderMails=$ownerUsers=[];$bookingFallbackText='Wird bei Beauftragung bekanntgegeben.';$orderMailPdfEnabled=true;
$hasCustomerAddress=true;$branchAddresses=[];$addressScheduleHints=[];$templates=[['id'=>1,'name'=>'Standardangebot']];
$creationTemplateChoices=[['id'=>101,'pdf_layout_key'=>'annual','label'=>'Jahresofferte','is_active'=>1],['id'=>102,'pdf_layout_key'=>'daily','label'=>'Tagespreisofferte','is_active'=>1]];
$offerFormStatusOptions=['draft'=>'Entwurf'];$offerFormStatusKey='draft';$customerReminderDefaultDays=0;$salesReminderDefaultDays=7;$offerSalesPotential=['ready'=>true,'amount'=>'','period'=>'year','closing_probability'=>null];
if(isset($_GET['empty'])){$offer['title']='';$offer['customer_id']=0;$offer['customer_contact_id']=0;$customers=$contacts=[];$assignedWenzelContacts['processor']=[];}
if(isset($_GET['error'])){$offerFormMessage='Bitte eine PDF-Vorlage auswählen. Ihre Eingaben bleiben erhalten.';$offer['title']='Langes Angebot mit bereits erfassten Daten';$offer['template_id']=102;}
if(isset($_GET['inactive']))$creationTemplateChoices[0]['is_active']=0;
if(isset($_GET['before'])){unset($creationTemplateChoices);$reference=getenv('OFFER_TEMPLATE_BEFORE_ROOT');require $reference.'/app/Views/offers/form.php';}
else require dirname(__DIR__,2).'/app/Views/offers/form.php';
