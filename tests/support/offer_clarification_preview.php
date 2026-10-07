<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);
spl_autoload_register(static function(string $class)use($root):void{if(str_starts_with($class,'App\\')){$p=$root.'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($p))require_once $p;}});
require_once $root.'/app/Helpers/helpers.php';
$_SESSION=['csrf_token'=>'synthetic-clarification-only'];
function page_start(string $title,string $subtitle=''):void{echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body><main class="uk-container"><h1>'.e($title).'</h1><p>'.e($subtitle).'</p>';}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
function clarificationPreview(string $state,bool $reference=false):string{
 $operation='pdf.send';$offer=['offer_number'=>'AN-SYNTHETISCH-2026-123456','approval_status'=>'not_requested'];$tenant=1;$id=1;$forms=$approvers=$rows=$reconcileForms=$approvalNotifications=$sentNotifications=$sentLeadEvents=[];$customerSendAllowed=true;$deliveryFeedback=[];$deliveryResult=null;
 $_GET=['result'=>'sent','follow_up'=>'none'];
 if($state==='archive'){$deliveryResult='sent';$deliveryFeedback=['mail_followup_error'=>1,'pdf_archive_error'=>1];}
 if($state==='followup'){$deliveryResult='sent';$deliveryFeedback=['mail_followup_error'=>1];}
 if($state==='failed'){$_GET['result']='failed';$deliveryResult='failed';}
 if($state==='forged'){$_GET['result']='failed';$_GET['mail_followup_error']='1';$deliveryResult='sent';}
 $deliveries=[['id'=>1,'status'=>$state==='failed'?'failed':'sent','subject'=>'Unveränderter Angebotsbetreff für die internationale Logistikgesellschaft mit einer langen Bezeichnung','recipient'=>'synthetic@example.invalid','created_at'=>'2026-10-06 12:30:00','completed_at'=>'2026-10-06 12:35:00','reconciliation'=>'confirmed_sent','reconciled_by_name'=>'Synthetische Prüfung','reconciliation_reason'=>'Technischer Nachweis mit synthetischen Daten.']];
 if($state==='empty'){$deliveries=[];$_GET=[];}
 if($state==='review'){$_GET=[];$deliveries[0]['status']='uncertain';$deliveries[0]['reconciliation']=null;$reconcileForms=[1=>['confirmed_sent'=>['context'=>'synthetic-context','signature'=>'synthetic-signature'],'confirmed_failed'=>['context'=>'synthetic-context','signature'=>'synthetic-signature']]];}
 ob_start();require $reference?__DIR__.'/OfferClarificationViewReference.php':$GLOBALS['root'].'/app/Views/tenancy/offer-operation.php';return ob_get_clean();
}
if(PHP_SAPI!=='cli')echo clarificationPreview((string)($_GET['state']??'success'),($_GET['reference']??'')==='1');
