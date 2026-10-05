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
 $path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
 if($path==='/system/tenders/customer-search'){
  header('Content-Type: application/json');$q=mb_strtolower((string)($_GET['q']??''));
  $companies=[['id'=>1,'name'=>'Synthetische Firma GmbH','number'=>'10001','city'=>'Graz','zip'=>'8010'],['id'=>2,'name'=>'Zweites Unternehmen International mit einem sehr langen Firmennamen GmbH','number'=>'10002','city'=>'Wien','zip'=>'1010']];
  echo json_encode(['items'=>array_values(array_filter($companies,fn($c)=>str_contains(mb_strtolower(implode(' ',$c)),$q)))]);return;
 }
 if($path==='/system/tenders/show'){
 page_start('Synthetische Ausschreibung',(($_GET['step']??'5')==='2'?'Schritt 2 · Originaldokumente':'Schritt 5 · Ergebnisdokumente'));
 echo '<div class="uk-alert-success">1 Dokument(e) hochgeladen.</div><a href="/fixture.eml">Gesendete Mail - Synthetisches Ergebnis.eml</a>';page_end();return;
 }
 if($path==='/fixture.eml'){header('Content-Type: message/rfc822');echo "From: synthetic@example.invalid\r\nDate: Mon, 05 Oct 2026 10:00:00 +0200\r\n\r\nSynthetisches Ergebnis";return;}
 $group=$_GET['group']??'final';
 $tenant=1;$source=['connection_id'=>1,'mailbox_id'=>1,'message_id'=>'synthetic','folder_id'=>$_GET['folder_id']??'inbox'];
 $message=['id'=>'synthetic','subject'=>isset($_GET['long'])?str_repeat('Langer Betreff einer Ausschreibung mit vielen Transportrelationen ',5):'Synthetisches Ergebnis','from'=>['emailAddress'=>['name'=>'Absender','address'=>'synthetic@example.invalid']],'toRecipients'=>[['emailAddress'=>['name'=>'Synthetischer Kunde','address'=>'recipient@example.invalid']]],'sentDateTime'=>'2026-10-05T08:00:00Z','receivedDateTime'=>'2026-10-05T08:00:00Z','bodyPreview'=>'Unser Ergebnis steht in dieser Mail.','body'=>['contentType'=>'text','content'=>'Unser Ergebnis steht in dieser Mail. Es sind keine Anhänge erforderlich.'],'isRead'=>true];
 if($path==='/mail'){
 $query=[];$selection=[];$baseQuery=['connection_id'=>1,'mailbox_id'=>1];$connectionId=1;$mailboxId=1;$folderId=$_GET['folder']??'inbox';$folderName=$visibleFolderName=$folderId==='drafts'?'Entwürfe':($folderId==='sentitems'?'Gesendete Elemente':'Posteingang');$mailboxAddress='synthetic@example.invalid';$mailbox=['id'=>1];$q='';$onlyAttachments=false;$error='';$pagination=['page'=>1,'per_page'=>25];$hasNextPage=false;$userId=1;$folders=[['id'=>'sentitems','displayName'=>'Gesendete Elemente']];$rows=[$message];$existing=[];$message['isDraft']=$folderId==='drafts';$selectedMessage=$message;$selectedMessageId='synthetic';$senderAvatars=['synthetic@example.invalid'=>['class'=>'','label'=>'Synthetischer Kontakt']];$messageAttachments=[];$messageLoadError=$inlineImageLoadError=$attachmentLoadError='';$resultMailAvailable=true;
 require isset($_GET['before'])?dirname(__DIR__,3).'/baseline/app/Views/mail/inbox.php':dirname(__DIR__,2).'/app/Views/mail/inbox.php';return;
 }
 if($_SERVER['REQUEST_METHOD']==='POST'){$_SESSION['fixture_assigned']=true;header('Location: /system/tenders/show?id=1&documents_uploaded=1&'.(($_POST['context']??'')==='synthetic-original'?'step=2':'tab=documents'),true,303);return;}
 $message['isDraft']=isset($_GET['draft']);if($message['isDraft']){unset($message['sentDateTime']);$message['lastModifiedDateTime']='2026-10-05T08:00:00Z';}
 $customerId=(int)($_GET['customer_id']??0);$number=(string)($_GET['tender_number']??'');$customer=$customerId?['id'=>$customerId,'name'=>$customerId===1?'Synthetische Firma GmbH':'Zweites Unternehmen International mit einem sehr langen Firmennamen GmbH','number'=>'1000'.$customerId]:null;
 $q=(string)($_GET['q']??'');$page=(int)($_GET['page']??1);$backUrl='/mail';$error='';
 $choices=['count'=>2,'rows'=>[
 ['id'=>1,'customer_id'=>1,'title'=>isset($_GET['long'])?str_repeat('Langer Ausschreibungstitel mit Laufzeiten und Transportrelationen ',5):'Synthetische Ausschreibung Österreich / Deutschland','customer_name'=>isset($_GET['long'])?str_repeat('Synthetisches Unternehmen International ',5):'Synthetische Firma GmbH','fields'=>['context'=>'synthetic-'.$group,'signature'=>'synthetic']],
 ['id'=>2,'customer_id'=>2,'title'=>'Bereits abgegebene Ausschreibung','customer_name'=>'Synthetische Firma GmbH','fields'=>['context'=>'synthetic-'.$group,'signature'=>'synthetic']]]];
 if($q!==''){$choices['rows']=array_values(array_filter($choices['rows'],fn($r)=>str_contains(mb_strtolower($r['title'].' '.$r['customer_name']),mb_strtolower($q))));$choices['count']=count($choices['rows']);}
 $choices['rows']=array_values(array_filter($choices['rows'],fn($r)=>(!$customerId||$r['customer_id']===$customerId)&&($number===''||(int)ltrim($number,'# ')===$r['id'])));$choices['count']=count($choices['rows']);
 if(isset($_GET['error'])){$error='Der Arbeitsmandant wurde gewechselt. Bitte erneut auswählen.';require dirname(__DIR__,2).'/app/Views/mail/tender-result-error.php';return;}
 require dirname(__DIR__,2).'/app/Views/mail/tender-result.php';
}
