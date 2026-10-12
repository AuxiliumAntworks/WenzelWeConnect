<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static function requirePermission(string $permission): void {}
    }
}
namespace {
require __DIR__.'/support/offer_block_catalog_category_bootstrap.php';
require __DIR__.'/support/offer_block_sector_bootstrap.php';
function require_login(): void {}
function page_back_action(string $url, string $label='Zurück'): void {}
require_once __DIR__.'/support/offer_module_access_stub.php';
function require_offers_ready(): void {}

use App\Services\OfferBlockCatalogDataService;
use App\Services\OfferShowDataService;
use App\Services\OfferServicesSettingsService;
use App\Services\OfferBlockSectorService as S;
use App\Views\ViewRenderer;

$_SESSION['_csrf']='sector-presentation'; $_GET=[]; $_SERVER['REQUEST_METHOD']='GET';
$pdo=categoryCatalogPdo(); sectorTestCatalog($pdo);
$pdo->exec('CREATE TABLE offer_block_sector_map (block_id INTEGER,sector_code TEXT,sort_order INTEGER)');
$pdo->exec("INSERT INTO offer_block_sector_map VALUES (10,'road',10),(10,'rail',20)");
foreach (['offer_locations','offer_surcharge_types','wenzel_contact_departments','wenzel_contacts','offer_contact_assignments'] as $table) {
    if (!db_table_exists($pdo,$table)) { $pdo->exec('CREATE TABLE '.$table.' (id INTEGER)'); }
}
$sections=(new OfferShowDataService())->sections($pdo,999);
$available=array_column($sections['availableBlocks'],null,'id');
sectorSame('Straße & Süd, Schiene',$available[10]['picker_sector_label'],'Actual offer data service prepares multi-sector picker label.');
foreach ($sections['sectionErrors'] as $error) {
    sectorSame(false,str_starts_with($error,'Bausteinbibliothek:'),'Offer picker queries succeed.');
}
$data=(new OfferBlockCatalogDataService())->load($pdo);
$templateData=[
    'serviceGroupsReady'=>false,
    'edit'=>null, 'form'=>['id'=>0,'name'=>'','code'=>'','description'=>'','sort_order'=>100,'is_active'=>1],
    'templates'=>[], 'blocks'=>$data['blocks'], 'selected'=>[10], 'mandatoryCodes'=>[], 'templateNumberMap'=>[],
    'blockSectors'=>S::forBlocks($pdo,$data['blocks']),
];
$before=count($pdo->queries);
$template=(new ViewRenderer())->render('settings/block-templates',$templateData);
sectorSame(true,str_contains($template,'Straße &amp; Süd, Schiene'),'Full template view escapes prepared labels.');
sectorSame([],array_slice($pdo->queries,$before),'Template rendering performs no database reads.');
// Basis is hidden with groups off/on, including multi-sector assignments.
foreach ([false, true] as $groupsReady) {
    $basisData = $templateData;
    $basisData['serviceGroupsReady'] = $groupsReady;
    $basisData['serviceGroups'] = [];
    $basisData['blockSectors'][10]['codes'] = ['road', 'basis'];
    $basisData['blockSectors'][11]['codes'] = ['basis'];
    $basisHtml = (new ViewRenderer())->render('settings/block-templates', $basisData);
    $basisDom = new DOMDocument(); @$basisDom->loadHTML('<?xml encoding="utf-8" ?>'.$basisHtml);
    $basisXpath = new DOMXPath($basisDom);
    sectorSame(0, $basisXpath->query('//input[@type="checkbox" and @name="block_ids[]" and (@value="10" or @value="11")]')->length, 'Basis rows are not selectable in either mode.');
    sectorSame(1, $basisXpath->query('//form//input[@type="hidden" and @name="block_ids[]" and @value="10"]')->length, 'Existing hidden selection survives form submission.');
    sectorSame(0, $basisXpath->query('//input[@name="block_ids[]" and @value="11"]')->length, 'Unselected basis is not submitted.');
    sectorSame(1, $basisXpath->query('//input[@type="checkbox" and @name="block_ids[]" and @value="12"]')->length, 'Non-basis block stays selectable.');
}
$emptyData = $templateData;
foreach ($emptyData['blocks'] as $b) { $emptyData['blockSectors'][(int)$b['id']]['codes'] = ['basis']; }
$emptyHtml = (new ViewRenderer())->render('settings/block-templates', $emptyData);
sectorSame(true, str_contains($emptyHtml, 'Keine aktiven Bausteine vorhanden.'), 'Existing empty state remains available.');
// Use the real service handler and full desktop/mobile view with isolated catalog data.
$pdo=$serviceOptionsPdo;
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
sectorTestCatalog($pdo);
$pdo->exec("INSERT INTO offer_service_options (id,title,service_type,category_code,category_codes_json,sector_codes_json,is_active,sort_order) VALUES (1,'Straßenleistung','additional_service','','[]','[\"road\",\"rail\",\"inactive\"]',1,10),(2,'Universell','additional_service','','[]','[]',1,20),(3,'Schiene allein','additional_service','','[]','[\"rail\"]',1,30)");
foreach ([''=>['Straßenleistung','Universell','Schiene allein'],'road'=>['Straßenleistung','Universell'],'__all'=>['Universell']] as $filter=>$titles) {
    $_GET=['sector'=>$filter,'edit'=>1];
    ob_start(); (new OfferServicesSettingsService())->handle('/system/settings/services'); $html=(string)ob_get_clean();
    $dom=new DOMDocument(); @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html); $xpath=new DOMXPath($dom);
    $actual=[];
    foreach ($xpath->query('//table[contains(@class,"w-services-table")]//div[@class="w-services-title"]') as $node) { $actual[]=$node->textContent; }
    sectorSame($titles,$actual,'Service sector filter includes universal rows: '.$filter);
    $badges=[];
    foreach ($xpath->query('//span[contains(@class,"is-sector")]') as $node) { $badges[]=$node->textContent; }
    if ($filter!=='__all') {
        sectorSame(true,in_array('Straße & Süd',$badges,true),'Desktop/mobile render readable UTF-8 badges.');
        sectorSame(false,in_array('Stillgelegt',$badges,true),'Inactive sectors stay hidden.');
    }
    $selected=[];
    foreach ($xpath->query('//input[@name="sector_codes[]" and @checked]') as $node) { $selected[]=$node->getAttribute('value'); }
    sectorSame(['road','rail'],$selected,'Service edit selection uses prepared active codes.');
}
echo "offer block sector presentation test passed\n";
}
