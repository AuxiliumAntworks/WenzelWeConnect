<?php
declare(strict_types=1);
// Data-driven tenant domains (migration 478) and the generic workspace lock; SQLite only, no project .env.
require dirname(__DIR__).'/app/Core/DatabaseSchema.php';
require dirname(__DIR__).'/app/Tenancy/TenantDomain.php';
use App\Tenancy\TenantDomain;

function domainCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$file = tempnam(sys_get_temp_dir(), 'wc-domain-');
$schema = static function(PDO $pdo, bool $domains): void {
    $pdo->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT,name TEXT,entry_domain TEXT,access_enabled INTEGER NOT NULL DEFAULT 0)');
    $pdo->exec('CREATE TABLE tenant_workspace_releases(tenant_id INTEGER PRIMARY KEY,is_ready INTEGER NOT NULL DEFAULT 0)');
    $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel Logistics GmbH','weconnect.wenzel-logistics.com',1),(2,'globalmind','GlobalMind','weconnect.global-mind.at',0),(3,'wecombi','WeCombi','weconnect.wenzel-logistics.com',0),(4,'nordwind','Nordwind','app.nordwind.test',0)");
    $pdo->exec('INSERT INTO tenant_workspace_releases VALUES(1,1)');
    if (!$domains) return;
    $pdo->exec('CREATE TABLE tenant_domains(domain TEXT,tenant_id INTEGER,is_exclusive INTEGER,requires_workspace INTEGER,login_branding INTEGER,PRIMARY KEY(domain,tenant_id))');
    $pdo->exec("INSERT INTO tenant_domains VALUES('wemail.wenzel-logistics.com',1,1,0,0),('wemail.global-mind.at',2,1,0,1),('weconnect.global-mind.at',2,1,1,0),('app.nordwind.test',4,1,1,0),('shared.example.test',3,0,0,0)");
    $pdo->exec("UPDATE app_tenants SET entry_domain='shared.example.test' WHERE id=1");
};
// Runs the lock in a separate process because it terminates the request.
$lock = static function(string $host, bool $withPdo = true) use ($file): string {
    $code = 'require '.var_export(dirname(__DIR__).'/app/Core/DatabaseSchema.php', true).';require '.var_export(dirname(__DIR__).'/app/Tenancy/TenantDomain.php', true).';'
        .'register_shutdown_function(function(){echo " STATUS=".(http_response_code()?:200);});'
        .'\App\Tenancy\TenantDomain::enforceWorkspaceLock(["HTTP_HOST"=>'.var_export($host, true).'],'.($withPdo ? 'new PDO("sqlite:'.$file.'")' : 'null').');echo "PASSED";';
    return (string)shell_exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg($code).' 2>&1');
};
try {
    // 1. Deployment bridge: code uploaded, migration 478 not yet run -> previous assignments and lock.
    $pdo = new PDO('sqlite:'.$file); $schema($pdo, false);
    domainCheck(TenantDomain::dedicatedTenant('wemail.global-mind.at', $pdo) === 'globalmind', 'Bridge must keep WeMail assignment');
    domainCheck(TenantDomain::tenants('weconnect.global-mind.at', false, $pdo) === ['globalmind'], 'Bridge must keep dedicated host');
    domainCheck(str_contains($lock('weconnect.global-mind.at:8088'), 'STATUS=503'), 'Bridge must lock unreleased Global Mind on any port');
    domainCheck(str_contains($lock('wemail.global-mind.at'), 'PASSED'), 'Bridge must not lock WeMail');
    domainCheck(str_contains($lock('app.nordwind.test'), 'PASSED'), 'Without data an unknown tenant domain is not exclusive');

    // 2. Migrated data: same behaviour for the existing domains, generic for a new tenant.
    unset($pdo); unlink($file); TenantDomain::forget();
    $pdo = new PDO('sqlite:'.$file); $schema($pdo, true);
    domainCheck(TenantDomain::dedicatedTenant('WEMAIL.GLOBAL-MIND.AT:443', $pdo) === 'globalmind', 'Exclusive data assignment must resolve');
    domainCheck(TenantDomain::exclusive('wemail.global-mind.at', $pdo)['login_branding'] === 1, 'Login branding flag must be data');
    domainCheck(TenantDomain::tenants('app.nordwind.test', false, $pdo) === ['nordwind'], 'New tenant exclusive domain must resolve');
    domainCheck(TenantDomain::tenants('shared.example.test', false, $pdo) === ['wecombi','wenzel'], 'Shared domain must list entry_domain and shared rows');
    domainCheck(TenantDomain::tenants('app.nordwind.test:8443', false, $pdo) === [], 'Non-standard port must not resolve for links');
    domainCheck(str_contains($out = $lock('app.nordwind.test'), 'STATUS=503') && str_contains($out, 'Nordwind WeConnect wird eingerichtet'), 'New tenant domain must be locked until workspace release: '.$out);
    domainCheck(str_contains($lock('APP.NORDWIND.TEST.:8443'), 'STATUS=503'), 'Lock must cover any port and trailing dot');
    domainCheck(str_contains($lock('weconnect.global-mind.at'), 'STATUS=503'), 'Global Mind stays locked');
    domainCheck(str_contains($lock('wemail.global-mind.at'), 'PASSED') && str_contains($lock('shared.example.test'), 'PASSED'), 'Unflagged domains must pass');
    domainCheck(str_contains($lock('app.nordwind.test', false), 'PASSED'), 'Without database the early static lock and .htaccess remain responsible');
    $pdo->exec('UPDATE app_tenants SET access_enabled=1 WHERE id=4');
    domainCheck(str_contains($lock('app.nordwind.test'), 'STATUS=503'), 'Access flag alone must not release the domain');
    $pdo->exec('INSERT INTO tenant_workspace_releases VALUES(4,1)');
    domainCheck(str_contains($lock('app.nordwind.test'), 'PASSED'), 'Released workspace must open the domain');
    echo "PASS: deployment bridge without migration 478, data-driven exclusive/shared domains, generic workspace lock (any port, released/unreleased, access flag alone), unflagged domains unchanged.\n";
} finally {
    @unlink($file);
}
