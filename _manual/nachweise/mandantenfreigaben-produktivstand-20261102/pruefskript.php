<?php
// Read-only production probe. No writes, no secrets in output.
declare(strict_types=1);
$root = getcwd();
$env = [];
foreach (file($root.'/.env', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
    if (!preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*)$/', $line, $m)) continue;
    $env[$m[1]] = trim($m[2], " \t\"'");
}
$flagKeys = ['APP_ENV','TENANT_WORKSPACE_UI','TENANT_TENDER_WORKFLOWS','TENANT_OFFER_READS','TENANT_OFFER_STATUS_WRITES','TENANT_OFFER_TRASH','TENANT_OFFER_COMMENTS','TENANT_PUBLIC_OFFER_LINKS','TENANT_OPERATION_UI','TENANT_LEAD_WORKFLOWS','TENANT_PERMISSION_UI','TENANT_DESIGN_UI','TENANT_DESIGN_PARAMETERS','TENANT_TENDER_REMINDERS','TENANT_NEWSLETTER_POLICY_UI','OFFER_SERVICE_GROUPS','OFFER_PDF_TEMPLATES'];
$out = ['flags'=>[]];
foreach ($flagKeys as $k) $out['flags'][$k] = $env[$k] ?? null;

$pdo = new PDO('mysql:host='.($env['DB_HOST']??'localhost').';port='.($env['DB_PORT']??'3306').';dbname='.($env['DB_DATABASE']??'').';charset=utf8mb4', $env['DB_USERNAME']??'', $env['DB_PASSWORD']??'', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
unset($env);
$pdo->exec('SET SESSION TRANSACTION READ ONLY');
$pdo->beginTransaction();
$q = static fn(string $sql, array $p=[]) => (function() use($pdo,$sql,$p){$s=$pdo->prepare($sql);$s->execute($p);return $s->fetchAll();})();

$tables = array_column($q("SELECT TABLE_NAME t FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()"), 't');
$want = ['app_tenants','tenant_workspace_releases','tenant_permission_scopes','tenant_roles','tenant_role_permissions','tenant_user_roles','user_tenant_memberships','tenant_operation_primary','tenant_registry_audit','customer_tenant_relations','customer_tenant_audit','tenant_customer_payment_rollout','tenant_area_releases','tenant_internal_contacts','tenant_number_ranges','tenant_mail_releases','tenant_address_map_write_receipts','tenant_document_legacy_binding'];
foreach ($want as $t) $out['tables'][$t] = in_array($t, $tables, true);

$cols = array_column($q("SELECT COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='app_tenants'"), 'c');
$out['app_tenants_columns'] = $cols;
$sel = array_values(array_intersect(['id','code','name','access_enabled','entry_domain','revision'], $cols));
$out['tenants'] = $q('SELECT '.implode(',', $sel).' FROM app_tenants ORDER BY id');
if ($out['tables']['tenant_operation_primary']) $out['primary_tenant'] = $q('SELECT tenant_id FROM tenant_operation_primary');
if ($out['tables']['tenant_workspace_releases']) $out['workspace_releases'] = $q('SELECT * FROM tenant_workspace_releases ORDER BY tenant_id');
if ($out['tables']['tenant_permission_scopes']) $out['scopes'] = $q("SELECT tenant_id,scope_code,is_enabled FROM tenant_permission_scopes ORDER BY tenant_id,scope_code");
if ($out['tables']['tenant_roles']) $out['roles_per_tenant'] = $q('SELECT tenant_id,COUNT(*) n,GROUP_CONCAT(code ORDER BY code) codes FROM tenant_roles GROUP BY tenant_id');
if ($out['tables']['tenant_role_permissions']) $out['role_permissions_per_tenant'] = $q("SELECT tenant_id,SUBSTRING_INDEX(scope_code,'.',1) area,COUNT(*) n FROM tenant_role_permissions GROUP BY tenant_id,area ORDER BY tenant_id,area");
if ($out['tables']['user_tenant_memberships']) $out['memberships'] = $q("SELECT m.tenant_id,SUM(m.status='active' AND u.status='active') active_members,COUNT(*) total FROM user_tenant_memberships m JOIN users u ON u.id=m.user_id GROUP BY m.tenant_id");
if ($out['tables']['tenant_user_roles']) $out['user_roles_per_tenant'] = $q('SELECT tenant_id,COUNT(*) n FROM tenant_user_roles GROUP BY tenant_id');
if ($out['tables']['tenant_customer_payment_rollout']) $out['payment_rollout'] = $q('SELECT id,enabled FROM tenant_customer_payment_rollout');
if ($out['tables']['customer_tenant_relations']) $out['customer_relations_per_tenant'] = $q('SELECT tenant_id,COUNT(*) n FROM customer_tenant_relations GROUP BY tenant_id');
$out['tenders_owner'] = $q('SELECT tenant_id,COUNT(*) n FROM tenders GROUP BY tenant_id');
$offerCols = array_column($q("SELECT COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='offers' AND COLUMN_NAME='tenant_id'"), 'c');
if ($offerCols) $out['offers_owner'] = $q('SELECT tenant_id,COUNT(*) n FROM offers GROUP BY tenant_id');
$out['customers_total'] = (int)$q('SELECT COUNT(*) n FROM customers')[0]['n'];
$mig = $q("SELECT migration FROM schema_migrations WHERE migration REGEXP '^(39[0-9]|4[0-9][0-9])_' ORDER BY migration");
$out['migrations_390plus'] = array_column($mig, 'migration');
$out['migration_last'] = $q('SELECT migration,executed_at FROM schema_migrations ORDER BY executed_at DESC,migration DESC LIMIT 3');
$pdo->rollBack();

$files = ['app/Tenancy/TenantDomain.php','app/Tenancy/TenantWorkspace.php','app/Tenancy/TenantLoginAccess.php','app/Tenancy/TenantAccess.php','app/Tenancy/OfferReadMode.php','app/Tenancy/TenantTenderMode.php','app/Tenancy/TenantTenderActivation.php','app/Tenancy/TenantScopeReadFilter.php','app/Tenancy/TenantRegistry.php','app/Tenancy/TenantAdministrationAuthority.php','app/Tenancy/TenantAdministrationAvailability.php','app/Http/Controller/TenantRegistryController.php','app/Views/tenancy/registry.php','app/Admin/SettingsNavigationCatalog.php','app/Http/routes.php','app/Http/Router.php','app/Http/TenantOfferRouteBoundary.php','app/Http/TenantTenderRouteBoundary.php','public/.htaccess','.htaccess'];
foreach ($files as $f) $out['file_sha256'][$f] = is_file($root.'/'.$f) ? hash_file('sha256', $root.'/'.$f) : null;
echo json_encode($out, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE), "\n";
