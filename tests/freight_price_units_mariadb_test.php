<?php
declare(strict_types=1);
namespace App\Services {
    function current_user_id(): int { return (int)$_SESSION['user_id']; }
    function redirect(string $url): never { throw new \FreightTextRedirect($url); }
}
namespace {
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\OfferFreightTextService as Texts;
use App\Services\OfferFreightSaveService as Save;
final class FreightTextRedirect extends RuntimeException {}
function ftCheck(bool $ok,string $why):void { if(!$ok) throw new RuntimeException($why); }
$runtime='/private/tmp/weconnect-mariadb-'.posix_geteuid().'-priceunits';
ftCheck(!is_link($runtime) && fileowner($runtime)===posix_geteuid() && trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic database required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
ftCheck(realpath($server['d'])===realpath($runtime.'/data') && (int)$server['n']===1 && $server['e']==='OFF','Not isolated');
$db='weconnect_freight_text_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='0';$_SESSION=['user_id'=>1];
try {
$pdo->exec('USE `'.$db.'`');
foreach([
'CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20))',
'CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(40))',
'CREATE TABLE user_roles(user_id INT,role_id INT)',
'CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(80))',
'CREATE TABLE role_permissions(role_id INT,permission_id INT)',
'CREATE TABLE offers(id INT PRIMARY KEY,tenant_id INT,status VARCHAR(40))',
'CREATE TABLE offer_blocks(id INT PRIMARY KEY,name VARCHAR(100),code VARCHAR(100),block_type VARCHAR(60),group_code VARCHAR(60),config_json TEXT,default_text_align VARCHAR(20))',
'CREATE TABLE offer_block_instances(id INT PRIMARY KEY,offer_id INT,block_id INT,block_code VARCHAR(100),block_type VARCHAR(60),group_code VARCHAR(60),title VARCHAR(190),content LONGTEXT,data_json LONGTEXT,is_enabled INT,edit_status VARCHAR(30),page_break_before INT,page_break_after INT,updated_by INT,updated_at DATETIME)',
'CREATE TABLE offer_freight_tariff_lines(id INT PRIMARY KEY,offer_id INT,block_instance_id INT,tariff_set_id INT,net_price DECIMAL(12,2),net_total DECIMAL(12,2),quantity INT,note TEXT,updated_by INT,updated_at DATETIME)',
'CREATE TABLE freight_tariff_sets(id INT PRIMARY KEY,tariff_basis VARCHAR(30))',
'CREATE TABLE audit_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(40),entity_id VARCHAR(50),new_data LONGTEXT,created_at DATETIME)'
] as $sql)$pdo->exec($sql.' ENGINE=InnoDB');
$pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'inactive'),(4,'active'); INSERT INTO roles VALUES(1,'sysadmin','sysadmin'),(2,'editor','editor'); INSERT INTO user_roles VALUES(1,1),(2,2),(3,1); INSERT INTO permissions VALUES(1,'offers.edit'); INSERT INTO role_permissions VALUES(2,1); INSERT INTO offers VALUES(10,1,'draft'),(20,2,'draft'); INSERT INTO offer_blocks VALUES(1,'Frachtkosten-Tabelle','freight.table','table','freight','{}','justify'); INSERT INTO offer_freight_tariff_lines VALUES(1,10,100,0,10,10,1,'',1,NOW()),(2,20,200,0,777,777,1,'',1,NOW())");
$intro=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Bisherige <b>Einleitung</b> {{offer_number}}']]]],JSON_UNESCAPED_UNICODE);
$data=['post_content'=>'Alte Ausleitung','page_break_mode'=>'after','freight_tariff_set_id'=>42,'unrelated'=>['keep'=>true],'table_rows'=>[['Alt','100']]];
$pdo->prepare("INSERT INTO offer_block_instances VALUES(100,10,1,'freight.table','table','freight','Frachtkosten',?,?,1,'open',0,1,1,NOW()),(200,20,1,'freight.table','table','freight','Andere Fracht','Fremder Inhalt','{}',1,'open',0,0,1,NOW())")->execute([$intro,json_encode($data)]);
$read=fn()=>Texts::block($pdo,10,100);
$post=fn()=>['action'=>'save_offer_matrix','freight_text_present'=>'1','freight_text_revision'=>Texts::revision($read()),'edit_status'=>'open']+Texts::values($read());
$run=function(array $payload,int $actor=1,int $offer=10,int $block=100)use($pdo):string {
 $_SESSION['user_id']=$actor;$_POST=$payload;
 try{(new Save())->handle($pdo,$offer,$block,0);}catch(FreightTextRedirect $e){return $e->getMessage();}
 throw new RuntimeException('Missing redirect');
};
$before=$read();$payload=$post();$payload['offer_line_price']=[1=>'12,34',2=>'1'];$run($payload);
ftCheck(Texts::values($read())===Texts::values($before),'Unchanged legacy texts altered');
ftCheck((float)$pdo->query('SELECT net_price FROM offer_freight_tariff_lines WHERE id=1')->fetchColumn()===12.34,'Matrix not saved with texts');
ftCheck((float)$pdo->query('SELECT net_price FROM offer_freight_tariff_lines WHERE id=2')->fetchColumn()===777.0,'Other offer altered');
$payload=$post();$payload['content']='';$payload['post_content']='<p>Neue Ausleitung &amp; Bedingungen</p>';$payload['title']='Fracht individuell';$payload['page_break_mode']='before_after';$payload['text_align']='right';$run($payload);
$after=$read();ftCheck($after['content']==='' && Texts::values($after)['post_content']===$payload['post_content'],'Explicit empty/rich text did not roundtrip');
$stored=json_decode($after['data_json'],true);ftCheck($stored['table_rows']===$data['table_rows'] && $stored['unrelated']===$data['unrelated'] && $stored['freight_tariff_set_id']===42,'Historical data lost');
ftCheck((int)$after['page_break_before']===1 && (int)$after['page_break_after']===1,'Page flow not persisted');
$legacy=Texts::values($after);$run(['action'=>'save_offer_matrix','offer_line_price'=>[1=>'14,50']]);ftCheck(Texts::values($read())===$legacy,'Old open matrix form erased texts/settings');

$pdo->exec("CREATE TABLE offer_settings(setting_key VARCHAR(100) PRIMARY KEY,setting_value LONGTEXT,setting_type VARCHAR(20),label VARCHAR(150),description TEXT,is_active INT,created_at DATETIME,updated_at DATETIME) ENGINE=InnoDB");
$pdo->exec("INSERT INTO permissions VALUES(2,'offers.tariffs'); INSERT INTO role_permissions VALUES(2,2)");
$catalog=App\Services\FreightPriceUnitCatalog::class;
$unit=App\Services\OfferFreightPriceUnit::class;
$catalogPost=fn()=>['units'=>$catalog::read($pdo),'revision'=>$catalog::revision($catalog::read($pdo))];
$unitPost=function(string $choice)use($post,$read,$unit,$catalog,$pdo):array {
 $data=json_decode($read()['data_json'],true); $form=$unit::form(10,100,$data,$catalog::read($pdo));
 return $post()+[$unit::FIELD=>$choice,$unit::FIELD.'_revision'=>$form['revision'],$unit::FIELD.'_catalog_revision'=>$form['catalogRevision']];
};
$start=hrtime(true);
foreach(array_keys($catalog::defaults()) as $choice){
 $prices=$pdo->query('SELECT id,net_price,net_total FROM offer_freight_tariff_lines ORDER BY id')->fetchAll();
 $run($unitPost($choice)); $snap=$unit::snapshot(json_decode($read()['data_json'],true));
 ftCheck($snap['code']===$choice && $snap['label']===$catalog::defaults()[$choice]['label'],'Unit did not persist '.$choice);
 ftCheck($prices===$pdo->query('SELECT id,net_price,net_total FROM offer_freight_tariff_lines ORDER BY id')->fetchAll(),'Unit recalculated prices');
}
echo 'Six selection/save/reload cycles: '.round((hrtime(true)-$start)/1e6,2)." ms\n";
$run($unitPost('loading_meter_shipment'));
$legacySnapshot=$unit::snapshot(json_decode($read()['data_json'],true));
$run($post());ftCheck($unit::snapshot(json_decode($read()['data_json'],true))===$legacySnapshot,'Old form clears label');
$oldForm=$unitPost('shipment');
$edit=$catalogPost();$edit['units']['shipment']['label']='je transportierter Sendung';$edit['units']['loading_meter_shipment']['active']=0;$edit['new_label']='je Container';
$catalog::save($pdo,1,null,$edit);
ftCheck(count($catalog::read($pdo))===7,'Custom entry missing');
$form=$unit::form(10,100,json_decode($read()['data_json'],true),$catalog::read($pdo));
ftCheck($form['selected']==='__saved' && str_contains($form['options']['__saved'],'je Lademeter je Sendung'),'Deactivated snapshot lost');
$run($unitPost('__saved'));ftCheck($unit::snapshot(json_decode($read()['data_json'],true))===$legacySnapshot,'Keep updated historical label');
$url=$run($oldForm);ftCheck(str_contains($url,'freight-text-error'),'Stale catalog accepted');
$run($unitPost('shipment'));ftCheck($unit::snapshot(json_decode($read()['data_json'],true))['label']==='je transportierter Sendung','Fresh catalog label missing');
$staleUnit=$unitPost('kg');$run($unitPost('package'));$run($staleUnit);ftCheck($unit::snapshot(json_decode($read()['data_json'],true))['code']==='package','Concurrent unit overwrite');
$unknown=$unitPost('invalid');$run($unknown);ftCheck($unit::snapshot(json_decode($read()['data_json'],true))['code']==='package','Unknown unit accepted');
$run($unitPost('loading_meter_shipment'));ftCheck($unit::snapshot(json_decode($read()['data_json'],true))['code']==='package','Inactive unit accepted');
$custom=array_key_first(array_diff_key($catalog::read($pdo),$catalog::defaults()));$run($unitPost($custom));ftCheck($unit::snapshot(json_decode($read()['data_json'],true))['label']==='je Container','Custom unit not selectable');
// Editing catalog never changes stored offer data or the other offer.
$before=$read();$edit=$catalogPost();$edit['units'][$custom]['label']='je Container neu';$catalog::save($pdo,2,null,$edit);
ftCheck($before===$read(),'Catalog changed saved offer');
$run($unitPost('__saved'));ftCheck($unit::snapshot(json_decode($read()['data_json'],true))['label']==='je Container','Historical rename not preserved');
$run($unitPost($custom));ftCheck($unit::snapshot(json_decode($read()['data_json'],true))['label']==='je Container neu','Explicit new label not applied');
// Real authorization and audit rollback for both services.
foreach([3,4] as $actor){$edit=$catalogPost();$edit['new_label']='Denied '.$actor;try{$catalog::save($pdo,$actor,null,$edit);throw new RuntimeException('Unauthorized catalog save');}catch(DomainException){} }
try{$catalog::save($pdo,1,99,$catalogPost());throw new RuntimeException('Role view bypass');}catch(DomainException){}
$edit=$catalogPost();$catalog::save($pdo,1,null,$edit); // sysadmin has no direct grant or membership
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');try{$catalog::save($pdo,1,null,$edit);throw new RuntimeException('Revocation ignored');}catch(DomainException){}$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
foreach([2=>true,3=>false,4=>false] as $actor=>$allowed){$before=$unit::snapshot(json_decode($read()['data_json'],true));$run($unitPost('kg'),$actor);$after=$unit::snapshot(json_decode($read()['data_json'],true));ftCheck($allowed ? $after['code']==='kg' : $before===$after,'Unit auth '.$actor);}
$run($unitPost('package'),1,10,200);ftCheck($pdo->query('SELECT data_json FROM offer_block_instances WHERE id=200')->fetchColumn()==='{}','Foreign block changed');
$before=$catalog::read($pdo);$stale=$catalogPost();$edit=$stale;$edit['units']['kg']['label']='je Kilogramm';$catalog::save($pdo,1,null,$edit);
try{$catalog::save($pdo,1,null,$stale);throw new RuntimeException('Stale settings accepted');}catch(DomainException){}
foreach(['empty','duplicate','html','array','missing','order'] as $kind){$edit=$catalogPost();switch($kind){case 'empty':$edit['units']['kg']['label']=' ';break;case 'duplicate':$edit['new_label']=$edit['units']['kg']['label'];break;case 'html':$edit['new_label']='<script>x</script>';break;case 'array':$edit['units']['kg']['label']=[];break;case 'missing':unset($edit['units']['kg']);break;case 'order':$edit['units']['kg']['order']='abc';}
 try{$catalog::save($pdo,1,null,$edit);throw new RuntimeException('Invalid catalog accepted '.$kind);}catch(DomainException){}
}
$before=$catalog::read($pdo);$snapshot=$read();$edit=$catalogPost();$edit['new_label']='Rollback';
$pdo->exec("CREATE TRIGGER reject_unit_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
try{$catalog::save($pdo,1,null,$edit);throw new RuntimeException('Catalog audit ignored');}catch(PDOException){}
ftCheck($catalog::read($pdo)===$before,'Catalog audit rollback failed');
try{$run($unitPost('package'),1);throw new RuntimeException('Unit audit ignored');}catch(PDOException){}
ftCheck($read()===$snapshot,'Unit audit rollback failed');$pdo->exec('DROP TRIGGER reject_unit_audit');
$pdo->exec("UPDATE offers SET status='sent' WHERE id=10");$run($unitPost('package'),1);ftCheck($read()===$snapshot,'Locked offer changed');$pdo->exec("UPDATE offers SET status='draft' WHERE id=10");
$_ENV['TENANT_OFFER_READS']='1';$run($unitPost('package'),1);ftCheck($read()===$snapshot,'Tenant gate bypassed');$_ENV['TENANT_OFFER_READS']='0';
ftCheck((float)$pdo->query('SELECT net_price FROM offer_freight_tariff_lines WHERE id=2')->fetchColumn()===777.0,'Other tenant price changed');
echo "PASS price units: all six labels; custom/renamed/deactivated snapshots; old forms; concurrent catalog/block changes; invalid inputs; sysadmin/normal/inactive/revoked/role view; object boundary; tenant gate; locked offer; atomic audit rollback; unchanged prices.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
}
