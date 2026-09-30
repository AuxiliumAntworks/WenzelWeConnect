<?php
declare(strict_types=1);
namespace App\Core {
    final class Database {
        public static \PDO $connection;
        public static function pdo(): \PDO {return self::$connection;}
    }
}
namespace {
require dirname(__DIR__).'/vendor/autoload.php';
use App\Auth\{Auth,SysadminAccess};
use App\Database\MigrationRunner;
use App\Tenancy\{AccessLevel,TenantAccess,TenantPermissionResolver,OfferActionPermissionResolver,OfferActionCatalog,OfferObjectPermission,TenantOfferReader,OfferReadFilter,TenantScopeReadFilter,TenantWorkspace,TenantLoginAccess};
function repairAssert(bool $condition,string $message):void {if(!$condition)throw new \RuntimeException($message);}
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
repairAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
repairAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events, @@sql_mode sql_mode')->fetch();
repairAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF', 'Server is not the isolated local instance');
repairAssert(str_starts_with($server['version'],'10.11.'), 'Expected MariaDB 10.11');
$database = 'weconnect_global_sysadmin_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    \App\Core\Database::$connection=$pdo;
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20)) ENGINE=InnoDB");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'active'),(4,'locked'),(5,'disabled'),(6,'active')");
    $pdo->exec("INSERT INTO roles VALUES(1,'SYSADMIN','System'),(2,'legacy','Sysadmin'),(3,'superadmin','Superadmin'),(4,'viewer','Viewer')");
    $pdo->exec('INSERT INTO user_roles VALUES(1,1),(2,2),(3,3),(4,1),(5,1)');
    $pdo->exec('CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(100)); CREATE TABLE role_permissions(role_id INT,permission_id INT)');
    $pdo->exec("INSERT INTO permissions VALUES(1,'existing'); INSERT INTO role_permissions VALUES(4,1)");
    $pdo->exec('CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY,name VARCHAR(100)) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE offers(id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED,offer_number VARCHAR(50),title VARCHAR(100),status VARCHAR(20),hidden_at DATETIME NULL) ENGINE=InnoDB');
    foreach(['tenant-foundation.sql','tenant-permissions.sql','tenant-action-permissions.sql','tenant-offer-ownership.sql','tenant-offer-scopes.sql','tenant-workspace.sql','tenant-domains.sql'] as $file) {
        foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql)$pdo->exec($sql);
    }
    $pdo->exec('UPDATE app_tenants SET access_enabled=1 WHERE id IN(1,2)');
    $pdo->exec('INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1),(3,0)');
    foreach([1,2] as $tenant) {
        foreach(['offers','leads','tenders','tenders.delivery'] as $scope)$pdo->prepare('INSERT INTO tenant_permission_scopes VALUES(?,?,1)')->execute([$tenant,$scope]);
        $pdo->prepare("INSERT INTO tenant_action_policies VALUES(?,'offers',1)")->execute([$tenant]);
    }
    $pdo->exec("INSERT INTO customers(id,name,tenant_id) VALUES(1,'First',1),(2,'Second',2)");
    $pdo->exec("INSERT INTO offers VALUES(1,1,'A','First','draft',NULL,1),(2,2,'B','Second','draft',NULL,2),(3,1,'H','Hidden','draft',NOW(),1)");
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(6,1,'active')");
    $pdo->exec('INSERT INTO tenant_offer_creators VALUES(1,3,6)');
    // Optional tables and repeat execution: no changes to memberships, recipients or object FKs.
    $migration=MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/366_global_sysadmin_actors.sql'));
    foreach($migration as $sql)$pdo->exec($sql);
    foreach(['tenant_offer_internal_deliveries','tenant_offer_approval_notifications','tenant_offer_sent_notifications'] as $table) {
        $pdo->exec('CREATE TABLE '.$table.' (id INT PRIMARY KEY,tenant_id INT UNSIGNED,offer_id INT UNSIGNED,actor_id INT UNSIGNED,recipient_user_id INT UNSIGNED,reconciled_by INT UNSIGNED NULL,
            FOREIGN KEY(tenant_id,offer_id) REFERENCES offers(tenant_id,id),
            FOREIGN KEY(actor_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id),
            FOREIGN KEY(recipient_user_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id)'.($table==='tenant_offer_internal_deliveries'?', FOREIGN KEY(reconciled_by,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id)':'').') ENGINE=InnoDB');
    }
    foreach([1,2] as $repeat)foreach($migration as $sql)$pdo->exec($sql);
    repairAssert((int)$pdo->query('SELECT user_id FROM tenant_offer_creators WHERE tenant_id=1 AND offer_id=3')->fetchColumn()===6,'Migration changed historical creator');
    $pdo->exec('INSERT INTO tenant_offer_creators VALUES(1,1,1)');
    foreach(['tenant_offer_internal_deliveries','tenant_offer_approval_notifications','tenant_offer_sent_notifications'] as $table) {
        $pdo->exec('INSERT INTO '.$table.' VALUES(1,1,1,1,6,2)');
        try {$pdo->exec('INSERT INTO '.$table.' VALUES(2,1,2,1,6,2)');throw new RuntimeException('Foreign object FK removed');}catch(PDOException $e){repairAssert(($e->errorInfo[1]??0)===1452,'Unexpected FK error');}
        try {$pdo->exec('INSERT INTO '.$table.' VALUES(2,1,1,999,6,2)');throw new RuntimeException('Actor FK removed');}catch(PDOException $e){repairAssert(($e->errorInfo[1]??0)===1452,'Unexpected actor FK error');}
        try {$pdo->exec('INSERT INTO '.$table.' VALUES(2,1,1,1,2,2)');throw new RuntimeException('Recipient restriction removed');}catch(PDOException $e){repairAssert(($e->errorInfo[1]??0)===1452,'Unexpected recipient FK error');}
    }
    $permissions=new TenantPermissionResolver($pdo);$actions=new OfferActionPermissionResolver($pdo);
    $objects=new OfferObjectPermission($pdo);$reader=new TenantOfferReader($pdo);
    $scopeAllowed=static function(int $actor,int $tenant,string $scope,int $minimum=3)use($pdo):bool {
        $f=TenantScopeReadFilter::forUser($actor,$tenant,$scope,'test_',$minimum);
        $s=$pdo->prepare('SELECT '.$f['where']);$s->execute($f['params']);return (bool)$s->fetchColumn();
    };
    $filteredIds=static function(int $actor,int $tenant)use($pdo):array {
        $f=OfferReadFilter::forAction($actor,$tenant,'action.offers.edit','global_');
        $s=$pdo->prepare('SELECT o.id FROM offers o WHERE '.implode(' AND ',$f['where']).' ORDER BY o.id');$s->execute($f['params']);return array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
    };
    $_ENV['APP_ENV']='local';$_ENV['TENANT_WORKSPACE_UI']='1';
    $workspace=new TenantWorkspace($pdo,'127.0.0.1:8088');
    foreach([1,2] as $actor) {
        $_SESSION=['user_id'=>$actor];
        repairAssert(Auth::isSysadmin()&&Auth::can('not-yet-registered'),'Global role did not grant general permissions');
        repairAssert(count((new TenantAccess($pdo))->availableForUser($actor))===2,'Sysadmin needs a membership');
        repairAssert(count($workspace->available($actor))===2,'Workspace excluded Sysadmin');
        repairAssert(TenantLoginAccess::allows($pdo,$actor,['HTTP_HOST'=>'weconnect.wenzel-logistics.com']),'Sysadmin login requires a membership');
        foreach([1,2] as $tenant) {
            foreach(['offers','leads','tenders','tenders.delivery'] as $scope) {
                repairAssert($permissions->resolve($actor,$tenant,$scope)->effective===AccessLevel::Write,'Missing global scope authority');
                repairAssert($scopeAllowed($actor,$tenant,$scope),'Embedded read/write filter excluded Sysadmin');
            }
            foreach(array_keys(OfferActionCatalog::LABELS) as $action)repairAssert($actions->resolve($actor,$tenant,'action.offers.'.$action)->permissionGranted,'Action excluded Sysadmin: '.$action);
            repairAssert($objects->permits($actor,$tenant,$tenant,'action.offers.edit'),'Unassigned object denied');
            repairAssert($reader->find($actor,$tenant,$tenant)!==null,'Reader denied Sysadmin');
        }
        repairAssert(!$objects->permits($actor,1,2,'action.offers.edit'),'Wrong tenant/object combination accepted');
        repairAssert($reader->find($actor,1,2)===null&&$reader->find($actor,1,3)===null,'Reader exposed foreign or hidden record');
        repairAssert($filteredIds($actor,1)===[1,3],'Embedded offer filter did not retain tenant boundary');
        repairAssert(!$scopeAllowed($actor,999,'offers'),'Unknown tenant accepted');
        repairAssert(!$scopeAllowed($actor,1,'unknown'),'Unknown scope accepted');
        $session=[];$state=$workspace->state($actor,$session);$workspace->select($actor,2,$state['revision'],$session);
        repairAssert((int)$workspace->state($actor,$session)['current']['id']===2,'Workspace selection denied');
    }
    foreach([3,4,5,6,0,999] as $actor) {
        repairAssert(!SysadminAccess::allows($pdo,$actor),'Ordinary/inactive user has global authority');
        repairAssert($permissions->resolve($actor,1,'offers')->effective===AccessLevel::None,'Ordinary/inactive user gained data access');
        repairAssert(!$actions->resolve($actor,1,'action.offers.edit')->permissionGranted,'Ordinary/inactive user gained actions');
        repairAssert(!$objects->permits($actor,1,1,'action.offers.edit'),'Ordinary/inactive user gained object access');
        repairAssert(!$scopeAllowed($actor,1,'tenders'),'Ordinary/inactive user gained embedded access');
    }
    // An explicit role-view remains a deliberate simulation, not inherited full authority.
    $_SESSION=['user_id'=>1,'superadmin_view_role_id'=>4];
    repairAssert(Auth::can('existing')&&!Auth::can('not-yet-registered'),'Role-view simulation lost its selected permissions');
    // A personal denial/disabled membership cannot downgrade the active global Sysadmin.
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(1,1,'disabled')");
    $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,1,'offers',0)");
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,1,'offers','action.offers.edit',0)");
    repairAssert($actions->resolve(1,1,'action.offers.edit')->permissionGranted&&$objects->permits(1,1,1,'action.offers.edit'),'Personal denial overrode global authority');
    repairAssert($permissions->resolve(1,1,'offers')->effective===AccessLevel::Write&&$scopeAllowed(1,1,'offers'),'Personal denial overrode global data authority');
    // Technical releases are not per-user permissions and remain effective.
    $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=0 WHERE tenant_id=1 AND scope_code='offers'");
    repairAssert(!$actions->resolve(1,1,'action.offers.view')->permissionGranted&&!$scopeAllowed(1,1,'offers'),'Disabled scope bypassed');
    $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=1 WHERE tenant_id=1 AND scope_code='offers'");
    $pdo->exec("UPDATE tenant_action_policies SET is_enabled=0 WHERE tenant_id=1");
    repairAssert(!$objects->permits(1,1,1,'action.offers.edit'),'Disabled action policy bypassed');
    $pdo->exec("UPDATE tenant_action_policies SET is_enabled=1 WHERE tenant_id=1");
    $pdo->exec('UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=1');
    repairAssert(!$scopeAllowed(1,1,'tenders'),'Unready workspace bypassed');
    $pdo->exec('UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=1');
    $pdo->exec('UPDATE app_tenants SET access_enabled=0 WHERE id=1');
    repairAssert(!$actions->resolve(1,1,'action.offers.view')->permissionGranted&&!$scopeAllowed(1,1,'tenders'),'Disabled tenant bypassed');
    repairAssert(TenantLoginAccess::allows($pdo,1,['HTTP_HOST'=>'weconnect.wenzel-logistics.com']),'Disabled operational tenant blocked Sysadmin administration login');
    repairAssert(!TenantLoginAccess::allows($pdo,1,['HTTP_HOST'=>'unknown.example.test','HTTP_X_FORWARDED_HOST'=>'weconnect.wenzel-logistics.com']),'Sysadmin accepted forged/unknown host');
    repairAssert(!TenantLoginAccess::allows($pdo,4,['HTTP_HOST'=>'weconnect.wenzel-logistics.com']),'Locked Sysadmin accepted for administration login');
    $pdo->exec('UPDATE app_tenants SET access_enabled=1 WHERE id=1');
    // Same instances observe role revocation and account locks immediately.
    $pdo->exec('DELETE FROM user_roles WHERE user_id=1');$_SESSION=['user_id'=>1];
    repairAssert(!Auth::isSysadmin()&&!Auth::can('not-yet-registered'),'Auth cached revoked Sysadmin');
    repairAssert($permissions->resolve(1,1,'offers')->effective===AccessLevel::None&&!$scopeAllowed(1,1,'tenders'),'Scope cached revoked Sysadmin');
    repairAssert(!$objects->permits(1,1,1,'action.offers.edit')&&$reader->find(1,1,1)===null&&$filteredIds(1,1)===[],'Object/read filter cached revoked Sysadmin');
    $pdo->exec("UPDATE users SET status='locked' WHERE id=2");
    repairAssert(!SysadminAccess::allows($pdo,2)&&!$scopeAllowed(2,1,'tenders')&&$workspace->available(2)===[],'Account lock ignored');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM user_tenant_memberships')->fetchColumn()===2,'Implicit membership created');
    echo "Global Sysadmin: Auth, both role identifiers, tenants/workspaces, all offer actions, embedded filters, object boundaries, explicit denial override, technical gates, role-view, revocation and idempotent actor-FK migration passed.\n";
} finally {if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
}
