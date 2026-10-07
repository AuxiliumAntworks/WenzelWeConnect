<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);
spl_autoload_register(static function(string $class)use($root):void{if(str_starts_with($class,'App\\')){$p=$root.'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($p))require_once $p;}});
require_once $root.'/app/Helpers/helpers.php';
$_SESSION=['csrf_token'=>'synthetic-form-csrf'];
function page_start(string $title,string $subtitle=''):void{echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body><main class="uk-container"><h1>'.e($title).'</h1><p>'.e($subtitle).'</p>';}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
function alert_saved():void{}
function selected(mixed $a,mixed $b):string{return (string)$a===(string)$b?' selected':'';}
function renderMailForm(array $data,bool $reference=false):string{extract($data);ob_start();require $reference?__DIR__.'/OfferMailFormViewReference.php':dirname(__DIR__,2).'/app/Views/offers/send-mail.php';return ob_get_clean();}
function mailFormPreviewData():array{
 return ['mailMode'=>'pdf','id'=>1,'tenant'=>1,'offer'=>['offer_number'=>'AN-TEST-1','customer_name'=>'Synthetische Internationale Logistikgesellschaft mbH – Niederlassung Österreich'],
 'transportLabel'=>'Microsoft Graph OAuth / Systemmail-Adresse','senderOptions'=>[['id'=>801,'display_name'=>'Versandteam Österreich','mailbox_address'=>'sender@example.invalid','mailbox_type'=>'shared','connection_email'=>'actor@example.invalid']], 'senderSelected'=>['id'=>801],
 'toDefault'=>'customer@example.invalid','ccDefault'=>'contact@example.invalid','archiveBcc'=>'archive@example.invalid','replyToDefault'=>'reply@example.invalid','subjectDefault'=>'Unser Angebot AN-TEST-1','bodyDefault'=>'Sehr geehrte Damen und Herren,\n\nanbei das Angebot.','userCopyEnabled'=>true,'userCopyPrefix'=>'Kundenmail: ',
 'logs'=>[['created_at'=>'2026-10-06 12:30:00','to_email'=>'customer@example.invalid','subject'=>'Gespeicherter Betreff','status'=>'sent','user_name'=>'Synthetischer Benutzer','from_email'=>'historical@example.invalid','reply_to_email'=>'reply@example.invalid','error_message'=>'']],
 'mailForm'=>['context'=>'synthetic-context','signature'=>'synthetic-signature']];
}
if(PHP_SAPI!=='cli'){$data=mailFormPreviewData();if(($_GET['state']??'')==='empty'){$data['logs']=[];$data['senderOptions']=[];$data['senderSelected']=null;$data['toDefault']='';$data['ccDefault']='';$data['bodyDefault']='';}
if(($_GET['state']??'')==='uncertain'){$data['logs'][0]['status']='uncertain';$data['logs'][0]['reconcile_url']='/system/offers/send-mail?id=1&tenant=1&review_delivery=1';}
echo renderMailForm($data,($_GET['reference']??'')==='1');}
