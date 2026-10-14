<?php
declare(strict_types=1);
namespace App\Services {
    function redirect(string $url): never { throw new \CustomNameSaveRedirect($url); }
    function current_user_id(): int { return 104; }
    // Company policy is an existing independent boundary; exercise the actual
    // save service, editor parsers, database update and structural navigation.
    final class OfferCompanyService {
        public static function assertOfferBlocksAllowed(\PDO $pdo, int $offerId, ?array $candidate = null): void {}
    }
}
namespace {
require __DIR__.'/support/offer_service_options_fixture.php';
final class CustomNameSaveRedirect extends RuntimeException {}
$p=$serviceOptionsPdo;
$p->query('ALTER TABLE offer_blocks ADD COLUMN group_code TEXT');
$p->query('ALTER TABLE offer_blocks ADD COLUMN default_display_number TEXT');
$columns=array_column($p->query("PRAGMA table_info('offer_block_instances')")->fetchAll(),'name');
foreach (['group_code','display_number','title','content','page_hint','edit_status','required_hint','updated_by','updated_at'] as $column) {
    if (!in_array($column,$columns,true)) $p->query('ALTER TABLE offer_block_instances ADD COLUMN '.$column.' TEXT');
}
function customSaveCheck(bool $ok,string $message):void { if (!$ok) throw new RuntimeException($message); }
$p->exec('DELETE FROM offer_block_instances');
logisticsTestBlock(201,'freight.spot',[],0,1,20);
$p->exec("INSERT INTO offer_blocks (id,name,code,block_type,config_json,structure_area_key) VALUES (201,'Tagespreis','freight.spot','table','{\"editor\":\"freight_spot\"}','general')");
$p->exec('UPDATE offer_block_instances SET block_id=201');
$p->exec('CREATE TABLE IF NOT EXISTS freight_pallet_types (id INTEGER PRIMARY KEY,code TEXT,name TEXT,length_cm REAL,width_cm REAL,is_active INTEGER,sort_order INTEGER)');
$p->exec("INSERT INTO freight_pallet_types (id,code,name,is_active,sort_order) VALUES (900,'CUSTOM','Sonderformat',1,1)");
foreach (['Transportgestell & <Maschinen>', '', 'Holzkiste Österreich'] as $name) {
 $block=$p->query('SELECT * FROM offer_block_instances WHERE id=201')->fetch();
 $_POST=['save_action'=>'save','edit_status'=>'open','spot_ltl_relations'=>[['positions'=>[['quantity'=>'2','loading_unit_code'=>'CUSTOM','loading_unit_custom_name'=>$name,'dimensions'=>'160 × 100 cm','price'=>'85']]]]];
 $redirected=false;
 try { (new App\Services\OfferBlockEditSaveService())->handle($p,1,201,$block,0); }
 catch (CustomNameSaveRedirect $redirect) { $redirected=true; }
 customSaveCheck($redirected,'Speicherweg nicht abgeschlossen');
 $saved=$p->query('SELECT * FROM offer_block_instances WHERE id=201')->fetch();
 $data=App\Services\OfferBlockDataService::instanceData($saved);
 customSaveCheck(($data['spot_rows'][0]['loading_unit_custom_name'] ?? '')===$name,'Name nach echtem Speichern/Lesen verloren');
 customSaveCheck($data['spot_rows'][0]['loading_unit_code']==='CUSTOM','Lademittelcode verändert');
 $html=App\Views\OfferFreightSpotRenderer::html($data);
 customSaveCheck(str_contains($html,htmlspecialchars($name!==''?$name:'Sonderformat',ENT_QUOTES,'UTF-8')),'Gespeicherte Bezeichnung nicht im PDF');
}
echo "SPOT custom name actual save service / SQLite / readback / PDF passed\n";
}
