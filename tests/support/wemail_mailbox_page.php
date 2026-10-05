<?php
declare(strict_types=1);
namespace App\Auth {final class Auth{static function can($p):bool{return true;}}}
namespace App\Tenancy {final class OfferReadMode{static function enabled():bool{return false;}}}
namespace {
 spl_autoload_register(static function($c){if(str_starts_with($c,'App\\')){$f=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($c,4)).'.php';if(is_file($f))require $f;}});
 require dirname(__DIR__,2).'/app/Helpers/helpers.php';session_start();date_default_timezone_set('Europe/Vienna');
 function page_back_action($href,$label='Zurück'){ $GLOBALS['back']=[$href,$label]; }
 function page_start($title,$subtitle=''){
 echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
 echo '<body class="wc-design-system"><main class="uk-container w-container"><header class="wc-page-header"><div class="wc-page-header__content"><h1 class="wc-page-header__title">'.e($title).'</h1><p>'.e($subtitle).'</p></div>';
 if(isset($GLOBALS['back']))echo App\Admin\Ui::button($GLOBALS['back'][1],$GLOBALS['back'][0],'secondary','arrow-left');echo '</header>';
 }
 function page_end(){echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
 if(is_file(dirname(__DIR__,2).'/public'.parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)))return false;
 $path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
 $message=['id'=>'synthetic','subject'=>isset($_GET['long'])?str_repeat('Langer Betreff einer Ausschreibung mit vielen Transportrelationen ',5):'Synthetisches Ergebnis','from'=>['emailAddress'=>['name'=>'Absender','address'=>'synthetic@example.invalid']],'toRecipients'=>[['emailAddress'=>['name'=>'Synthetischer Kunde','address'=>'recipient@example.invalid']]],'sentDateTime'=>'2026-10-05T08:00:00Z','receivedDateTime'=>'2026-10-05T08:00:00Z','bodyPreview'=>'Unser Ergebnis steht in dieser Mail.','body'=>['contentType'=>'text','content'=>'Unser Ergebnis steht in dieser Mail. Es sind keine Anhänge erforderlich.'],'isRead'=>true];
 if($path==='/mail'){
 $query=[];$selection=[];$baseQuery=['connection_id'=>1,'mailbox_id'=>1];$connectionId=1;$mailboxId=1;$folderId=$_GET['folder']??'inbox';$folderName=$visibleFolderName=$folderId==='drafts'?'Entwürfe':($folderId==='sentitems'?'Gesendete Elemente':'Posteingang');$mailboxAddress='synthetic@example.invalid';$mailbox=['id'=>1];$q='';$onlyAttachments=false;$error='';$pagination=['page'=>1,'per_page'=>25];$hasNextPage=false;$userId=1;$folders=[['id'=>'sentitems','displayName'=>'Gesendete Elemente']];$rows=[$message];$existing=[];$message['isDraft']=$folderId==='drafts';$selectedMessage=$message;$selectedMessageId='synthetic';$senderAvatars=['synthetic@example.invalid'=>['class'=>'','label'=>'Synthetischer Kontakt']];$messageAttachments=[];$messageLoadError=$inlineImageLoadError=$attachmentLoadError='';$resultMailAvailable=true;

 $mailboxId=(int)($_GET['mailbox_id']??1);$connectionId=$mailboxId===3?2:1;
 $catalog=[];
 foreach([1=>'Persönliches Postfach',2=>'Sales',3=>str_repeat('Langer Postfachname ',8)] as $id=>$name){$catalog[]=['id'=>$id,'connection_id'=>$id===3?2:1,'connection_status'=>'connected','can_read'=>1,'is_enabled'=>1,'granted_scopes'=>'Mail.Read Mail.Read.Shared','mailbox_type'=>$id===1?'personal':'shared','mailbox_address'=>$id===1?'personal@example.invalid':'sales'.$id.'@example.invalid','display_name'=>$name,'connection_email'=>$id===3?'zweites-konto@example.invalid':'personal@example.invalid'];}
 if(isset($_GET['single']))$catalog=array_slice($catalog,0,1);
 if(isset($_GET['empty']))$catalog=[];
 $selection=['mailboxes'=>$catalog,'connection_id'=>$connectionId,'mailbox_id'=>$mailboxId];
 $mailboxChoices=App\Services\WeMailMailboxNavigation::choices($selection);
 $mailboxAddress=$catalog[$mailboxId-1]['mailbox_address']??'Kein Postfach verbunden';
 $baseQuery=['connection_id'=>$connectionId,'mailbox_id'=>$mailboxId];
 $folderId=$_GET['folder_id']??'inbox';$folders=[['id'=>'inbox','displayName'=>'Posteingang'],['id'=>'sentitems','displayName'=>'Gesendete Elemente']];
 if(isset($_GET['error']))$error='Microsoft-Zugriff vorübergehend nicht verfügbar.';
 if(isset($_GET['empty'])){$rows=[];$selectedMessage=null;$folders=[];}
 require isset($_GET['before'])?dirname(__DIR__,2).'/baseline/app/Views/mail/inbox.php':dirname(__DIR__,2).'/app/Views/mail/inbox.php';return;
 }
 http_response_code(404);
}
