<?php
declare(strict_types=1);
// Decision V4 (05.11.2026): the customer portal of further tenants is bound to the secure customer link. The link
// grant is checked on every use (hash, revocation, expiry, approved document, tenant access, workspace, tenant
// domain, switches) and a customer decision only changes the bound tenant's offer. Wenzel's token path unchanged.
// Connects ONLY to the socket of the isolated local MariaDB; creates and drops its own database.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
function linkAssert(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
$uid = posix_geteuid();
$runtime = getenv('WECONNECT_TRANSITION_TEST_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid;
linkAssert(str_starts_with($runtime,'/private/tmp/weconnect-mariadb-'.$uid) && !is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime mismatch');
linkAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only')->fetch();
linkAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1, 'Server is not the isolated local instance');
$database = 'weconnect_link_portal_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE app_tenants (id INT UNSIGNED PRIMARY KEY,code VARCHAR(40),name VARCHAR(100),access_enabled TINYINT,entry_domain VARCHAR(253))");
    $pdo->exec("CREATE TABLE tenant_workspace_releases (tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT)");
    $pdo->exec("CREATE TABLE customers (id INT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED,name VARCHAR(100))");
    $pdo->exec("CREATE TABLE offers (id INT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED,customer_id INT UNSIGNED,offer_number VARCHAR(50),title VARCHAR(100),status VARCHAR(20),offer_date DATE,valid_until DATE,hidden_at DATETIME,public_access_token CHAR(48),public_access_enabled TINYINT,customer_response_status VARCHAR(30),customer_response_reason TEXT,customer_response_at DATETIME,accepted_at DATETIME,rejected_at DATETIME,updated_at DATETIME,UNIQUE(tenant_id,id)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offer_documents (id INT UNSIGNED PRIMARY KEY,offer_id INT UNSIGNED,document_type VARCHAR(20),is_immutable TINYINT,archive_event VARCHAR(20),sha256 CHAR(64))");
    $pdo->exec("CREATE TABLE tenant_offer_customer_links (id INT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED,offer_id INT UNSIGNED,document_id INT UNSIGNED,token_hash CHAR(64),document_sha256 CHAR(64),expires_at DATETIME(6),revoked_at DATETIME(6))");
    $pdo->exec("CREATE TABLE offer_customer_actions (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,offer_id INT UNSIGNED,action_type VARCHAR(30),reason TEXT,customer_name VARCHAR(190),customer_email VARCHAR(190),ip_address VARCHAR(64),user_agent VARCHAR(500),created_at DATETIME)");
    $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel',1,'weconnect.wenzel-logistics.com'),(2,'globalmind','Global Mind',1,'weconnect.global-mind.at')");
    $pdo->exec("INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1)");
    $pdo->exec("INSERT INTO customers VALUES(1,NULL,'Kunde Wenzel'),(2,NULL,'Kunde Global Mind')");
    $pdo->exec("INSERT INTO offers(id,tenant_id,customer_id,offer_number,title,status,public_access_token,public_access_enabled) VALUES(1,1,1,'W-1','Wenzel','sent',NULL,0),(2,2,2,'GM-1','Global Mind','sent',NULL,0)");
    $sha = hash('sha256','pdf');
    $s = $pdo->prepare("INSERT INTO offer_documents VALUES(?,?,'pdf',1,'sent',?)");$s->execute([10,2,$sha]);$s->execute([11,1,$sha]);
    $token = bin2hex(random_bytes(32));
    $s = $pdo->prepare("INSERT INTO tenant_offer_customer_links VALUES(?,?,?,?,?,?,UTC_TIMESTAMP(6)+INTERVAL 30 DAY,NULL)");
    $s->execute([5,2,2,10,hash('sha256',$token),$sha]);

    $_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$_ENV['TENANT_PUBLIC_OFFER_LINKS']='1';
    $grant = new App\Tenancy\TenantOfferLinkGrant(5, hash('sha256',$token));
    $find = fn(string $host='weconnect.global-mind.at', ?App\Tenancy\TenantOfferLinkGrant $g=null) => App\Tenancy\TenantPublicOfferAccess::find($pdo, $g ?? $grant, $host);
    linkAssert((int)($find()['id'] ?? 0)===2 && $find()['tenant_name']==='Global Mind', 'Valid link grant of a further tenant denied');
    linkAssert(!array_key_exists('public_tenant_code',$find()), 'Internal tenant code leaked to the page');
    foreach (['weconnect.wenzel-logistics.com','evil.test','weconnect.global-mind.at.evil.test'] as $host) linkAssert($find($host)===null, 'Foreign host accepted: '.$host);
    linkAssert($find('weconnect.global-mind.at', new App\Tenancy\TenantOfferLinkGrant(5, hash('sha256','other')))===null, 'Wrong token hash accepted');
    linkAssert($find('weconnect.global-mind.at', new App\Tenancy\TenantOfferLinkGrant(6, hash('sha256',$token)))===null, 'Unknown link accepted');
    foreach ([
        ['tenant_offer_customer_links','revoked_at=UTC_TIMESTAMP(6)','revoked_at=NULL'],
        ['tenant_offer_customer_links','expires_at=UTC_TIMESTAMP(6)-INTERVAL 1 SECOND','expires_at=UTC_TIMESTAMP(6)+INTERVAL 30 DAY'],
        ['offer_documents','is_immutable=0','is_immutable=1'],
        ['offer_documents',"archive_event='draft'","archive_event='sent'"],
        ['offers','hidden_at=NOW()','hidden_at=NULL'],
        ['app_tenants','access_enabled=0','access_enabled=1'],
        ['tenant_workspace_releases','is_ready=0','is_ready=1'],
    ] as [$table,$deny,$restore]) {
        $pdo->exec("UPDATE $table SET $deny");linkAssert($find()===null,'Not rejected: '.$table.' '.$deny);
        $pdo->exec("UPDATE $table SET $restore");linkAssert($find()!==null,'Restore failed: '.$deny);
    }
    foreach (['TENANT_PUBLIC_OFFER_LINKS','TENANT_OFFER_READS'] as $flag) { $_ENV[$flag]='0';linkAssert($find()===null,'Switch bypass: '.$flag);$_ENV[$flag]='1'; }
    // Fix 27.11.2026: customers open the link without login, i.e. without tenant context in production.
    $_ENV['APP_ENV']='production';App\Tenancy\TenantRequestContext::reset(null,true);
    linkAssert(!App\Tenancy\OfferReadMode::enabled(),'Precondition: no tenant context');
    linkAssert((int)($find()['id'] ?? 0)===2,'Link denied without login in production');
    $tokenGrant=App\Tenancy\TenantOfferPublicLink::grantForToken($pdo,$token);
    linkAssert($tokenGrant!==null&&$tokenGrant->link===5&&$tokenGrant->tokenHash===hash('sha256',$token),'Token form not resolved to its link');
    linkAssert(App\Tenancy\TenantOfferPublicLink::grantForToken($pdo,str_repeat('b',64))===null&&App\Tenancy\TenantOfferPublicLink::grantForToken($pdo,str_repeat('a',48))===null,'Unknown or legacy token resolved as link');
    linkAssert(App\Tenancy\TenantOfferPublicLink::publicRequest(['token'=>$token])&&App\Tenancy\TenantOfferPublicLink::publicRequest(['link'=>'5'])&&App\Tenancy\TenantOfferPublicLink::publicRequest([],['token'=>$token]),'Customer link request not routed');
    linkAssert(!App\Tenancy\TenantOfferPublicLink::publicRequest(['token'=>str_repeat('a',48)])&&!App\Tenancy\TenantOfferPublicLink::publicRequest([]),'Legacy token or empty request routed to the link path');
    foreach (['TENANT_PUBLIC_OFFER_LINKS','TENANT_OFFER_READS'] as $flag) { $_ENV[$flag]='0';linkAssert($find()===null&&!App\Tenancy\TenantOfferPublicLink::publicRequest(['token'=>$token]),'Switch bypass without login: '.$flag);$_ENV[$flag]='1'; }
    $_ENV['APP_ENV']='local';App\Tenancy\TenantRequestContext::reset();
    // Wenzel's token path stays limited to Wenzel and its own binding (unchanged).
    linkAssert(App\Tenancy\TenantPublicOfferAccess::find($pdo, str_repeat('a',48), 'weconnect.global-mind.at')===null, 'Token path widened');

    // Session grant: only a stored, unexpired grant with a valid hash counts.
    $_SESSION = [];
    App\Tenancy\TenantOfferLinkGrant::remember(5, $token);
    $stored = App\Tenancy\TenantOfferLinkGrant::fromSession('5');
    linkAssert($stored !== null && $stored->tokenHash===hash('sha256',$token) && !in_array($token, array_map('strval', $_SESSION[App\Tenancy\TenantOfferLinkGrant::SESSION_KEY]['5']), true), 'Grant must store the hash, never the token');
    $_SESSION[App\Tenancy\TenantOfferLinkGrant::SESSION_KEY]['5']['until'] = time()-1;
    linkAssert(App\Tenancy\TenantOfferLinkGrant::fromSession(5)===null, 'Expired grant accepted');
    $_SESSION[App\Tenancy\TenantOfferLinkGrant::SESSION_KEY]['5'] = ['token_hash'=>'x','until'=>time()+60];
    linkAssert(App\Tenancy\TenantOfferLinkGrant::fromSession(5)===null && App\Tenancy\TenantOfferLinkGrant::fromSession('abc')===null, 'Malformed grant accepted');

    // Customer decision through the link grant: only the bound tenant offer changes; adapters receive the receipt.
    $calls = [];
    $adapter = function(array $offer,string $action,string $reason,string $name,string $email,array $receipt)use(&$calls){ $calls[] = [$action,(int)$receipt['offer']['tenant_id'],(int)$receipt['action_id']]; };
    $server = ['HTTP_HOST'=>'weconnect.global-mind.at','REMOTE_ADDR'=>'127.0.0.1','HTTP_USER_AGENT'=>'test'];
    linkAssert(App\Services\OfferPortalActionService::applyPublic($pdo,$grant,['customer_action'=>'rejected','reason'=>''],$server,$adapter,$adapter)===['error'=>'reason'], 'Reason requirement lost');
    $result = App\Services\OfferPortalActionService::applyPublic($pdo,$grant,['customer_action'=>'accepted','customer_name'=>'Kunde','customer_email'=>'kunde@example.test'],$server,$adapter,$adapter);
    linkAssert($result===['done'=>'accepted'], 'Acceptance through link failed: '.json_encode($result));
    $rows = $pdo->query('SELECT id,status,customer_response_status FROM offers ORDER BY id')->fetchAll();
    linkAssert($rows[1]['status']==='accepted' && $rows[1]['customer_response_status']==='accepted' && $rows[0]['status']==='sent' && $rows[0]['customer_response_status']===null, 'Decision changed the wrong offer');
    linkAssert(count($calls)===2 && $calls[0][0]==='accepted' && $calls[0][1]===2 && $calls[0][2]>0, 'Archive/notification adapters not called with the receipt');
    $wrongHost = App\Services\OfferPortalActionService::applyPublic($pdo,$grant,['customer_action'=>'accepted'],['HTTP_HOST'=>'weconnect.wenzel-logistics.com'],$adapter,$adapter);
    linkAssert($wrongHost===['error'=>'token'], 'Decision accepted on a foreign host');
    echo "tenant_offer_link_portal_mariadb_test OK\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
