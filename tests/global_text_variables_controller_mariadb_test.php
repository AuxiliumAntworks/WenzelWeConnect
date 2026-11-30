<?php
declare(strict_types=1);
// GM-5 (30.11.2026, Migration 572): maintenance page of the own text variables – save and reload per value scope, sysadmin
// may maintain base value and every tenant, others only their working tenant (foreign scope 403), no working tenant 403,
// the legacy column only follows the legacy owner's value. Each request runs in its own PHP process (redirect() exits).
// Isolated synthetic local MariaDB only.
if (($argv[1] ?? '') === 'child') {
    if (!function_exists('csrf_check')) { function csrf_check(): void {} }
    require dirname(__DIR__).'/app/bootstrap.php';
    require_once dirname(__DIR__).'/app/Helpers/admin.php';
    [, , $db, $user, $tenant, $method, $query, $post] = $argv;
    $uid = posix_geteuid();
    $pdo = new PDO('mysql:unix_socket=/private/tmp/weconnect-mariadb-'.$uid.'/mysql.sock;dbname='.$db.';charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    $context = new ReflectionClass(App\Tenancy\TenantRequestContext::class);
    $context->setStaticPropertyValue('memo', (int)$tenant > 0 ? ['tenant'=>(int)$tenant, 'name'=>'T'.$tenant, 'legacy_owner'=>(int)$tenant === 1, 'areas'=>[]] : null);
    $context->setStaticPropertyValue('resolved', true);
    $_SESSION = ['user_id'=>(int)$user];
    $_SERVER['REQUEST_METHOD'] = $method;
    parse_str($query, $_GET); parse_str($post, $_POST);
    (new App\Http\Controller\OfferSettingsController())->globalVariables();
    exit;
}
require dirname(__DIR__).'/app/bootstrap.php';
function gcAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$uid = posix_geteuid(); $runtime = '/private/tmp/weconnect-mariadb-'.$uid;
gcAssert(trim((string)@file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db = 'weconnect_text_vars_ctl_'.bin2hex(random_bytes(5)); $pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
$request = static function (int $user, int $tenant, string $method, array $get = [], array $post = []) use ($db): string {
    $cmd = array_map('escapeshellarg', [PHP_BINARY, __FILE__, 'child', $db, (string)$user, (string)$tenant, $method, http_build_query($get), http_build_query($post)]);
    exec(implode(' ', $cmd).' 2>&1', $out, $code);
    return implode("\n", $out);
};
try {
    $pdo->exec('USE `'.$db.'`'); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (App\Database\MigrationRunner::splitStatements((string)file_get_contents(__DIR__.'/support/gm5_text_variables_schema.sql')) as $sql) $pdo->exec($sql);
    foreach (['offer_settings','offer_templates','offers','offer_sections','offer_items','offer_documents'] as $table) $pdo->exec("CREATE TABLE `$table`(id INT PRIMARY KEY)");
    $pdo->exec('CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20))');
    $pdo->exec('CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(40))');
    $pdo->exec('CREATE TABLE user_roles(user_id INT,role_id INT)');
    $pdo->exec('CREATE TABLE role_permissions(role_id INT,permission_id INT)');
    $pdo->exec('CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(80))');
    $pdo->exec("SET SESSION sql_mode=''");
    $pdo->exec("INSERT INTO users VALUES(7,'active'),(8,'active')");
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin')");
    $pdo->exec('INSERT INTO user_roles VALUES(7,1)');
    $pdo->exec("INSERT INTO app_tenants(id,code,name) VALUES(1,'wenzel','Wenzel Logistics GmbH'),(2,'globalmind','Global Mind GmbH'),(3,'wecombi','WeCombi GmbH')");
    $pdo->exec('INSERT INTO tenant_operation_primary VALUES(1,1)');
    $pdo->exec("INSERT INTO tenant_company_contacts(tenant_id,central_json,branches_json) VALUES(2,'{\"company_name\":\"Global Mind GmbH\"}','[]')");
    $pdo->exec("INSERT INTO global_text_variables(id,variable_key,label,variable_value,is_active,sort_order) VALUES(1,'company.name','Unternehmen','Wenzel Logistics',1,10),(2,'system.name','Systemname','Wenzel Kalkulation',1,30)");
    foreach (App\Database\MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/_database/migrations/572_global_text_variable_tenant_values.sql')) as $sql) $pdo->exec($sql);
    $values = static fn(): array => $pdo->query('SELECT CONCAT(scope_id,":",variable_id) k, variable_value FROM global_text_variable_values ORDER BY scope_id, variable_id')->fetchAll(PDO::FETCH_KEY_PAIR);
    $legacy = static fn(): array => $pdo->query('SELECT id, variable_value FROM global_text_variables ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    $save = static fn(int $id, string $value, int $scope): array => ['action'=>'save_variable', 'id'=>$id, 'variable_key'=>$id === 1 ? 'company.name' : 'system.name', 'label'=>'L', 'variable_value'=>$value, 'description'=>'', 'sort_order'=>10, 'is_active'=>'1', 'value_scope'=>$scope];

    // Sysadmin: tabs base value + every tenant, working tenant first; saves Global Mind and base value.
    $page = $request(7, 2, 'GET', ['edit'=>1]);
    gcAssert(str_contains($page, 'wc-tenant-switcher') && substr_count($page, 'scope=') >= 4 && str_contains($page, 'Wert für Global Mind GmbH') && str_contains($page, '>Global Mind GmbH</textarea>'), 'Sysadmin page with tabs and Global Mind value');
    $request(7, 2, 'POST', [], $save(1, 'GM neu', 2));
    $request(7, 2, 'POST', [], $save(2, 'Basis-System', 0));
    gcAssert($values()['2:1'] === 'GM neu' && $values()['0:2'] === 'Basis-System', 'Sysadmin saves tenant and base value: '.json_encode($values()));
    gcAssert($legacy() === [1=>'Wenzel Logistics', 2=>'Wenzel Kalkulation'], 'Legacy column untouched by other scopes');
    $page = $request(7, 2, 'GET', ['edit'=>2, 'scope'=>3]);
    gcAssert(str_contains($page, 'Wert für WeCombi GmbH') && str_contains($page, 'Leer = Grundwert: Basis-System'), 'Reload WeCombi shows base value hint');
    // Sysadmin saving the legacy owner's scope also keeps the legacy column in step.
    $request(7, 1, 'POST', [], $save(1, 'Wenzel Logistics GmbH', 1));
    gcAssert($values()['1:1'] === 'Wenzel Logistics GmbH' && $legacy()[1] === 'Wenzel Logistics GmbH', 'Legacy owner scope mirrors the legacy column');

    // Other user: only the working tenant, no tabs; foreign scope rejected.
    $page = $request(8, 2, 'GET', ['edit'=>1, 'scope'=>0]);
    gcAssert(!str_contains($page, 'wc-tenant-switcher') && str_contains($page, 'Wert für T2') && str_contains($page, '>GM neu</textarea>'), 'Member sees only the working tenant');
    $before = $values();
    $denied = $request(8, 2, 'POST', [], $save(1, 'fremd', 1));
    gcAssert(str_contains($denied, 'Keine Berechtigung') && $values() === $before && $legacy()[1] === 'Wenzel Logistics GmbH', 'Foreign scope rejected without change');
    $request(8, 2, 'POST', [], $save(2, 'GM System', 2));
    gcAssert($values()['2:2'] === 'GM System', 'Member saves own tenant value');
    // Without working tenant after migration 572: no access.
    $none = $request(8, 0, 'POST', [], $save(1, 'ohne', 1));
    gcAssert(str_contains($none, 'Kein Arbeitsmandant') && $legacy()[1] === 'Wenzel Logistics GmbH', 'No working tenant: 403 without change');
    echo "global_text_variables_controller_mariadb_test: OK\n";
} finally { $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`'); }
