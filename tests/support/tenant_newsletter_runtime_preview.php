<?php
declare(strict_types=1);
namespace App\Auth {final class Auth {
 public static function user():array{return ['id'=>1,'name'=>'Synthetischer Administrator'];}
 public static function can(string $permission):bool{return false;}
 public static function isSuperadmin(int $id=0):bool{return false;}
 public static function isSysadmin(int $id=0):bool{return false;}
 public static function isViewAsActive():bool{return false;}
 public static function isImpersonating():bool{return false;}
}}
namespace App\Core {final class Database {
 public static function optionalPdo():?\PDO{return null;}
 public static function pdo():\PDO{
  static $pdo=null;if($pdo)return $pdo;
  $pdo=new \PDO('sqlite::memory:',null,null,[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION]);
  $pdo->exec("CREATE TABLE users(id INTEGER,status TEXT); CREATE TABLE roles(id INTEGER,code TEXT,name TEXT); CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER); CREATE TABLE app_tenants(id INTEGER); CREATE TABLE tenant_m365_sender_grants(tenant_id INTEGER); INSERT INTO users VALUES(1,'active'); INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'); INSERT INTO user_roles VALUES(1,1); INSERT INTO app_tenants VALUES(1)");
  return $pdo;
 }
}}
namespace App\Help {final class HelpService {public static function canView(?array $user=null):bool{return false;}}}
namespace {
if(PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)){http_response_code(404);exit;}
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);exit;}
$root=dirname(__DIR__,2);$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(preg_match('~^/(assets|vendor)/~',$path)){
 $file=realpath($root.'/public'.$path);$pub=realpath($root.'/public');
 if(!$file||!str_starts_with($file,$pub.'/')||!is_file($file)){http_response_code(404);exit;}
 $mime=['css'=>'text/css','js'=>'text/javascript','svg'=>'image/svg+xml','woff2'=>'font/woff2','woff'=>'font/woff','ttf'=>'font/ttf','png'=>'image/png'];header('Content-Type: '.($mime[pathinfo($file,PATHINFO_EXTENSION)]??'application/octet-stream'));readfile($file);exit;
}
spl_autoload_register(static function(string $c)use($root):void{if(str_starts_with($c,'App\\')){ $file=$root.'/app/'.str_replace('\\','/',substr($c,4)).'.php';if(is_file($file))require_once $file;}});
require $root.'/app/Helpers/helpers.php';require $root.'/app/Helpers/admin.php';
$_ENV['APP_ENV']='local';$_SESSION=[];
$_GET['template_id']=1;
$campaign=null;
$preset='company_presentation';
$contact=['email'=>'office@example.test','first_name'=>'','last_name'=>'','company_name'=>'Musterunternehmen für internationale Transporte und Logistik','country_code'=>'AT','language_code'=>'de','department'=>'','custom_fields'=>['briefanrede'=>'Sehr geehrte Damen und Herren']];
$campaignPreset=['title'=>'Unternehmensvorstellung · '.$contact['company_name'],'subject'=>'Unsere Vorstellung','blocks'=>[['type'=>'heading','text'=>'Vorstellung','url'=>'']],'system_customer_id'=>1,'system_customer_contact_id'=>0,'system_lead_id'=>0,'direct_recipients'=>'office@example.test','direct_recipient_context'=>[$contact]];
$flash=['type'=>'success','message'=>'Die Firmenvorstellung ist vorbereitet. Der Mail-Lead wird erst bei Übergabe an die Versandqueue angelegt.'];
$lists=$images=$globalAttachments=$senderContacts=[];
$senderUser=['id'=>10,'name'=>'Test Benutzer','email'=>'test@example.test'];
$weconnectSender=['name'=>'Test System','email'=>'system@example.test'];
$canSelectSystemRecipient=true;
$globalAttachmentsAvailable=true;
$previewHtml='';
$presentationOnly=($_GET['tenant']??'gm')==='gm';
$ownNewsletterTenant=$presentationOnly;
$personalSenderAvailable=true;
$dispatchTypes=$presentationOnly?['presentation']:array_keys(\App\Tenancy\TenantNewsletterPolicy::TYPES);
$newsletterFormFields=['newsletter_context'=>'synthetic','newsletter_signature'=>'synthetic'];
$view=$_GET['view']??'campaign-edit';
if(!in_array($view,['campaign-edit','template-edit','templates','index','settings'],true)){http_response_code(404);exit;}
$template=['id'=>1,'name'=>'Eigene Firmenvorstellung','category'=>'presentation','design_style'=>'info_mail','description'=>'Für persönliche Erstkontakte','subject'=>'Unsere Vorstellung','preview_text'=>'','blocks'=>[['type'=>'text','text'=>'<p>{briefanrede},</p><p>wir stellen Ihnen unser Unternehmen vor.</p>']]];
$templates=[$template];$isNew=false;
$queue=['pending'=>0,'ready'=>0,'sent_last_hour'=>0,'hourly_limit'=>100,'scheduled_campaigns'=>0];$campaigns=[];
$mailWidth=640;$columnGap=20;$twoColumnBackgroundColor='#F2F4F6';$twoColumnRatios=[['key'=>'50_50','label'=>'50/50','left'=>50,'right'=>50]];
$settings=['hourly_limit'=>100,'batch_size'=>10,'status_recipient_email'=>'status@example.test','mail_width'=>640,'column_gap'=>20,'two_column_background_color'=>'#F2F4F6','two_column_ratios'=>'30/70, 50/50, 70/30','two_column_text_padding_top'=>20,'two_column_text_padding_bottom'=>20,'two_column_text_padding_outer'=>20,'show_logo'=>false,'header_title'=>'','header_text'=>'','footer_text'=>'','company_presentation_subject'=>'Unsere Vorstellung','company_presentation_body'=>'<p>Wir stellen Ihnen unser Unternehmen vor.</p>','info_header_text'=>'','info_footer_text'=>''];
$attachmentCategories=[];$cronKeyConfigured=true;
$viewRoot=isset($_GET['baseline'])?(getenv('WECONNECT_NEWSLETTER_BASELINE')?:$root):$root;
require $viewRoot.'/app/Views/newsletters/'.$view.'.php';
}
