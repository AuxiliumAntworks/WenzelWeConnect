<?php
declare(strict_types=1);
namespace App\Core {final class Database {public static function pdo():\PDO{throw new \LogicException('No DB in rendering fixture');}public static function optionalPdo():?\PDO{return null;}}}
namespace {
$testRoot=dirname(__DIR__,2);$_GET=json_decode($argv[1]??'{}',true,512,JSON_THROW_ON_ERROR);
spl_autoload_register(static function(string $c)use($testRoot):void{if(str_starts_with($c,'App\\')){$file=$testRoot.'/app/'.str_replace('\\','/',substr($c,4)).'.php';if(is_file($file))require $file;}});
require $testRoot.'/app/Helpers/helpers.php';require $testRoot.'/app/Helpers/admin.php';$_SESSION=['_csrf'=>'synthetic'];
function page_back_action(string $href,string $label='Zurück'):void{$GLOBALS['fixture_back']=[$href,$label];}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Isolierte Originalmail-Auswahl</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css']as$asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $hasHeaderLogo=false;$compact=false;$kicker='Leads';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';
 $headerAsideHtml=isset($GLOBALS['fixture_back'])?App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']):'';
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
$target=$_GET['target']??'offer_document';$targetOffer=in_array($target,['offer','offer_document']);$targetOfferId=$target==='offer_document'?12:0;
$error=isset($_GET['error_state'])?'Synthetischer Microsoft-Fehler':'';$requestedCustomerId=0;$currentUserId=7;
$connectionId=34;$mailboxId=56;$folderId='folder';$folderName='Posteingang';$q='';$onlyAttachments=false;$connected=!isset($_GET['disconnected']);
$mailbox=['id'=>56,'connection_id'=>34,'mailbox_address'=>'synthetic@example.invalid','display_name'=>'Synthetisches Postfach','mailbox_type'=>'personal'];
$selection=['connection_id'=>34,'mailbox_id'=>56,'folder_id'=>'folder','mailbox'=>$mailbox,'connections'=>[['id'=>34,'display_name'=>'Synthetischer Benutzer','microsoft_email'=>'synthetic@example.invalid']],'mailboxes'=>[$mailbox]];
$folders=[['id'=>'folder','displayName'=>'Posteingang']];$pagination=['per_page'=>25];$paginationHtml='';$existing=[];
$rows=[['id'=>'message','from'=>['emailAddress'=>['name'=>'Synthetische Absenderin','address'=>'sender@example.invalid']],'subject'=>'Originalmail für die Angebotsablage','bodyPreview'=>'Unveränderte Nachricht mit Anlagen für den synthetischen Test.','receivedDateTime'=>'2026-10-19T09:00:00Z','isRead'=>true,'hasAttachments'=>true]];
if(isset($_GET['long'])){$rows[0]['subject']=str_repeat('Lange Nachricht mit Sonderzeichen ÄÖÜ & <Prüfung> ',6);$rows[0]['from']['emailAddress']['name']=str_repeat('Langer Absendername ',5);}
if(isset($_GET['empty']))$rows=[];
if(isset($_GET['tenant'])){
 $source=['identity'=>['actor'=>7,'tenant'=>2,'offer'=>12,'connection'=>34,'mailbox'=>56]];
 $tenantSourceMail=['tenant'=>2,'forms'=>$error===''?['message'=>App\Tenancy\TenantOfferSourceMailForm::sign(['actor'=>7,'tenant'=>2,'workspace'=>'revision'],$source,'message','folder',str_repeat('s',40))]:[],'notice'=>isset($_GET['resume'])?'Diese Mailauswahl stammt aus einer bereits geöffneten Seite. Bitte die ausgewählte Nachricht prüfen und „Mail als Dokument speichern“ erneut bestätigen. Bisher wurde nichts gespeichert.':'','selected'=>isset($_GET['resume'])?'message':''];
}
$root=isset($_GET['baseline'])?getenv('SOURCE_MAIL_BASELINE_ROOT'):$testRoot;
include $root.'/app/Views/mail/lead-inbox.php';
}
