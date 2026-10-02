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
    copy(__DIR__.'/tenant-tender-reply-documents.sql',$directory.'/044_local_tenant_tender_reply_documents.sql');
    copy(__DIR__.'/tenant-tender-request-changes.sql',$directory.'/043_local_tenant_tender_request_changes.sql');
    copy(__DIR__.'/tenant-tender-requests.sql',$directory.'/042_local_tenant_tender_requests.sql');
    copy(__DIR__.'/tenant-tender-document-versions.sql',$directory.'/041_local_tenant_tender_document_versions.sql');
    copy(__DIR__.'/tenant-tender-document-removals.sql',$directory.'/040_local_tenant_tender_document_removals.sql');
    copy(__DIR__.'/tenant-tender-documents.sql',$directory.'/039_local_tenant_tender_documents.sql');
    copy(__DIR__.'/tenant-tender-writes.sql',$directory.'/038_local_tenant_tender_writes.sql');
    copy(__DIR__.'/tenant-offer-delivery.sql',$directory.'/036_local_tenant_offer_delivery.sql');
    copy(__DIR__.'/tenant-offer-structure.sql',$directory.'/026_local_tenant_offer_structure.sql');
    copy(__DIR__.'/tenant-offer-services.sql',$directory.'/027_local_tenant_offer_services.sql');
    copy(__DIR__.'/tenant-company-contacts.sql',$directory.'/028_local_tenant_company_contacts.sql');
    copy(__DIR__.'/tenant-shared-customer-links.sql',$directory.'/029_local_tenant_shared_customer_links.sql');
    copy(__DIR__.'/tenant-access-address-links.sql',$directory.'/030_local_tenant_access_address_links.sql');
    copy(__DIR__.'/tenant-route-address-links.sql',$directory.'/031_local_tenant_route_address_links.sql');
    copy(__DIR__.'/tenant-import-address-links.sql',$directory.'/032_local_tenant_import_address_links.sql');
    copy(__DIR__.'/tenant-mssql-address-links.sql',$directory.'/033_local_tenant_mssql_address_links.sql');
    copy(__DIR__.'/tenant-shared-entry-domains.sql',$directory.'/034_local_tenant_shared_entry_domains.sql');
    copy(__DIR__.'/tenant-sysadmin-administration.sql',$directory.'/035_local_tenant_sysadmin_administration.sql');
    // Keep the historical full filename on instances that already applied the early menu migration.
    // New installations use 037; MigrationRunner still verifies the unchanged source checksum.
    $menuMigrationName='037_local_tenant_menu_structure.sql';
    $hasMigrationTable=$pdo->query("SHOW TABLES LIKE 'schema_migrations'")->fetchColumn();
    if($hasMigrationTable){
        $menuApplied=$pdo->prepare('SELECT migration FROM schema_migrations WHERE migration=?');
        $menuApplied->execute(['036_local_tenant_menu_structure.sql']);
        if($menuApplied->fetchColumn())$menuMigrationName='036_local_tenant_menu_structure.sql';
    }
    copy(dirname(__DIR__,2).'/_database/migrations/345_tenant_menu_structure.sql',$directory.'/'.$menuMigrationName);
    copy(dirname(__DIR__,2).'/_database/migrations/346_tenant_customer_defaults.sql',$directory.'/041_local_tenant_customer_defaults.sql');
    copy(dirname(__DIR__,2).'/_database/migrations/347_tenant_setup_templates.sql',$directory.'/042_local_tenant_setup_templates.sql');
    copy(dirname(__DIR__,2).'/_database/migrations/348_customer_default_base.sql',$directory.'/043_local_customer_default_base.sql');
    copy(dirname(__DIR__,2).'/_database/migrations/349_tenant_company_contacts.sql',$directory.'/044_local_tenant_company_contacts.sql');
    copy(dirname(__DIR__,2).'/_database/migrations/350_wecombi_company_assignment.sql',$directory.'/045_local_wecombi_company_assignment.sql');
    copy(__DIR__.'/tenant-tender-approvals.sql',$directory.'/046_local_tenant_tender_approvals.sql');
    copy(__DIR__.'/tenant-tender-submissions.sql',$directory.'/047_local_tenant_tender_submissions.sql');
    copy(__DIR__.'/tenant-tender-results.sql',$directory.'/048_local_tenant_tender_results.sql');
    copy(__DIR__.'/tenant-tender-corrections.sql',$directory.'/049_local_tenant_tender_corrections.sql');
    copy(__DIR__.'/tenant-tender-archives.sql',$directory.'/050_local_tenant_tender_archives.sql');
    copy(__DIR__.'/tenant-tender-deliveries.sql',$directory.'/051_local_tenant_tender_deliveries.sql');
    copy(__DIR__.'/tenant-tender-public-links.sql',$directory.'/052_local_tenant_tender_public_links.sql');
    copy(__DIR__.'/tenant-offer-delivery-reconciliation.sql',$directory.'/053_local_tenant_offer_delivery_reconciliation.sql');
    copy(__DIR__.'/tenant-offer-customer-links.sql',$directory.'/054_local_tenant_offer_customer_links.sql');
    copy(__DIR__.'/tenant-offer-customer-link-deliveries.sql',$directory.'/055_local_tenant_offer_customer_link_deliveries.sql');
    copy(__DIR__.'/tenant-offer-internal-deliveries.sql',$directory.'/056_local_tenant_offer_internal_deliveries.sql');
    copy(__DIR__.'/tenant-offer-approval-notifications.sql',$directory.'/057_local_tenant_offer_approval_notifications.sql');
    copy(__DIR__.'/tenant-offer-sent-followups.sql',$directory.'/058_local_tenant_offer_sent_followups.sql');
    copy(dirname(__DIR__,2).'/_database/migrations/354_tenant_warehouse_catalogs.sql',$directory.'/059_local_tenant_warehouse_catalogs.sql');
    copy(__DIR__.'/tenant-mail-m365-connections.sql',$directory.'/060_local_tenant_mail_m365_connections.sql');
    copy(dirname(__DIR__,2).'/_database/staged/tenant-offer-contact-notifications/offer_contact_notifications_01.sql',$directory.'/061_local_tenant_offer_contact_notifications.sql');
    $runner=new App\Database\MigrationRunner($pdo,$directory);
    $executed=$runner->migrate();
    // Registry remains disabled until HTTP data isolation is implemented.
    // Only the synthetic admin receives a membership; no automatic user mapping.
    $pdo->exec("INSERT INTO user_tenant_memberships (user_id,tenant_id,status)
        SELECT 1,t.id,'active' FROM app_tenants t WHERE t.code='wenzel'
        AND NOT EXISTS (SELECT 1 FROM user_tenant_memberships m WHERE m.user_id=1 AND m.tenant_id=t.id)");
    echo json_encode(['status'=>'ready','migrations_executed'=>count($executed),'registry'=>$pdo->query('SELECT code,access_enabled FROM app_tenants ORDER BY code')->fetchAll(),'http_activation'=>false],JSON_PRETTY_PRINT)."\n";
} finally {
    if(is_file($directory.'/061_local_tenant_offer_contact_notifications.sql'))unlink($directory.'/061_local_tenant_offer_contact_notifications.sql');
    if(is_file($directory.'/060_local_tenant_mail_m365_connections.sql'))unlink($directory.'/060_local_tenant_mail_m365_connections.sql');
    if(is_file($directory.'/059_local_tenant_warehouse_catalogs.sql'))unlink($directory.'/059_local_tenant_warehouse_catalogs.sql');
    if(is_file($directory.'/058_local_tenant_offer_sent_followups.sql'))unlink($directory.'/058_local_tenant_offer_sent_followups.sql');
    if(is_file($directory.'/057_local_tenant_offer_approval_notifications.sql'))unlink($directory.'/057_local_tenant_offer_approval_notifications.sql');
    if(is_file($directory.'/056_local_tenant_offer_internal_deliveries.sql'))unlink($directory.'/056_local_tenant_offer_internal_deliveries.sql');
    if(is_file($directory.'/055_local_tenant_offer_customer_link_deliveries.sql'))unlink($directory.'/055_local_tenant_offer_customer_link_deliveries.sql');
    if(is_file($directory.'/054_local_tenant_offer_customer_links.sql'))unlink($directory.'/054_local_tenant_offer_customer_links.sql');
    if(is_file($directory.'/053_local_tenant_offer_delivery_reconciliation.sql'))unlink($directory.'/053_local_tenant_offer_delivery_reconciliation.sql');
    if(is_file($directory.'/052_local_tenant_tender_public_links.sql'))unlink($directory.'/052_local_tenant_tender_public_links.sql');
    if(is_file($directory.'/051_local_tenant_tender_deliveries.sql'))unlink($directory.'/051_local_tenant_tender_deliveries.sql');
    if(is_file($directory.'/050_local_tenant_tender_archives.sql'))unlink($directory.'/050_local_tenant_tender_archives.sql');
    if(is_file($directory.'/049_local_tenant_tender_corrections.sql'))unlink($directory.'/049_local_tenant_tender_corrections.sql');
    if(is_file($directory.'/048_local_tenant_tender_results.sql'))unlink($directory.'/048_local_tenant_tender_results.sql');
    if(is_file($directory.'/047_local_tenant_tender_submissions.sql'))unlink($directory.'/047_local_tenant_tender_submissions.sql');
    if(is_file($directory.'/046_local_tenant_tender_approvals.sql'))unlink($directory.'/046_local_tenant_tender_approvals.sql');
    if(is_file($directory.'/045_local_wecombi_company_assignment.sql'))unlink($directory.'/045_local_wecombi_company_assignment.sql');
    if(is_file($directory.'/044_local_tenant_company_contacts.sql'))unlink($directory.'/044_local_tenant_company_contacts.sql');
    if(is_file($directory.'/043_local_customer_default_base.sql'))unlink($directory.'/043_local_customer_default_base.sql');
    if(is_file($directory.'/042_local_tenant_setup_templates.sql'))unlink($directory.'/042_local_tenant_setup_templates.sql');
    if(is_file($directory.'/041_local_tenant_customer_defaults.sql'))unlink($directory.'/041_local_tenant_customer_defaults.sql');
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
    if(is_file($directory.'/028_local_tenant_company_contacts.sql'))unlink($directory.'/028_local_tenant_company_contacts.sql');
    if(is_file($directory.'/029_local_tenant_shared_customer_links.sql'))unlink($directory.'/029_local_tenant_shared_customer_links.sql');
    if(is_file($directory.'/030_local_tenant_access_address_links.sql'))unlink($directory.'/030_local_tenant_access_address_links.sql');
    if(is_file($directory.'/031_local_tenant_route_address_links.sql'))unlink($directory.'/031_local_tenant_route_address_links.sql');
    if(is_file($directory.'/032_local_tenant_import_address_links.sql'))unlink($directory.'/032_local_tenant_import_address_links.sql');
    if(is_file($directory.'/036_local_tenant_menu_structure.sql'))unlink($directory.'/036_local_tenant_menu_structure.sql');
    if(is_file($directory.'/037_local_tenant_menu_structure.sql'))unlink($directory.'/037_local_tenant_menu_structure.sql');
    if(is_file($directory.'/035_local_tenant_sysadmin_administration.sql'))unlink($directory.'/035_local_tenant_sysadmin_administration.sql');
    if(is_file($directory.'/034_local_tenant_shared_entry_domains.sql'))unlink($directory.'/034_local_tenant_shared_entry_domains.sql');
    if(is_file($directory.'/033_local_tenant_mssql_address_links.sql'))unlink($directory.'/033_local_tenant_mssql_address_links.sql');
    if(is_file($directory.'/026_local_tenant_offer_structure.sql'))unlink($directory.'/026_local_tenant_offer_structure.sql');
    if(is_file($directory.'/044_local_tenant_tender_reply_documents.sql'))unlink($directory.'/044_local_tenant_tender_reply_documents.sql');
    if(is_file($directory.'/043_local_tenant_tender_request_changes.sql'))unlink($directory.'/043_local_tenant_tender_request_changes.sql');
    if(is_file($directory.'/042_local_tenant_tender_requests.sql'))unlink($directory.'/042_local_tenant_tender_requests.sql');
    if(is_file($directory.'/041_local_tenant_tender_document_versions.sql'))unlink($directory.'/041_local_tenant_tender_document_versions.sql');
    if(is_file($directory.'/040_local_tenant_tender_document_removals.sql'))unlink($directory.'/040_local_tenant_tender_document_removals.sql');
    if(is_file($directory.'/039_local_tenant_tender_documents.sql'))unlink($directory.'/039_local_tenant_tender_documents.sql');
    if(is_file($directory.'/038_local_tenant_tender_writes.sql'))unlink($directory.'/038_local_tenant_tender_writes.sql');
    if(is_file($directory.'/036_local_tenant_offer_delivery.sql'))unlink($directory.'/036_local_tenant_offer_delivery.sql');
    rmdir($directory);
}
