<?php
declare(strict_types=1);
namespace App\Core {final class Database {static function pdo():\PDO{throw new \LogicException('No database in synthetic rendering fixture');}static function optionalPdo():?\PDO{return null;}}}
namespace {
$_GET=json_decode($argv[1]??'{}',true,512,JSON_THROW_ON_ERROR);
$testRoot=dirname(__DIR__,2);$baselineRoot=getenv('GROUP_OVERVIEW_BASELINE_ROOT');
spl_autoload_register(static function(string $class) use($testRoot,$baselineRoot):void{
 if(!str_starts_with($class,'App\\'))return;
 $relative='app/'.str_replace('\\','/',substr($class,4)).'.php';
 $root=isset($_GET['baseline'])&&$class==='App\\Views\\ViewRenderer'?$baselineRoot:$testRoot;
 $file=$root.'/'.$relative;if(is_file($file))require $file;
});
require $testRoot.'/app/Helpers/helpers.php';
$_SESSION=['_csrf'=>'synthetic'];
function page_back_action(string $href,string $label='Zurück'):void{$GLOBALS['fixture_back']=[$href,$label];}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Isolierte Gruppenübersicht</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';
 $headerAsideHtml=App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
$o=['id'=>9910,'tenant_id'=>1,'offer_number'=>'SYNTHETIC-9910'];
if(!in_array($_GET['case']??'', ['legacy-empty','assigned-child','contact-persons','managed'],true)||!in_array($_GET['variant']??'', ['before','after'],true))throw new RuntimeException('Invalid fixture');
$rows=json_decode(file_get_contents(getenv('BLOCK_REMOVAL_VISUAL_DIR').'/'.$_GET['case'].'-'.$_GET['variant'].'.json'),true,512,JSON_THROW_ON_ERROR);
$rows=array_values(array_filter($rows,fn($r)=>(int)$r['offer_id']===9910&&(int)$r['is_enabled']===1));
foreach($rows as &$row){$row['library_name']=$row['title'];$row['library_code']=$row['block_code'];}unset($row);
$layout=new App\Services\OfferStructureLayout(App\Services\OfferStructureService::defaultRules());
$blockInstances=App\Services\OfferBlockOrderingService::prepareInstances($rows,$layout);
$offerBlocksLocked=isset($_GET['locked']);$offerBlockLockWarningHtml='';$blocksReady=$blockEditorReady=$blockTemplatesReady=true;
$serviceGroupUi=['canEdit'=>!$offerBlocksLocked,'revision'=>App\Services\OfferServiceGroupService::revision($rows),'catalog'=>[101=>['kinds'=>[],'terms'=>false],102=>['kinds'=>['warehouse'],'terms'=>false]],'groups'=>array_values(array_filter($rows,fn($r)=>App\Services\OfferServiceGroupPolicy::isGroup($r))),'deleted'=>[]];
$tpls=[['id'=>201,'name'=>'Lager & Bedingungen','item_count'=>3]];
$availableBlocks=[['id'=>102,'code'=>'warehouse.logistics','name'=>'Lagerleistungen','default_title'=>'Lagerleistungen','picker_sector_label'=>'Lager','block_type'=>'warehouse_logistics','description'=>'Synthetischer Katalog','default_display_number'=>'1']];
$sentEditQuerySuffix=$sentEditOverrideInput='';
if(isset($_GET['tenant']))$serviceGroupForms=App\Views\OfferServiceGroupForms::fromOverview(['o'=>$o,'serviceGroupUi'=>$serviceGroupUi],['actor'=>1,'tenant'=>1,'workspace'=>'synthetic-workspace'],str_repeat('k',64));
if(isset($_GET['recovery'])){
 $scope=App\Tenancy\TenantOfferServiceGroupDraft::scope(1,1,9,'synthetic-workspace');
 $_GET['group_draft']=App\Tenancy\TenantOfferServiceGroupDraft::remember($_SESSION,$scope,['action'=>$_GET['recovery'],'template_id'=>'202','block_id'=>'102','group_id'=>'21']);
 $tpls[]=['id'=>202,'name'=>'Weitere Vorlage','item_count'=>2];
}
page_back_action('/system/offers/','Zurück zur Übersicht');page_start('Angebot SYNTHETIC-9910','Synthetische Leistungsgruppen');
$view=(isset($_GET['baseline'])?$baselineRoot:$testRoot).'/app/Views/offers/show.php';
$source=file_get_contents($view);$start=strpos($source,'    if ($blocksReady) {');$end=strpos($source,'    // Fracht-/Tarifpositionen werden',$start);if($start===false||$end===false)throw new RuntimeException('Offer block section moved');
eval(substr($source,$start,$end-$start));page_end();
}
