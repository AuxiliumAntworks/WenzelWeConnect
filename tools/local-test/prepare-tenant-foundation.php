<?php
declare(strict_types=1);

// Local-only installer. Never loads application/bootstrap or a production .env.
require dirname(__DIR__,2).'/app/Database/MigrationRunner.php';
$uid=posix_geteuid();
$runtime='/private/tmp/weconnect-web-'.$uid;
$dbRuntime='/private/tmp/weconnect-mariadb-'.$uid;
foreach ([$runtime=>'weconnect-local-web-synthetic-only-v1',$dbRuntime=>'weconnect-local-synthetic-only-v1'] as $path=>$marker) {
    if (is_link($path) || !is_dir($path) || fileowner($path)!==$uid || trim((string)file_get_contents($path.'/instance-marker'))!==$marker) {
        throw new RuntimeException('Isolated local runtime required');
    }
}
$ready=json_decode((string)file_get_contents($runtime.'/ready.json'),true,512,JSON_THROW_ON_ERROR);
$db=$ready['database'] ?? '';
if (($ready['synthetic_only'] ?? false)!==true || !preg_match('/^weconnect_web_[a-f0-9]{12}$/D',$db)) { throw new RuntimeException('Synthetic database manifest required'); }
$pdo=new PDO('mysql:unix_socket='.$dbRuntime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
if (realpath($server['datadir'])!==realpath($dbRuntime.'/data') || (int)$server['socket_only']!==1 || $server['events']!=='OFF') { throw new RuntimeException('Wrong database instance'); }
$pdo->exec('USE `'.$db.'`');
if ($pdo->query('SELECT username FROM users WHERE id=1')->fetchColumn()!=='local-admin') { throw new RuntimeException('Synthetic admin fixture missing'); }
$directory=$dbRuntime.'/tenant-migrations-'.bin2hex(random_bytes(6));
mkdir($directory,0700);
try {
    copy(__DIR__.'/tenant-foundation.sql',$directory.'/001_local_tenant_foundation.sql');
    copy(__DIR__.'/tenant-permissions.sql',$directory.'/002_local_tenant_permissions.sql');
    copy(__DIR__.'/tenant-permission-administration.sql',$directory.'/003_local_tenant_permission_administration.sql');
    copy(__DIR__.'/tenant-role-action-drafts.sql',$directory.'/004_local_tenant_role_action_drafts.sql');
    copy(__DIR__.'/tenant-action-permissions.sql',$directory.'/005_local_tenant_action_permissions.sql');
    copy(__DIR__.'/tenant-offer-ownership.sql',$directory.'/006_local_tenant_offer_ownership.sql');
    copy(__DIR__.'/tenant-offer-scopes.sql',$directory.'/007_local_tenant_offer_scopes.sql');
    copy(__DIR__.'/tenant-action-administration.sql',$directory.'/008_local_tenant_action_administration.sql');
    copy(__DIR__.'/tenant-registry-administration.sql',$directory.'/009_local_tenant_registry_administration.sql');
    copy(__DIR__.'/tenant-design.sql',$directory.'/010_local_tenant_design.sql');
    copy(__DIR__.'/tenant-operation-settings.sql',$directory.'/011_local_tenant_operation_settings.sql');
    copy(__DIR__.'/tenant-workspace.sql',$directory.'/012_local_tenant_workspace.sql');
    copy(__DIR__.'/tenant-membership-administration.sql',$directory.'/013_local_tenant_membership_administration.sql');
    copy(__DIR__.'/tenant-offer-status.sql',$directory.'/014_local_tenant_offer_status.sql');
    copy(__DIR__.'/tenant-offer-comments.sql',$directory.'/015_local_tenant_offer_comments.sql');
    copy(__DIR__.'/tenant-offer-trash.sql',$directory.'/016_local_tenant_offer_trash.sql');
    copy(__DIR__.'/tenant-offer-public-links.sql',$directory.'/017_local_tenant_offer_public_links.sql');
    copy(__DIR__.'/tenant-domains.sql',$directory.'/018_local_tenant_domains.sql');
    copy(__DIR__.'/tenant-tender-ownership.sql',$directory.'/019_local_tenant_tender_ownership.sql');
    copy(__DIR__.'/tenant-lead-ownership.sql',$directory.'/020_local_tenant_lead_ownership.sql');
    copy(__DIR__.'/tenant-document-ownership.sql',$directory.'/021_local_tenant_document_ownership.sql');
    copy(__DIR__.'/tenant-revenue-ownership.sql',$directory.'/022_local_tenant_revenue_ownership.sql');
    copy(__DIR__.'/tenant-lead-writes.sql',$directory.'/023_local_tenant_lead_writes.sql');
    copy(__DIR__.'/tenant-customer-relations.sql',$directory.'/024_local_tenant_customer_relations.sql');
    copy(__DIR__.'/tenant-offer-resources.sql',$directory.'/025_local_tenant_offer_resources.sql');
    copy(__DIR__.'/tenant-offer-structure.sql',$directory.'/026_local_tenant_offer_structure.sql');
    copy(__DIR__.'/tenant-offer-services.sql',$directory.'/027_local_tenant_offer_services.sql');
    $runner=new App\Database\MigrationRunner($pdo,$directory);
    $executed=$runner->migrate();
    // Registry remains disabled until HTTP data isolation is implemented.
    // Only the synthetic admin receives a membership; no automatic user mapping.
    $pdo->exec("INSERT INTO user_tenant_memberships (user_id,tenant_id,status)
        SELECT 1,t.id,'active' FROM app_tenants t WHERE t.code='wenzel'
        AND NOT EXISTS (SELECT 1 FROM user_tenant_memberships m WHERE m.user_id=1 AND m.tenant_id=t.id)");
    echo json_encode(['status'=>'ready','migrations_executed'=>count($executed),'registry'=>$pdo->query('SELECT code,access_enabled FROM app_tenants ORDER BY code')->fetchAll(),'http_activation'=>false],JSON_PRETTY_PRINT)."\n";
} finally {
    unlink($directory.'/001_local_tenant_foundation.sql');
    unlink($directory.'/002_local_tenant_permissions.sql');
    unlink($directory.'/003_local_tenant_permission_administration.sql');
    unlink($directory.'/004_local_tenant_role_action_drafts.sql');
    unlink($directory.'/005_local_tenant_action_permissions.sql');
    unlink($directory.'/006_local_tenant_offer_ownership.sql');
    unlink($directory.'/007_local_tenant_offer_scopes.sql');
    unlink($directory.'/008_local_tenant_action_administration.sql');
    unlink($directory.'/009_local_tenant_registry_administration.sql');
    unlink($directory.'/010_local_tenant_design.sql');
    unlink($directory.'/011_local_tenant_operation_settings.sql');
    unlink($directory.'/012_local_tenant_workspace.sql');
    unlink($directory.'/013_local_tenant_membership_administration.sql');
    unlink($directory.'/014_local_tenant_offer_status.sql');
    unlink($directory.'/015_local_tenant_offer_comments.sql');
    unlink($directory.'/016_local_tenant_offer_trash.sql');
    unlink($directory.'/017_local_tenant_offer_public_links.sql');
    unlink($directory.'/018_local_tenant_domains.sql');
    unlink($directory.'/019_local_tenant_tender_ownership.sql');
    unlink($directory.'/020_local_tenant_lead_ownership.sql');
    unlink($directory.'/021_local_tenant_document_ownership.sql');
    unlink($directory.'/022_local_tenant_revenue_ownership.sql');
    unlink($directory.'/023_local_tenant_lead_writes.sql');
    unlink($directory.'/024_local_tenant_customer_relations.sql');
    if(is_file($directory.'/025_local_tenant_offer_resources.sql'))unlink($directory.'/025_local_tenant_offer_resources.sql');
    if(is_file($directory.'/027_local_tenant_offer_services.sql'))unlink($directory.'/027_local_tenant_offer_services.sql');
    if(is_file($directory.'/026_local_tenant_offer_structure.sql'))unlink($directory.'/026_local_tenant_offer_structure.sql');
    rmdir($directory);
}
