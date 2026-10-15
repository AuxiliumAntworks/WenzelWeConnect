<?php
declare(strict_types=1);
namespace App\Services {
    function redirect(string $url): never { throw new \AddressSaveRedirect($url); }
    function current_user_id(): int { return 104; }
    // Company policy is an existing independent boundary; exercise the actual
    // save service, editor parsers, database update and structural navigation.
    final class OfferCompanyService {
        public static function assertOfferBlocksAllowed(\PDO $pdo, int $offerId, ?array $candidate = null): void {}
    }
}
namespace {
require __DIR__.'/support/offer_service_options_fixture.php';
final class AddressSaveRedirect extends RuntimeException {}
$p=$serviceOptionsPdo;
$p->query('ALTER TABLE offer_blocks ADD COLUMN group_code TEXT');
$p->query('ALTER TABLE offer_blocks ADD COLUMN default_display_number TEXT');
$columns=array_column($p->query("PRAGMA table_info('offer_block_instances')")->fetchAll(),'name');
foreach (['group_code','display_number','title','content','page_hint','edit_status','required_hint','updated_by','updated_at'] as $column) {
    if (!in_array($column,$columns,true)) $p->query('ALTER TABLE offer_block_instances ADD COLUMN '.$column.' TEXT');
}
function addressSaveCheck(bool $ok,string $message):void { if (!$ok) throw new RuntimeException($message); }
$p->exec('DELETE FROM offer_block_instances');
logisticsTestBlock(201,'freight.spot',[],0,1,20);
$p->exec("INSERT INTO offer_blocks (id,name,code,block_type,config_json,structure_area_key) VALUES (201,'Tagespreis','freight.spot','table','{\"editor\":\"freight_spot\"}','general')");
$p->exec('UPDATE offer_block_instances SET block_id=201');
$p->exec('CREATE TABLE IF NOT EXISTS freight_pallet_types (id INTEGER PRIMARY KEY,code TEXT,name TEXT,length_cm REAL,width_cm REAL,is_active INTEGER,sort_order INTEGER)');
$p->exec("INSERT INTO freight_pallet_types (id,code,name,is_active,sort_order) VALUES (900,'CUSTOM','Sonderformat',1,1)");
$sender=['name'=>'Muster & Söhne','street'=>'Musterstraße 12a','country'=>'DE','zip'=>'01234','city'=>'Musterstadt'];
$recipient=['name'=>'Ziel GmbH','street'=>'Zielweg 8','country'=>'AT','zip'=>'8401','city'=>'Kalsdorf'];
foreach (['piecegut','ltl','ftl'] as $type) {
 $block=$p->query('SELECT * FROM offer_block_instances WHERE id=201')->fetch();
 $relations=$type==='ftl'?'spot_ftl_relations':'spot_ltl_relations';
 $_POST=['save_action'=>'save','edit_status'=>'open',$relations.'_marker'=>'1',$relations=>[['spot_type'=>$type,'sender_stops'=>[$sender,$recipient],'recipient_stops'=>[$recipient], 'positions'=>[['quantity'=>'2','loading_unit_code'=>'CUSTOM','price'=>'85']]]]];
 $redirected=false;
 try{(new App\Services\OfferBlockEditSaveService())->handle($p,1,201,$block,0);}catch(AddressSaveRedirect){$redirected=true;}
 addressSaveCheck($redirected,'Save did not finish');
 $saved=$p->query('SELECT * FROM offer_block_instances WHERE id=201')->fetch();
 $data=App\Services\OfferBlockDataService::instanceData($saved);
 $rows=$type==='ftl'?App\Services\OfferFreightSpotService::ftlGroups($data['spot_rows']):App\Services\OfferFreightSpotService::ltlGroups($data['spot_rows']);
 foreach($sender as $field=>$value)addressSaveCheck($rows[0]['sender_stops'][0][$field]===$value,'Sender lost '.$type.' '.$field);
 foreach($recipient as $field=>$value)addressSaveCheck($rows[0]['recipient_stops'][0][$field]===$value,'Recipient lost '.$type.' '.$field);
 addressSaveCheck($rows[0]['sender_stops'][1]['name']===$recipient['name'],'Additional stop lost');
 $html=App\Services\SpotPriceRequestRenderer::stopsEditorHtml('saved','sender',$rows[0]['sender_stops'],true);
 addressSaveCheck(str_contains($html,'value="01234"') && str_contains($html,'Muster &amp; Söhne'),'Reloaded form values lost or unescaped');
}
echo "Address AI save: actual block save/reload and rendered fields for piecegut, LTL, FTL and multiple stops passed.\n";
}
