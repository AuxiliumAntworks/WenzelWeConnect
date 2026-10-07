<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/app/Core/DatabaseSchema.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantOfferContentSnapshot.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantOfferApprovalWorkflow.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantOfferDeliveredState.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantOfferApprovalTransitionInventory.php';

use App\Tenancy\TenantOfferApprovalTransitionInventory;
use App\Tenancy\TenantOfferApprovalWorkflow;
use App\Tenancy\TenantOfferContentSnapshot;

function approvalTransitionAssert(bool $condition,string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$uid = posix_geteuid();
$runtime = getenv('WECONNECT_TRANSITION_TEST_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid;
approvalTransitionAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid,'Local runtime ownership mismatch');
approvalTransitionAssert(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1','Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
approvalTransitionAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1 && $server['events'] === 'OFF','Server is not the isolated local instance');

$database = 'weconnect_approval_transition_test_'.bin2hex(random_bytes(6));
$filesRoot = '/private/tmp/weconnect-approval-transition-'.$uid.'-'.bin2hex(random_bytes(6));
mkdir($filesRoot.'/storage/offer_pdf_archive',0700,true);
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE offers(id INT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL,offer_number VARCHAR(40),title VARCHAR(100),status VARCHAR(30),approval_status VARCHAR(30),approval_mode VARCHAR(10),updated_at DATETIME NULL,UNIQUE(tenant_id,id)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO offers VALUES
        (1,1,'A-1','Mit Archiv','approved','approved','all',NOW()),
        (2,1,'A-2','Ohne Archiv','approved','approved','all',NOW()),
        (3,1,'A-3','Angefordert','review','requested','any',NOW()),
        (4,1,'A-4','Aktuell gebunden','approved','approved','all',NOW()),
        (5,1,'A-5','Veraltete Bindung','approved','approved','all',NOW()),
        (6,2,'B-1','Anderer Mandant','review','requested','all',NOW())");
    $pdo->exec("CREATE TABLE offer_approvals(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,offer_id INT UNSIGNED NOT NULL,status VARCHAR(30),created_at DATETIME,updated_at DATETIME) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO offer_approvals(offer_id,status,created_at,updated_at) VALUES(1,'approved',NOW(),NOW()),(3,'pending',NOW(),NOW()),(4,'approved',NOW(),NOW()),(5,'approved',NOW(),NOW())");
    $pdo->exec("CREATE TABLE offer_documents(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,offer_id INT UNSIGNED NOT NULL,document_type VARCHAR(20),archive_event VARCHAR(30),file_path VARCHAR(500),file_size INT UNSIGNED,sha256 CHAR(64),is_immutable TINYINT,archived_at DATETIME,created_at DATETIME) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE tenant_offer_approval_documents(tenant_id INT UNSIGNED,offer_id INT UNSIGNED,document_id INT UNSIGNED,business_hash CHAR(64),requested_by INT UNSIGNED,created_at DATETIME,PRIMARY KEY(tenant_id,offer_id)) ENGINE=InnoDB");

    $documents = [];
    $addDocument = static function(int $offer,string $event) use($pdo,$filesRoot,&$documents): int {
        $binary = "%PDF-1.4\nsynthetic approval archive $offer $event\n";
        $directory = $filesRoot.'/storage/offer_pdf_archive/2026/09/'.$offer;
        mkdir($directory,0700,true);
        $filename = 'offer-'.$offer.'-'.$event.'.pdf';
        file_put_contents($directory.'/'.$filename,$binary);
        $path = 'storage/offer_pdf_archive/2026/09/'.$offer.'/'.$filename;
        $query = $pdo->prepare("INSERT INTO offer_documents(offer_id,document_type,archive_event,file_path,file_size,sha256,is_immutable,archived_at,created_at) VALUES(?,'pdf',?,?,?,?,1,NOW(),NOW())");
        $query->execute([$offer,$event,$path,strlen($binary),hash('sha256',$binary)]);
        return $documents[$offer] = (int)$pdo->lastInsertId();
    };
    $addDocument(1,'approved');
    $addDocument(3,'approval_requested');
    $addDocument(4,'approved');
    $addDocument(5,'approved');
    $addDocument(6,'approval_requested');

    $snapshot = (new TenantOfferContentSnapshot($pdo))->capture(1,4);
    $currentHash = TenantOfferApprovalWorkflow::businessHash($snapshot);
    $query = $pdo->prepare('INSERT INTO tenant_offer_approval_documents VALUES(?,?,?,?,1,NOW())');
    $query->execute([1,4,$documents[4],$currentHash]);
    $query->execute([1,5,$documents[5],str_repeat('a',64)]);

    // A diagnostic must not rewrite any historical decisions, documents or new bindings.
    $databaseState = static function() use ($pdo): array {
        $state = [];
        foreach (['offers','offer_approvals','offer_documents','tenant_offer_approval_documents'] as $table) {
            $order = $table === 'tenant_offer_approval_documents' ? 'tenant_id,offer_id' : 'id';
            $state[$table] = $pdo->query('SELECT * FROM '.$table.' ORDER BY '.$order)->fetchAll();
        }
        return $state;
    };
    $fileState = static function() use ($filesRoot): array {
        $state = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($filesRoot,FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile()) $state[$file->getPathname()] = hash_file('sha256',$file->getPathname());
        }
        ksort($state);
        return $state;
    };
    $beforeDatabase = $databaseState();
    $beforeFiles = $fileState();
    $service = new TenantOfferApprovalTransitionInventory($pdo,$filesRoot);
    $all = $service->inspect();
    approvalTransitionAssert($all['report_version'] === 2 && !array_key_exists('requires_new_approval_round',$all),'Report still prescribes a new approval round');
    approvalTransitionAssert($all['mode'] === 'read_only' && $all['counts']['total'] === 6,'Historical case inventory is incomplete');
    approvalTransitionAssert($all['counts']['approved'] === 4 && $all['counts']['requested'] === 2,'Approval status totals are wrong');
    approvalTransitionAssert($all['counts']['already_bound_current'] === 1 && $all['counts']['binding_review_required'] === 1,'Binding classification is wrong');
    approvalTransitionAssert($all['counts']['historical_approved_archive_unbound'] === 1,'Approved archive evidence classification is wrong');
    approvalTransitionAssert($all['counts']['historical_approved_without_archive'] === 1,'Missing approved archive classification is wrong');
    approvalTransitionAssert($all['counts']['historical_request_unbound'] === 2,'Historical request classification is wrong');
    approvalTransitionAssert($all['requires_compatible_transition'] === 4 && $all['requires_manual_review'] === 1,'Transition totals are wrong');

    $tenant = $service->inspect(1);
    approvalTransitionAssert($tenant['counts']['total'] === 5 && $tenant['counts']['requested'] === 1,'Tenant filter crossed the boundary');
    $byId = [];
    foreach ($tenant['cases'] as $case) $byId[$case['offer_id']] = $case;
    approvalTransitionAssert($byId[1]['archives']['approved'][0]['integrity'] === 'ok' && $byId[1]['next_action'] === 'prepare_compatible_transition','Approved archive evidence was treated as a current approval');
    approvalTransitionAssert($byId[2]['classification'] === 'historical_approved_without_archive','Missing archive was overlooked');
    approvalTransitionAssert($byId[3]['approval_mode'] === 'any' && $byId[3]['approval_decisions']['pending'] === 1,'Approval rule or decision inventory is incomplete');
    approvalTransitionAssert($byId[4]['binding']['state'] === 'current' && $byId[4]['next_action'] === 'none','Current content binding was rejected');
    approvalTransitionAssert($byId[5]['binding']['state'] === 'review_required' && $byId[5]['next_action'] === 'manual_review','Stale content binding was accepted');

    foreach ([1,2,3] as $id) {
        approvalTransitionAssert($byId[$id]['binding']['current_content_verified'] === false,'Historical status or archive was treated as verified current content');
        approvalTransitionAssert($byId[$id]['next_action'] === 'prepare_compatible_transition','Historical approval was subjected to an unrequested new approval');
    }
    approvalTransitionAssert($byId[4]['binding']['current_content_verified'] === true,'Verified current binding lost its evidence');
    approvalTransitionAssert($databaseState() === $beforeDatabase && $fileState() === $beforeFiles,'Inventory changed historical state or files');
    approvalTransitionAssert(!$pdo->inTransaction(),'Inventory left a transaction open');
    try { $service->inspect(0); throw new RuntimeException('Invalid tenant accepted'); } catch (DomainException) {}
    $pdo->beginTransaction();
    try {
        $service->inspect();
        throw new LogicException('Existing transaction accepted');
    } catch (RuntimeException $error) {
        approvalTransitionAssert($pdo->inTransaction(),'Inventory rolled back the caller transaction');
    } finally { $pdo->rollBack(); }

    file_put_contents($filesRoot.'/storage/offer_pdf_archive/2026/09/1/offer-1-approved.pdf','damaged historical');
    file_put_contents($filesRoot.'/storage/offer_pdf_archive/2026/09/4/offer-4-approved.pdf','damaged binding');
    $damagedFiles = $fileState();
    $damaged = $service->inspect(1);
    $damagedById = [];
    foreach ($damaged['cases'] as $case) $damagedById[$case['offer_id']] = $case;
    approvalTransitionAssert($damagedById[1]['classification'] === 'archive_integrity_review_required' && $damagedById[1]['next_action'] === 'manual_review','Damaged historical archive was accepted');
    approvalTransitionAssert($damagedById[4]['binding']['state'] === 'review_required' && $damaged['requires_manual_review'] === 3,'Damaged bound archive was accepted');
    approvalTransitionAssert((int)$pdo->query("SELECT COUNT(*) FROM offers WHERE approval_status IN ('approved','requested')")->fetchColumn() === 6,'Read-only inventory changed offers');
    approvalTransitionAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_approval_documents')->fetchColumn() === 2,'Read-only inventory changed bindings');

    approvalTransitionAssert($databaseState() === $beforeDatabase && $fileState() === $damagedFiles,'Damaged-file diagnostic changed data');
    echo "Historical offer approval inventory: tenant filter, archive integrity, content binding and non-prescriptive transition classification passed.\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($filesRoot,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $path) $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
    rmdir($filesRoot);
}
