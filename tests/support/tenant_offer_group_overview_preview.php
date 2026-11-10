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
 $hasHeaderLogo=false;$compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';
 $headerAsideHtml=App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
$o=['id'=>9,'tenant_id'=>1,'offer_number'=>'SYNTHETIC-9'];
$base=['offer_id'=>9,'is_enabled'=>1,'data_json'=>'{}','service_group_kind'=>null,'service_group_id'=>null,'service_group_terms'=>0,'structure_parent_id'=>null,'edit_status'=>'complete','content'=>''];
$rows=[];
foreach([[20,101,'logistics.services','Lager Nord','warehouse',0],[30,102,'warehouse.logistics','Lagerleistungen & Handling',null,20],[21,101,'logistics.services','Lager Süd','warehouse',0],[31,102,'warehouse.logistics','Lagerleistungen Süd',null,21],[22,101,'logistics.services','Bisherige Logistikgruppe',null,0],[32,102,'warehouse.logistics','Bisherige Lagerleistungen',null,22]] as $n=>[$id,$library,$code,$title,$kind,$parent]){
 $rows[]=['id'=>$id,'block_id'=>$library,'block_code'=>$code,'library_code'=>$code,'library_name'=>$title,'title'=>$title,'service_group_kind'=>$kind,'service_group_id'=>$parent?:null,'structure_parent_id'=>$parent?:null,'service_group_order'=>($n+1)*10,'sort_order'=>($n+1)*10,'document_sort_order'=>($n+1)*10]+$base;
}
if(isset($_GET['destinations'])) {
 $rows[0]['service_group_kind']='piece_goods'; $rows[0]['title']=$rows[0]['library_name']='Stückgut';
 $rows[1]['block_code']=$rows[1]['library_code']='route.destinations';
 $rows[1]['block_id']=103; $rows[1]['title']=$rows[1]['library_name']='Destinationen';
 if(isset($_GET['first_destination']))array_splice($rows,1,1);
}
if(isset($_GET['destinations_multi'])) {
 $rows[2]['service_group_kind']='piece_goods';
 $rows[2]['title']=$rows[2]['library_name']='Weitere Leistungsgruppe für internationale Transporte mit langem Namen';
 $rows[3]['block_code']=$rows[3]['library_code']='route.destinations';
 $rows[3]['block_id']=103; $rows[3]['title']=$rows[3]['library_name']='Destinationen';
}
if(isset($_GET['load_labels'])) {
 foreach ([0=>'ltl',2=>'ftl',4=>'ltl_ftl'] as $index=>$kind) {
  $rows[$index]['service_group_kind']=$kind;
  $rows[$index]['title']=$rows[$index]['library_name']='Synthetische Transportgruppe mit langem Namen';
 }
}
if(isset($_GET['drop_siblings'])) {
 // Mehrere Bausteine in einer Gruppe für die Maus-Umsortierung (Aktion move_drop).
 foreach([[33,'Kommissionierung und Verpackung'],[34,'Inventur und Bestandsmeldungen']] as $n=>[$id,$title]) $rows[]=['id'=>$id,'block_id'=>102,'block_code'=>'warehouse.logistics','library_code'=>'warehouse.logistics','library_name'=>$title,'title'=>$title,'service_group_kind'=>null,'service_group_id'=>20,'structure_parent_id'=>20,'service_group_order'=>100+$n*10,'sort_order'=>100+$n*10,'document_sort_order'=>100+$n*10]+$base;
}
if(isset($_GET['long']))$rows[0]['title']=$rows[0]['library_name']='Lagerlogistik für internationale Kunden mit langer Leistungsbezeichnung';
if(isset($_GET['empty']))$rows=[];
$layout=new App\Services\OfferStructureLayout(App\Services\OfferStructureService::defaultRules());
$blockInstances=App\Services\OfferBlockOrderingService::prepareInstances($rows,$layout);
$canOfferAction=static fn(string $action):bool=>true;
$offerBlocksLocked=isset($_GET['locked']);$offerBlockLockWarningHtml='';$blocksReady=$blockEditorReady=$blockTemplatesReady=true;
$serviceGroupUi=['canEdit'=>!$offerBlocksLocked,'revision'=>App\Services\OfferServiceGroupService::revision($rows),'catalog'=>[101=>['kinds'=>[],'terms'=>false],102=>['kinds'=>['warehouse'],'terms'=>false]],'groups'=>array_values(array_filter($rows,fn($r)=>App\Services\OfferServiceGroupPolicy::isGroup($r))),'deleted'=>isset($_GET['empty'])?[]:[['title'=>'Entfernte Gruppe','service_group_deleted_token'=>str_repeat('a',48)]]];
$tpls=[['id'=>201,'name'=>'Lager & Bedingungen','item_count'=>3]];
$availableBlocks=[['id'=>102,'code'=>'warehouse.logistics','name'=>'Lagerleistungen','default_title'=>'Lagerleistungen','picker_sector_label'=>'Lager','block_type'=>'warehouse_logistics','description'=>'Synthetischer Katalog','default_display_number'=>'1']];
if(isset($_GET['basis']))$availableBlocks[]=['id'=>104,'code'=>'cover.customer','name'=>'Deckblatt','default_title'=>'Deckblatt','picker_sector_label'=>'Basis','block_type'=>'cover','description'=>'Synthetisch','default_display_number'=>'0'];
if(isset($_GET['destinations'])) {
 $availableBlocks[]=['id'=>103,'code'=>'route.destinations','name'=>'Destinationen','default_title'=>'Destinationen','picker_sector_label'=>'Straße','block_type'=>'destinations','description'=>'Synthetisch','default_display_number'=>'2'];
 $serviceGroupUi['catalog'][103]=['kinds'=>['piece_goods','ltl','sea'],'terms'=>false];
}
if(isset($_GET['acceptance']))$availableBlocks[]=['id'=>105,'code'=>'custom.acceptance_signature.annahme','name'=>'Schriftliche Angebotsannahme','default_title'=>'Schriftliche Angebotsannahme','picker_sector_label'=>'Allgemein','sector_code'=>'general','block_type'=>'text','config_json'=>'{"editor":"acceptance_signature"}','structure_area_key'=>'contact_acceptance','description'=>'Synthetischer Unterschriftenblock'];
if(isset($_GET['catalog_rows']))$availableBlocks=$_GET['catalog_rows'];
$sentEditQuerySuffix=$sentEditOverrideInput='';
if(isset($_GET['tenant']))$serviceGroupForms=App\Views\OfferServiceGroupForms::fromOverview(['o'=>$o,'serviceGroupUi'=>$serviceGroupUi],['actor'=>1,'tenant'=>1,'workspace'=>'synthetic-workspace'],str_repeat('k',64));
if(isset($_GET['recovery'])){
 $scope=App\Tenancy\TenantOfferServiceGroupDraft::scope(1,1,9,'synthetic-workspace');
 $_GET['group_draft']=App\Tenancy\TenantOfferServiceGroupDraft::remember($_SESSION,$scope,['action'=>$_GET['recovery'],'template_id'=>'202','block_id'=>'102','group_id'=>'21']);
 $tpls[]=['id'=>202,'name'=>'Weitere Vorlage','item_count'=>2];
}
page_back_action('/system/offers/','Zurück zur Übersicht');page_start('Angebot SYNTHETIC-9','Synthetische Leistungsgruppen');
$view=(isset($_GET['baseline'])?$baselineRoot:$testRoot).'/app/Views/offers/show.php';
// Same view-level helpers as the head of show.php (Paket C-I, decisions C4/C7); unused by older views.
$tenantOpen=static fn(string $path): bool => \App\Http\TenantAreaBoundary::opens($path);$tenantClosed='Im aktuellen Mandanten noch nicht freigegeben';
$source=file_get_contents($view);$start=strpos($source,'    if ($blocksReady) {');$end=strpos($source,'    // Fracht-/Tarifpositionen werden',$start);if($start===false||$end===false)throw new RuntimeException('Offer block section moved');
eval(str_replace('__DIR__',var_export(dirname($view),true),substr($source,$start,$end-$start)));page_end();
}
