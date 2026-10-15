<?php
declare(strict_types=1);
namespace App\Services {
    function redirect(string $url): never { throw new \WarehouseFieldsRedirect($url); }
    function current_user_id(): int { return 104; }
    // Company policy is an independent boundary; exercise the real parser,
    // save service, database write, reload and rendered field values.
    final class OfferCompanyService {
        public static function assertOfferBlocksAllowed(\PDO $pdo, int $offerId, ?array $candidate = null): void {}
    }
}
namespace {
require __DIR__.'/support/offer_service_options_fixture.php';
final class WarehouseFieldsRedirect extends RuntimeException {}
$p=$serviceOptionsPdo;
$p->query('ALTER TABLE offer_blocks ADD COLUMN group_code TEXT');
$p->query('ALTER TABLE offer_blocks ADD COLUMN default_display_number TEXT');
$columns=array_column($p->query("PRAGMA table_info('offer_block_instances')")->fetchAll(),'name');
foreach (['group_code','display_number','title','content','page_hint','edit_status','required_hint','updated_by','updated_at'] as $column) {
    if (!in_array($column,$columns,true)) $p->query('ALTER TABLE offer_block_instances ADD COLUMN '.$column.' TEXT');
}
function warehouseFieldsCheck(bool $ok,string $message):void { if (!$ok) throw new RuntimeException($message); }
$p->exec('DELETE FROM offer_block_instances');
logisticsTestBlock(201,'custom.text',[],0,1,20);
logisticsTestBlock(202,'custom.text',[],0,1,21);
$p->exec("INSERT INTO offer_blocks (id,name,code,block_type,config_json,structure_area_key) VALUES (201,'Text','custom.text','text','{\"editor\":\"free_text\"}','general')");
$p->exec('UPDATE offer_block_instances SET block_id=201');

$p->exec("UPDATE offer_blocks SET code='warehouse.logistics',config_json='{\"editor\":\"warehouse_logistics\"}',structure_area_key='warehouse_logistics' WHERE id=201");
$p->exec("UPDATE offer_block_instances SET block_code='warehouse.logistics' WHERE id=202");
foreach ([['warehouse_notes'=>'Test Hinweis & Österreich','warehouse_available_from'=>'2026-11-01'],['warehouse_notes'=>'','warehouse_available_from'=>'']] as $values) {
 $block=$p->query('SELECT * FROM offer_block_instances WHERE id=202')->fetch();
 $_POST=$values+['title'=>'Lager','content'=>'','edit_status'=>'complete','warehouse_form_present'=>'1','save_action'=>'save'];
 try {(new App\Services\OfferBlockEditSaveService())->handle($p,1,202,$block,0);} catch(WarehouseFieldsRedirect $e){}
 $saved=$p->query('SELECT * FROM offer_block_instances WHERE id=202')->fetch();
 $data=App\Services\OfferBlockDataService::instanceData($saved)['warehouse'];
 foreach($values as $k=>$v) warehouseFieldsCheck($data[$k]===$v,'Save/load failed for '.$k);
 $dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.App\Views\OfferWarehouseRenderer::formHtml($data), LIBXML_NOERROR|LIBXML_NOWARNING);
 $xp=new DOMXPath($dom);
 foreach($values as $k=>$v){$nodes=$xp->query('//input[@name="'.$k.'"]');warehouseFieldsCheck($nodes->length===1 && $nodes->item(0)->getAttribute('value')===$v,'Reopened form lost '.$k);}

}
echo "PASS warehouse full save/load\n";
}
