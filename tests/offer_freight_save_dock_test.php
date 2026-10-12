<?php
declare(strict_types=1);
namespace App\Services { function redirect(string $url): never { throw new \DockRedirect($url); } }
namespace {
require __DIR__.'/support/offer_freight_matrix_bootstrap.php';
final class DockRedirect extends RuntimeException {}
use App\Services\OfferFreightSaveService as Save;
use App\Services\OfferFreightMatrixService as Matrix;
matrixStorageSeed();$p=$contactPdo;

foreach (['edit_status TEXT','updated_by INTEGER'] as $c) {
 if (!$p->query("SELECT name FROM pragma_table_info('offer_block_instances') WHERE name='".explode(' ',$c)[0]."'")->fetchColumn()) $p->query('ALTER TABLE offer_block_instances ADD COLUMN '.$c);
}

$p->query('ALTER TABLE offers ADD COLUMN status TEXT');
$p->exec("UPDATE users SET status='active'; UPDATE offers SET status='draft'; UPDATE offer_block_instances SET edit_status='open'");
$p->exec("INSERT INTO roles VALUES (9,'sysadmin','Sysadmin'); INSERT INTO user_roles VALUES (104,9)");
$p->exec('CREATE TABLE permissions (id INTEGER PRIMARY KEY,code TEXT); CREATE TABLE role_permissions (role_id INTEGER,permission_id INTEGER)');
$p->exec("INSERT INTO permissions VALUES (1,'offers.edit'); INSERT INTO role_permissions VALUES (1,1)");
$_SESSION=['user_id'=>104];
foreach ([[10,120],[10,220],[11,320]] as [$o,$b]) Matrix::materialize($p,$o,50,$b,104);
orderingAssertSame(120,App\Services\OfferStructureService::previousBlockId($p,10,220),'Previous follows offer order');
orderingAssertSame(0,App\Services\OfferStructureService::previousBlockId($p,10,120),'First block has no previous');
orderingAssertSame(0,App\Services\OfferStructureService::previousBlockId($p,10,320),'Foreign block not navigable');
orderingAssertSame(0,App\Services\OfferStructureService::previousBlockId($p,10,999),'Unknown block not navigable');
$p->exec('UPDATE offer_block_instances SET is_enabled=0 WHERE id=120');
orderingAssertSame(0,App\Services\OfferStructureService::previousBlockId($p,10,220),'Disabled previous block skipped');
$p->exec('UPDATE offer_block_instances SET is_enabled=1 WHERE id=120');
$lines=$p->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=120')->fetchAll();$lineId=$lines[0]['id'];
$other=$p->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id<>120 ORDER BY id')->fetchAll();
$catalog=$p->query('SELECT * FROM freight_tariff_prices ORDER BY id')->fetchAll();
$save=function(array $post,int $block=120)use($p):string{$_POST=$post+['action'=>'save_offer_matrix','tariff_set_id'=>50];try{(new Save())->handle($p,10,$block,0);}catch(DockRedirect $e){return $e->getMessage();}throw new RuntimeException('Missing redirect');};
$save(['edit_status'=>'open','matrix_basis_present'=>'1','freight_type'=>'piece_goods','matrix_basis_country_code'=>'AT','matrix_basis_weight_to'=>'900','matrix_basis_country_scope'=>'Testgebiet']);
$basis=App\Services\OfferBlockInstanceService::data($p,120);
orderingAssertSame('900',$basis['freight_matrix_basis_weight_to'],'Basis roundtrip');
orderingAssertSame('Testgebiet',$basis['freight_matrix_basis_country_scope'],'Scope roundtrip');
foreach (['open','complete','skipped'] as $status) {
 $url=$save(['edit_status'=>$status,'offer_line_price'=>[$lineId=>'42,35'],'offer_row_from'=>[701=>'1',702=>'0']]);
 orderingAssertSame($status,$p->query('SELECT edit_status FROM offer_block_instances WHERE id=120')->fetchColumn(),'Status roundtrip');
 orderingAssertSame(42.35,(float)$p->query('SELECT net_price FROM offer_freight_tariff_lines WHERE id='.$lineId)->fetchColumn(),'Price roundtrip');
 contactRoleAssert(str_contains($url,'customer_matrix_saved=1'),'Stay redirect');
}
foreach (['open','complete','skipped'] as $status) {
 $url=$save(['matrix_submit_action'=>'save_offer_matrix_and_previous','edit_status'=>$status,'offer_line_price'=>[$lineId=>'47,80']]);
 orderingAssertSame($status,$p->query('SELECT edit_status FROM offer_block_instances WHERE id=120')->fetchColumn(),'Previous preserved selected status');
 orderingAssertSame(47.8,(float)$p->query('SELECT net_price FROM offer_freight_tariff_lines WHERE id='.$lineId)->fetchColumn(),'Previous saved price');
 contactRoleAssert(str_contains($url,'saved=1')&&!str_contains($url,'completed=1'),'Previous redirect');
}
$save(['offer_line_price'=>[$lineId=>'43']]);
orderingAssertSame('skipped',$p->query('SELECT edit_status FROM offer_block_instances WHERE id=120')->fetchColumn(),'Old form reset status');
$url=$save(['matrix_submit_action'=>'finish_offer_matrix_and_next','edit_status'=>'open','offer_line_price'=>[$lineId=>'44']]);
orderingAssertSame('complete',$p->query('SELECT edit_status FROM offer_block_instances WHERE id=120')->fetchColumn(),'Finish status');
contactRoleAssert(str_contains($url,'completed=1'),'Finish navigation notification');
contactRoleAssert(!str_contains($url,'/freight?'),'Finish loops back to freight');
$url=$save(['matrix_submit_action'=>'save_offer_matrix_and_close','edit_status'=>'open']);
orderingAssertSame('/system/offers/show?id=10&freight_matrix_saved=1',$url,'Overview navigation');
$url=$save(['matrix_submit_action'=>'save_offer_matrix_and_next','edit_status'=>'skipped']);
contactRoleAssert(str_contains($url,'saved=1')&&!str_contains($url,'completed=1'),'Next navigation');
$reject=function(array $post,int $block=120)use($save,$p){$before=matrixStorageState($p);try{$save($post,$block);throw new LogicException('Expected rejection');}catch(RuntimeException $e){if($e instanceof LogicException)throw $e;}orderingAssertSame($before,matrixStorageState($p),'Rejected request changed data');contactRoleAssert(!$p->inTransaction(),'Transaction left open');};
$reject(['matrix_submit_action'=>'save_offer_matrix_and_previous','edit_status'=>'bad']);$reject(['edit_status'=>['open']]);$reject(['edit_status'=>'open'],320);$reject(['matrix_submit_action'=>'finish_offer_matrix_and_next'],0);
$p->exec("UPDATE users SET status='blocked' WHERE id=104");$reject(['matrix_submit_action'=>'save_offer_matrix_and_previous','edit_status'=>'open']);$p->exec("UPDATE users SET status='active' WHERE id=104");
// Sysadmin succeeds without any ordinary grant; revocation takes effect immediately.
$p->exec('DELETE FROM role_permissions');$save(['edit_status'=>'open']);
$p->exec('DELETE FROM user_roles WHERE user_id=104 AND role_id=9');$reject(['matrix_submit_action'=>'save_offer_matrix_and_previous','edit_status'=>'open']);
$p->exec('INSERT INTO role_permissions VALUES (1,1)');$save(['edit_status'=>'skipped']);
$p->exec("UPDATE offers SET status='approval_pending' WHERE id=10");$reject(['matrix_submit_action'=>'finish_offer_matrix_and_next']);$p->exec("UPDATE offers SET status='draft' WHERE id=10");
// A failure after status update must roll back the status and all price changes.
$p->exec("CREATE TRIGGER dock_fail_price BEFORE UPDATE ON offer_freight_tariff_lines BEGIN SELECT RAISE(ABORT,'synthetic write failure'); END");
$reject(['matrix_submit_action'=>'save_offer_matrix_and_previous','edit_status'=>'complete','offer_line_price'=>[$lineId=>'99']]);$p->exec('DROP TRIGGER dock_fail_price');
orderingAssertSame($other,$p->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id<>120 ORDER BY id')->fetchAll(),'Other offer/block changed');
orderingAssertSame($catalog,$p->query('SELECT * FROM freight_tariff_prices ORDER BY id')->fetchAll(),'Catalog changed');
echo "PASS freight dock: status/price/label roundtrip, save/overview/next/finish, old forms, live roles, locked offers, scope, atomic rollback.\n";
}
