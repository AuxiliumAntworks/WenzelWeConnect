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
$runtime='/private/tmp/weconnect-mariadb-'.posix_geteuid().'-freighttexts';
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
// Stale fields roll back the matrix and preserve the submitted draft.
$stale=$post();$pdo->exec("UPDATE offer_block_instances SET content='Parallel gespeichert' WHERE id=100");$stale['content']='Eigene Eingabe';$stale['offer_line_price']=[1=>'55'];$url=$run($stale);
ftCheck(str_contains($url,'freight-text-error') && $read()['content']==='Parallel gespeichert','Stale write accepted');
ftCheck((float)$pdo->query('SELECT net_price FROM offer_freight_tariff_lines WHERE id=1')->fetchColumn()===14.5,'Conflict partially wrote matrix');
$form=Texts::formData($pdo,10,100);ftCheck($form['values']['content']==='Eigene Eingabe' && $form['saved']['content']==='Parallel gespeichert','Conflict draft missing');
// Real permissions, account activity, role revocation, status and block boundaries.
foreach([2=>true,3=>false,4=>false] as $actor=>$allowed){$payload=$post();$payload['content']='Actor '.$actor;$old=$read()['content'];$run($payload,$actor);ftCheck($read()['content']===($allowed?'Actor '.$actor:$old),'Authority mismatch '.$actor);}
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');$payload=$post();$old=$read()['content'];$payload['content']='revoked';$run($payload,1);ftCheck($read()['content']===$old,'Role revocation ignored');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
$payload=$post();$payload['content']='wrong block';$run($payload,1,10,200);ftCheck($pdo->query('SELECT content FROM offer_block_instances WHERE id=200')->fetchColumn()==='Fremder Inhalt','Foreign block overwritten');
$pdo->exec("UPDATE offers SET status='sent' WHERE id=10");$run($payload);ftCheck($read()['content']===$old,'Locked offer changed');$pdo->exec("UPDATE offers SET status='draft' WHERE id=10");
$payload=$post();$payload['content']='audit must rollback';$payload['offer_line_price']=[1=>'99'];
$pdo->exec("CREATE TRIGGER reject_text_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
try{$run($payload);throw new RuntimeException('Audit failure ignored');}catch(PDOException){}
ftCheck($read()['content']===$old && !$pdo->inTransaction(),'Audit failure did not rollback');$pdo->exec('DROP TRIGGER reject_text_audit');
// Empty historical JSON, old title-based freight recognition, and no matrix.
$pdo->exec("UPDATE offer_block_instances SET data_json='',block_code='legacy',title='Frachtkosten alt' WHERE id=100");$payload=$post();$payload['content']='Alter Baustein ohne Matrix';$run($payload);ftCheck($read()['content']===$payload['content'],'Legacy empty JSON/no matrix failed');
// Legacy library classification must agree with the former settings page.
$pdo->exec("UPDATE offer_block_instances SET block_code=NULL,group_code=NULL,title='Alt' WHERE id=100; UPDATE offer_blocks SET name='Alt',block_type='freight_matrix' WHERE id=1");
ftCheck($read()!==null,'Library-only legacy freight type lost');
$pdo->exec("UPDATE offer_blocks SET block_type='table',group_code='freight_costs' WHERE id=1");
ftCheck($read()!==null,'Library-only legacy freight group lost');
$pdo->exec("UPDATE offer_blocks SET code='freight.spot' WHERE id=1");
ftCheck($read()===null,'Spot block incorrectly merged');
$pdo->exec("UPDATE offer_blocks SET code='freight.table' WHERE id=1; UPDATE offer_block_instances SET is_enabled=0 WHERE id=100");
ftCheck($read()===null,'Disabled block editable');
$pdo->exec('UPDATE offer_block_instances SET is_enabled=1 WHERE id=100');
$_ENV['TENANT_OFFER_READS']='1';$payload=$post();$payload['content']='tenant forbidden';$run($payload);ftCheck($read()['content']==='Alter Baustein ohne Matrix','Disabled tenant path activated');$_ENV['TENANT_OFFER_READS']='0';
echo "PASS: existing/empty/Editor.js/HTML texts; matrix+texts+audit transaction; historical JSON; old open forms; stale drafts; normal user; sysadmin without grant; inactive user; role revocation; offer/block boundaries; locked offers; tenant gate; no matrix.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
}
