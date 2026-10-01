<?php
declare(strict_types=1);

namespace App\Services {
    // Transport boundary: no SMTP, Graph, queue or production bootstrap is loaded.
    final class CustomerActivityNotificationService {
        public static array $calls=[];
        public static function notify(\PDO $pdo,string $event,int $id,?int $actor=null): void {
            self::$calls[]=['id'=>$id,'transaction'=>$pdo->inTransaction()];
        }
    }
}
namespace {
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class,'App\\')) require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
});
use App\Tenancy\OfferCreatorRegistration as Creator;
use App\Services\OfferFormSaveService;
use App\Services\OfferCloneService;
use App\Services\CustomerActivityNotificationService as Notifications;
function creatorAssert(bool $value,string $message): void { if(!$value)throw new \RuntimeException($message); }
function current_user_is_superadmin(): bool { return true; }
function expectCreatorFailure(callable $fn,string $contains): void {
    try{$fn();}catch(\Throwable $e){creatorAssert(str_contains($e->getMessage(),$contains),'Unexpected failure: '.$e->getMessage());return;}
    throw new \RuntimeException('Expected failure: '.$contains);
}
final class CreatorTestPdo extends \PDO {
    public string $failure='';
    public function prepare(string $query,array $options=[]): \PDOStatement|false {
        if($this->failure!==''&&str_starts_with($query,$this->failure))throw new \PDOException('Injected creator test failure');
        return parent::prepare($query,$options);
    }
    public function lastInsertIdForTable(string $table): string|false {return parent::lastInsertId();}
}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
creatorAssert(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Isolated runtime ownership');
creatorAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$user=posix_getpwuid($uid)['name'];
$dsn='mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
$p=new CreatorTestPdo($dsn,$user,'',$options);
$server=$p->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
creatorAssert(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Synthetic socket-only server');
$db='weconnect_offer_creator_test_'.bin2hex(random_bytes(6));
$p->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try {
    $p->exec('USE `'.$db.'`');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$p);
    $p->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20)); INSERT INTO users VALUES(1,'active'),(2,'active')");
    $p->exec("CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY,code VARCHAR(40)); INSERT INTO app_tenants VALUES(1,'wenzel'),(2,'other')");
    $p->exec("CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY,name VARCHAR(100)); INSERT INTO customers VALUES(1,'Synthetic company')");
    $p->exec('CREATE TABLE customer_contacts(id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED); INSERT INTO customer_contacts VALUES(1,1)');
    $p->exec('CREATE TABLE offers(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id INT UNSIGNED,offer_company_id INT UNSIGNED,offer_number VARCHAR(80) UNIQUE,title VARCHAR(200),customer_id INT UNSIGNED,customer_contact_id INT UNSIGNED,created_by INT UNSIGNED,updated_by INT UNSIGNED,created_at DATETIME,updated_at DATETIME,status VARCHAR(40),approval_status VARCHAR(40),version_root_id INT UNSIGNED,version_number INT,source_offer_id INT UNSIGNED,UNIQUE KEY(tenant_id,id)) ENGINE=InnoDB');
    $p->exec('CREATE TABLE offer_settings(setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT,setting_type VARCHAR(20),label VARCHAR(200),description TEXT,is_active TINYINT,created_at DATETIME,updated_at DATETIME) ENGINE=InnoDB');
    App\Services\OfferCompanyService::ensureSchema($p);
    App\Services\LoadSecuringService::ensureSchema($p);
    App\Services\OfferCustomerContactService::ensureSchema($p);
    $form=new OfferFormSaveService();
    $post=['customer_id'=>1,'customer_contact_id'=>1,'offer_company_id'=>1,'title'=>'Original title','status'=>'draft'];
    App\Core\Audit::ensureChangeLogStorage($p);
    $p->exec("CREATE TABLE audit_logs(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED,event_type VARCHAR(100),entity_type VARCHAR(100),entity_id VARCHAR(100),ip_address VARCHAR(45),user_agent TEXT,old_data JSON,new_data JSON,message TEXT,created_at DATETIME) ENGINE=InnoDB");
    // Older schemas continue to work before creator storage is installed.
    creatorAssert(!Creator::available($p),'Unexpected creator table');
    $legacy=$form->save($p,0,[],$post,1)['id'];
    creatorAssert($legacy>0&&!$p->inTransaction(),'Pre-migration legacy creation');
    $p->exec('CREATE TABLE tenant_offer_creators(tenant_id INT UNSIGNED NOT NULL,offer_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED NOT NULL,PRIMARY KEY(tenant_id,offer_id),FOREIGN KEY(tenant_id,offer_id) REFERENCES offers(tenant_id,id),FOREIGN KEY(user_id) REFERENCES users(id)) ENGINE=InnoDB');
    // No membership/role/grant tables: recording an authenticated Sysadmin creator must not require them.
    $before=(int)$p->query('SELECT COUNT(*) FROM offers')->fetchColumn();
    $p->failure='SELECT TABLE_NAME FROM information_schema.TABLES';
    expectCreatorFailure(fn()=>$form->save($p,0,[],$post,1),'Injected creator test failure');$p->failure='';
    creatorAssert((int)$p->query('SELECT COUNT(*) FROM offers')->fetchColumn()===$before,'Metadata errors must not silently skip creator capture');
    $id=$form->save($p,0,[],$post,1)['id'];
    $mapping=fn(int $offer)=>(int)$p->query('SELECT user_id FROM tenant_offer_creators WHERE tenant_id=1 AND offer_id='.$offer)->fetchColumn();
    creatorAssert($mapping($id)===1&&!$p->inTransaction(),'New offer creator and committed transaction');
    creatorAssert(end(Notifications::$calls)===['id'=>$id,'transaction'=>false],'Existing notification occurs after commit');
    $row=$p->query('SELECT * FROM offers WHERE id='.$id)->fetch();
    $result=$form->save($p,$id,$row,$post+['owner_user_id'=>2],2);
    creatorAssert($result['owner_changed']&&$mapping($id)===1&&(int)$p->query('SELECT created_by FROM offers WHERE id='.$id)->fetchColumn()===2,'Owner changes must preserve original creator');
    $p->beginTransaction();Creator::register($p,1,$id,1);$p->commit();
    creatorAssert($mapping($id)===1,'Repeat registration after owner change');
    expectCreatorFailure(fn()=>Creator::register($p,1,$id,1),'laufende Transaktion');
    $p->beginTransaction();
    expectCreatorFailure(fn()=>Creator::register($p,1,$id,2),'darf nicht geändert');
    expectCreatorFailure(fn()=>Creator::register($p,2,$id,1),'Angebotsmandanten');
    expectCreatorFailure(fn()=>Creator::register($p,1,999999,1),'Angebotsmandanten');
    expectCreatorFailure(fn()=>Creator::register($p,1,$legacy,2),'Neuanlage');
    $p->rollBack();
    foreach(['version','duplicate'] as $mode){
        $clone=OfferCloneService::create($p,$id,2,$mode);
        creatorAssert($mapping($clone)===2&&$mapping($id)===1,'Clone/version must record copying actor, preserve source');
        creatorAssert((string)$p->query('SELECT status FROM offers WHERE id='.$clone)->fetchColumn()==='draft','Draft workflow preserved');
    }
    $operations=[
        'create'=>fn()=>$form->save($p,0,[],$post,1)['id'],
        'version'=>fn()=>OfferCloneService::create($p,$id,2,'version'),
        'duplicate'=>fn()=>OfferCloneService::create($p,$id,2,'duplicate'),
    ];
    foreach($operations as $name=>$operation){
        foreach([false,true] as $outer){
            $before=(int)$p->query('SELECT COUNT(*) FROM offers')->fetchColumn();
            $beforeCreators=(int)$p->query('SELECT COUNT(*) FROM tenant_offer_creators')->fetchColumn();
            $calls=count(Notifications::$calls);
            if($outer)$p->beginTransaction();
            $p->failure='INSERT INTO tenant_offer_creators';
            expectCreatorFailure($operation,'Injected creator test failure');$p->failure='';
            creatorAssert($p->inTransaction()===$outer,$name.' failure transaction ownership');
            if($outer)$p->rollBack();
            creatorAssert((int)$p->query('SELECT COUNT(*) FROM offers')->fetchColumn()===$before,$name.' rollback header');
            creatorAssert((int)$p->query('SELECT COUNT(*) FROM tenant_offer_creators')->fetchColumn()===$beforeCreators,$name.' rollback mapping');
            creatorAssert(count(Notifications::$calls)===$calls,$name.' failure must not notify');
        }
        $before=(int)$p->query('SELECT COUNT(*) FROM offers')->fetchColumn();
        $p->beginTransaction();$new=$operation();
        creatorAssert($p->inTransaction()&&$mapping($new)>0,$name.' outer transaction remains open');
        $p->rollBack();
        creatorAssert((int)$p->query('SELECT COUNT(*) FROM offers')->fetchColumn()===$before&&$mapping($new)===0,$name.' caller rollback removes both');
    }
    // A later child-copy error also rolls back the already recorded creator.
    $p->exec('CREATE TABLE offer_block_instances(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,offer_id INT UNSIGNED,sort_order INT,title VARCHAR(100),created_at DATETIME,updated_at DATETIME) ENGINE=InnoDB');
    $p->exec("INSERT INTO offer_block_instances(offer_id,sort_order,title) VALUES($id,1,'Unchanged block')");
    $before=(int)$p->query('SELECT COUNT(*) FROM tenant_offer_creators')->fetchColumn();
    $p->failure='INSERT INTO offer_block_instances';
    expectCreatorFailure(fn()=>OfferCloneService::create($p,$id,2),'Injected creator test failure');$p->failure='';
    creatorAssert((int)$p->query('SELECT COUNT(*) FROM tenant_offer_creators')->fetchColumn()===$before&&!$p->inTransaction(),'Later failure rolls creator back');
    // A second connection cannot overwrite or race registration while the parent is locked.
    $other=new PDO($dsn,$user,'',$options);$other->exec('USE `'.$db.'`');$other->exec('SET innodb_lock_wait_timeout=1');
    $p->beginTransaction();Creator::register($p,1,$id,1);
    $other->beginTransaction();expectCreatorFailure(fn()=>Creator::register($other,1,$id,2),'Lock wait timeout');$other->rollBack();$p->commit();
    creatorAssert($mapping($id)===1,'Concurrent conflicting registration preserves creator');
    $other=null;
    // Exercise the real audit connection too: audit inserts must not replace the offer ID
    // or implicitly commit the outer transaction.
    $audited=new App\Core\AuditedPDO($dsn,$user,'',$options);$audited->exec('USE `'.$db.'`');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$audited);
    $_SESSION['user_id']=1;
    $auditedId=$form->save($audited,0,[],$post,1)['id'];
    creatorAssert($mapping($auditedId)===1,'Audited PDO resolves the offer ID despite audit inserts');
    $before=(int)$p->query('SELECT COUNT(*) FROM offers')->fetchColumn();
    $audited->beginTransaction();$rolled=$form->save($audited,0,[],$post,1)['id'];
    creatorAssert($audited->inTransaction(),'Audit must preserve caller transaction');$audited->rollBack();
    creatorAssert((int)$p->query('SELECT COUNT(*) FROM offers')->fetchColumn()===$before&&$mapping($rolled)===0,'Real audit rollback removes header and creator');
    $audited=null;
    echo "Offer creator MariaDB: create/duplicate/version, owner change, old schema, idempotence, tenant mismatch, failure rollback, caller transactions, notification timing and concurrent lock passed.\n";
} finally {
    if($p->inTransaction())$p->rollBack();
    if(isset($other)&&$other instanceof PDO&&$other->inTransaction())$other->rollBack();
    $p->exec('DROP DATABASE `'.$db.'`');
}
}
