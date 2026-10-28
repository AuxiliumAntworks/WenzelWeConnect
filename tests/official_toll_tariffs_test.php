<?php
declare(strict_types=1);
require __DIR__.'/support/toll_tariff_fixture.php';
use App\Services\Toll\{OfficialTariffs,Importer,TariffPresentation};
use App\Http\Controller\TollSettingsController;
use App\Tenancy\PermissionConflict;
$n=0;function ck(bool $ok,string $why):void{global $n;$n++;if(!$ok)throw new RuntimeException($why);}
function rejected(callable $f,string $class):void{try{$f();}catch(Throwable $e){ck($e instanceof $class,'Wrong error: '.$e->getMessage());return;}throw new RuntimeException('Expected rejection');}
$pdo=tollTestConnection();$db=tollTestFixture($pdo);
try{
 $store=new OfficialTariffs($pdo);ck(!$store->ready(),'No new schema before migration');$initial=$store->read('de');ck(count($initial['data']['rates'])===60&&$initial['origin']==='bundle','Verified bundled official data visible before migration');
 tariffTestMigration($pdo);tariffTestMigration($pdo);ck($store->ready(),'Repeatable additive migration');
 foreach([1,4,6,7] as $actor)rejected(fn()=>$store->refresh($actor,1,'de',0,tariffTestImporter()),DomainException::class);
 rejected(fn()=>$store->refresh(3,3,'../de',0),DomainException::class);
 ck($store->refresh(3,3,'de',0,tariffTestImporter()),'Active Sysadmin without grant or membership may refresh');$read=$store->read('de');ck($read['origin']==='database'&&count($read['data']['rates'])===60,'Stored data reloads');
 ck($store->refresh(3,1,'de',1,tariffTestImporter()),'Identical refresh successful');ck((int)$pdo->query('SELECT COUNT(*) FROM official_toll_tariff_versions')->fetchColumn()===1,'No duplicate version for same data');ck($store->read('de')['last_status']==='unchanged','Unchanged visible');
 rejected(fn()=>$store->refresh(3,1,'de',1,tariffTestImporter()),PermissionConflict::class);
 $failure=new Importer(static fn()=>throw new RuntimeException('Synthetic source failure'));
 ck(!$store->refresh(3,1,'de',2,$failure),'Source error recorded');$failed=$store->read('de');ck($failed['data']===$read['data']&&$failed['last_status']==='error'&&$failed['revision']===3,'Source failure preserves last successful data');
 ck(!$store->refresh(3,1,'be',0,$failure),'First refresh error recorded');ck($store->read('be')['origin']==='bundle'&&count($store->read('be')['data']['rates'])===132,'Bundled previous successful source is retained on first failure');
 $pdo->exec("CREATE TRIGGER fail_tariff_audit BEFORE INSERT ON official_toll_tariff_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit error'");
 rejected(fn()=>$store->refresh(3,1,'de',3,tariffTestImporter(null,'<!-- changed evidence -->')),PDOException::class);
 ck($store->read('de')['revision']===3&&(int)$pdo->query('SELECT COUNT(*) FROM official_toll_tariff_versions')->fetchColumn()===1,'Atomic rollback including version and status when audit fails');$pdo->exec('DROP TRIGGER fail_tariff_audit');
 $fetch=tariffTestImporter(function()use($pdo){$pdo->exec('DELETE FROM user_roles WHERE user_id=3');});rejected(fn()=>$store->refresh(3,1,'de',3,$fetch),DomainException::class);ck($store->read('de')['revision']===3,'Revoked authority after HTTP cannot write');$pdo->exec('INSERT INTO user_roles VALUES(3,3)');
 $pdo->exec("UPDATE users SET status='blocked' WHERE id=3");rejected(fn()=>$store->refresh(3,1,'de',3,tariffTestImporter()),DomainException::class);$pdo->exec("UPDATE users SET status='active' WHERE id=3");
 $other=tollTestConnection($db);$key='toll:'.substr(hash('sha256',$db.'|de'),0,56);$other->prepare('SELECT GET_LOCK(?,0)')->execute([$key]);rejected(fn()=>$store->refresh(3,1,'de',3,tariffTestImporter()),PermissionConflict::class);$other->prepare('SELECT RELEASE_LOCK(?)')->execute([$key]);
 $row=$pdo->query('SELECT evidence_json,payload_json FROM official_toll_tariff_versions LIMIT 1')->fetch();$evidence=json_decode($row['evidence_json'],true);ck(hash('sha256',base64_decode($evidence[0]['body_base64'],true))===$evidence[0]['sha256'],'Original source evidence stored with verified hash');
 $context=['actor'=>3,'tenant'=>1,'type'=>'official_toll_refresh','workspace'=>'test','source'=>'de','expected'=>3];TollSettingsController::verifyRefreshContext($context,1,'test','de');ck(true,'Signed refresh context shape');
 rejected(fn()=>TollSettingsController::verifyRefreshContext($context,2,'test','de'),PermissionConflict::class);rejected(fn()=>TollSettingsController::verifyRefreshContext($context,1,'test','be'),PermissionConflict::class);rejected(fn()=>TollSettingsController::verifyRefreshContext(['type'=>'toll_settings']+$context,1,'test','de'),DomainException::class);
 $total=0;foreach(App\Services\Toll\SourceCatalog::sources() as $id=>$source){$s=$store->read($id);ck($s['data']!==null,'Bundled source readable: '.$id);$total+=count($s['data']['rates']);}ck($total===460,'14 complete bundled adapters have 460 records');
 ck(TariffPresentation::timestamp('2026-10-28T07:00:00+00:00')==='28.10.2026 08:00 Uhr (Wien)','Vienna timezone in UI');
 $before=$store->read('de');$pdo->exec("UPDATE official_toll_tariff_versions SET payload_json=REPLACE(payload_json,'0.2480','0.9999') WHERE source_id='de'");ck($store->read('de')['integrity_error']&&$store->read('de')['data']===null,'Changed database payload is not silently replaced by bundled data');
 echo "OK: $n official tariff, persistence, permissions, conflict, evidence and rollback checks.\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
