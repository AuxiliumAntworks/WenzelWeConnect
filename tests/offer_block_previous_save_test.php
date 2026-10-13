<?php
declare(strict_types=1);
namespace App\Services {
    function redirect(string $url): never { throw new \PreviousSaveRedirect($url); }
    function current_user_id(): int { return 104; }
    // Company policy is an existing independent boundary; exercise the actual
    // save service, editor parsers, database update and structural navigation.
    final class OfferCompanyService {
        public static function assertOfferBlocksAllowed(\PDO $pdo, int $offerId, ?array $candidate = null): void {}
    }
}
namespace {
require __DIR__.'/support/offer_service_options_fixture.php';
final class PreviousSaveRedirect extends RuntimeException {}
$p=$serviceOptionsPdo;
$p->query('ALTER TABLE offer_blocks ADD COLUMN group_code TEXT');
$p->query('ALTER TABLE offer_blocks ADD COLUMN default_display_number TEXT');
$columns=array_column($p->query("PRAGMA table_info('offer_block_instances')")->fetchAll(),'name');
foreach (['group_code','display_number','title','content','page_hint','edit_status','required_hint','updated_by','updated_at'] as $column) {
    if (!in_array($column,$columns,true)) $p->query('ALTER TABLE offer_block_instances ADD COLUMN '.$column.' TEXT');
}
function previousSaveCheck(bool $ok,string $message):void { if (!$ok) throw new RuntimeException($message); }
$p->exec('DELETE FROM offer_block_instances');
logisticsTestBlock(201,'custom.text',[],0,1,20);
logisticsTestBlock(202,'custom.text',[],0,1,21);
$p->exec("INSERT INTO offer_blocks (id,name,code,block_type,config_json,structure_area_key) VALUES (201,'Text','custom.text','text','{\"editor\":\"free_text\"}','general')");
$p->exec('UPDATE offer_block_instances SET block_id=201');
foreach (['open','complete','skipped'] as $status) {
    foreach ([['save_action'=>'save_previous','w_save_action'=>'save'],['w_save_action'=>'save_previous'],['save_previous'=>'1']] as $action) {
        $block=$p->query('SELECT * FROM offer_block_instances WHERE id=202')->fetch();
        $_POST=$action+['title'=>'Gespeicherter Text','content'=>'Inhalt bleibt erhalten','edit_status'=>$status];
        try { (new App\Services\OfferBlockEditSaveService())->handle($p,1,202,$block,0); }
        catch (PreviousSaveRedirect $redirect) {
            previousSaveCheck($redirect->getMessage()==='/system/offers/block-edit/?offer_id=1&id=201&saved=1','Previous redirect mismatch: '.$redirect->getMessage());
        }
        $saved=$p->query('SELECT * FROM offer_block_instances WHERE id=202')->fetch();
        previousSaveCheck($saved['edit_status']===$status && $saved['content']==='Inhalt bleibt erhalten' && $saved['title']==='Gespeicherter Text','Saved content or status changed');
    }
}
// The first block saves successfully and returns to the overview.
$block=$p->query('SELECT * FROM offer_block_instances WHERE id=201')->fetch();
$_POST=['save_action'=>'save_previous','content'=>'Erster Baustein','edit_status'=>'skipped'];
try { (new App\Services\OfferBlockEditSaveService())->handle($p,1,201,$block,0); }
catch (PreviousSaveRedirect $redirect) { previousSaveCheck($redirect->getMessage()==='/system/offers/show?id=1&saved=1','First block fallback'); }
// Reopening and saving the group editor preserves explicit destination/freight order.
$p->query('ALTER TABLE offer_block_instances ADD COLUMN service_group_kind TEXT');
$p->exec("UPDATE offer_block_instances SET service_group_kind='piece_goods',block_code='logistics.services',data_json='{\"destination_freight_manual_order\":true,\"offer_manual_order\":30}' WHERE id=201");
$block=$p->query('SELECT * FROM offer_block_instances WHERE id=201')->fetch();
$_POST=['save_action'=>'save_overview','content'=>'Gruppentext','edit_status'=>'complete'];
try { (new App\Services\OfferBlockEditSaveService())->handle($p,1,201,$block,0); }
catch (PreviousSaveRedirect) {}
$savedGroup=json_decode($p->query('SELECT data_json FROM offer_block_instances WHERE id=201')->fetchColumn(),true);
previousSaveCheck(($savedGroup['destination_freight_manual_order']??false)===true,'Group edit loses explicit freight/destination order');
previousSaveCheck(($savedGroup['offer_manual_order']??0)===30,'Editor loses arrow order');
// A failed write never navigates to the previous block.
$p->exec("CREATE TRIGGER previous_write_fail BEFORE UPDATE ON offer_block_instances BEGIN SELECT RAISE(ABORT,'synthetic write failure'); END");
try { (new App\Services\OfferBlockEditSaveService())->handle($p,1,201,$block,0); throw new LogicException('Expected write failure'); }
catch (PDOException) {}
$p->exec('DROP TRIGGER previous_write_fail');
echo "PASS common block previous action: actual SQLite save/readback, selected status, submit button and fallback, previous destination.\n";
}
