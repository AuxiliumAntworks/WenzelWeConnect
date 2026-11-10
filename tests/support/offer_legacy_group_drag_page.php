<?php
declare(strict_types=1);
namespace App\Auth {
// The HTTP fixture uses a synthetic session; mutation services still check real database roles.
final class Auth {public static function can(string $p): bool{return true;}public static function requirePermission(string $p): void{}public static function user(): array{return ['id'=>1,'name'=>'Synthetischer Sysadmin'];}}
}
namespace {
require dirname(__DIR__,2).'/vendor/autoload.php';
use App\Core\Database;
use App\Services\OfferServiceGroupService as Groups;
use App\Services\OfferServiceGroupPolicy as Policy;
use App\Services\OfferServiceGroupViewData;
use App\Services\OfferBlockOrderingService;
use App\Views\ViewRenderer;
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-groupdrag';
if(is_link($runtime)||fileowner($runtime)!==$uid||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Testinstanz fehlt.');
$db=trim(file_get_contents($runtime.'/ui-database'));if(!preg_match('/^weconnect_servicegroups_[a-f0-9]+$/D',$db))throw new RuntimeException('Keine Testdatenbank.');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$db.';charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
(new \ReflectionProperty(Database::class,'pdo'))->setValue(null,$pdo);
$_ENV['OFFER_SERVICE_GROUPS']='1';$_ENV['TENANT_OFFER_READS']='0';
session_start();$_SESSION['csrf']??=bin2hex(random_bytes(24));
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function current_user_id():int{return 1;}
function require_login():void{}
function csrf_field():string{return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">';}
function csrf_check():void{if(!hash_equals($_SESSION['csrf'],(string)($_POST['csrf']??''))){http_response_code(403);exit('CSRF');}}
function alert_saved():void{}
function selected(mixed $a,mixed $b):string{return (string)$a===(string)$b?' selected':'';}
function checked(bool $v):string{return $v?' checked':'';}
function page_back_action(string $href,string $label='Zurück',array $attributes=[]):void{$GLOBALS['fixture_back']=[$href,$label];}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).' – isolierte Prüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $hasHeaderLogo=false;$compact=false;$kicker='Isolierte Prüfung';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml='';
 if(isset($GLOBALS['fixture_back']))$headerAsideHtml=\App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");
 if($start===false||$end===false)throw new RuntimeException('Gemeinsamer Kopf wurde verschoben.');
 eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
function redirect(string $url):never{header('Location: '.$url);exit;}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/system/offers/service-groups'){echo (new \App\Http\Controller\OfferServiceGroupController())->index();return;}
if($path==='/system/settings/block-service-group'){echo (new \App\Http\Controller\OfferServiceCatalogController())->index();return;}
if($path==='/system/settings/block-templates'){echo (new \App\Http\Controller\OfferBlockTemplateController())->index();return;}
if(rtrim($path,'/')==='/system/offers/block-edit'){
 $offerId=10;$blockInstanceId=(int)($_GET['id']??0);$q=$pdo->prepare('SELECT i.*,b.name AS library_name,b.code AS library_code FROM offer_block_instances i JOIN offer_blocks b ON b.id=i.block_id WHERE i.offer_id=10 AND i.id=?');$q->execute([$blockInstanceId]);$block=$q->fetch();
 if(!$block||!Policy::isGroup($block))throw new RuntimeException('Nur synthetischer Gruppeneditor.');
 $block+=['group_name'=>'Logistik-Leistungen','required_hint'=>''];
 $blockData=\App\Services\OfferBlockDataService::instanceData($block);
 $editorKind='logistics_group';$isFreightBlock=false;$offerCustomerIdForBlock=1;$sentEditOverride=false;$prevId=$nextId=0;$positionParts=['Leistungsgruppe'];$automaticIntroTemplateApplied=0;$isCoverCustomerBlock=false;
 require dirname(__DIR__,2).'/app/Views/offers/block-edit.php';return;
}
$offerId=10;$o=['id'=>10,'offer_number'=>'TEST-2026','title'=>'Synthetische Leistungsgruppen'];
$blocksReady=$blockEditorReady=$blockTemplatesReady=true;$offerBlocksLocked=isset($_GET['locked']);$offerBlockLockWarningHtml='';
$blockInstances=OfferBlockOrderingService::prepareInstances(array_values(array_filter((new Groups($pdo))->rows(10),fn($r)=>(int)$r['is_enabled']===1)));
foreach($blockInstances as &$b)$b['library_name']=$b['title'];unset($b);
$availableBlocks=$pdo->query('SELECT *,\'Allgemein\' AS category_name,\'Allgemein\' AS group_name FROM offer_blocks WHERE is_active=1')->fetchAll();
$availableSectors=\App\Services\OfferBlockSectorService::forBlocks($pdo,$availableBlocks);
foreach($availableBlocks as &$availableBlock)$availableBlock['picker_sector_label']=$availableSectors[(int)$availableBlock['id']]['picker_label'];unset($availableBlock);
$tpls=$pdo->query('SELECT *,4 AS item_count FROM offer_block_template_sets')->fetchAll();
$serviceGroupUi=isset($_GET['before'])?[]:OfferServiceGroupViewData::forOffer($pdo,10,!$offerBlocksLocked);
$sentEditQuerySuffix=$sentEditOverrideInput='';
// Same defaults as the head of app/Views/offers/show.php (legacy owner, no tenant rights).
$canOfferAction=static fn(string $action): bool => true;$tenantOpen=static fn(string $path): bool => true;$tenantClosed='';$headerLogo=null;
page_back_action('/system/offers/','Zurück zur Übersicht');page_start('Angebot TEST-2026','Isolierte Prüfung mit synthetischen Daten');
$view=dirname(__DIR__,2).'/app/Views/offers/show.php';if(isset($_GET['before']))$view=dirname(__DIR__,3).'/baseline/app/Views/offers/show.php';
$source=file_get_contents($view);$start=strpos($source,'    if ($blocksReady) {');$end=strpos($source,'    // Fracht-/Tarifpositionen werden',$start);
if($start===false||$end===false)throw new RuntimeException('Angebotsbereich wurde verschoben.');
eval(substr($source,$start,$end-$start));page_end();
}
