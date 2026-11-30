<?php
declare(strict_types=1);
// GM-5 (28.11.2026, Nutzerentscheidung): a superadmin without sysadmin role may only impersonate active members of the
// working tenant (list and start); the sysadmin keeps the previous behaviour. Synthetic SQLite data.
require dirname(__DIR__).'/app/bootstrap.php';
use App\Services\UserImpersonationService as Impersonation;

$assert = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT,username TEXT,email TEXT,status TEXT)");
$pdo->exec("CREATE TABLE roles(id INTEGER PRIMARY KEY,code TEXT,name TEXT)");
$pdo->exec("CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER)");
$pdo->exec("CREATE TABLE user_tenant_memberships(user_id INTEGER,tenant_id INTEGER,status TEXT)");
// 8 = superadmin (actor), 7 = sysadmin, 30 = Wenzel member, 31 = Global Mind member, 32 = inactive Wenzel membership.
$pdo->exec("INSERT INTO users VALUES(7,'Sys','sys','s@x.test','active'),(8,'Super','super','u@x.test','active'),(30,'Anna','anna','a@x.test','active'),(31,'Ben','ben','b@x.test','active'),(32,'Carl','carl','c@x.test','active')");
$pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin')");
$pdo->exec("INSERT INTO user_roles VALUES(7,1),(8,2)");
$pdo->exec("INSERT INTO user_tenant_memberships VALUES(30,1,'active'),(31,2,'active'),(32,1,'inactive')");
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$context = static function (?int $tenant): void {
    $class = new ReflectionClass(App\Tenancy\TenantRequestContext::class);
    $class->setStaticPropertyValue('memo', $tenant === null ? null : ['tenant'=>$tenant,'name'=>'T','legacy_owner'=>$tenant===1,'areas'=>[]]);
    $class->setStaticPropertyValue('resolved', true);
};
$list = static function (bool $sysadmin, int $actor) use ($pdo): array {
    $state = [];
    $result = Impersonation::start($pdo, $actor, true, $sysadmin, ['REQUEST_METHOD'=>'GET'], [], $state);
    return array_map('intval', array_column($result['data']['users'], 'id'));
};
$start = static function (bool $sysadmin, int $actor, int $target) use ($pdo): array {
    $state = [];
    $result = Impersonation::start($pdo, $actor, true, $sysadmin, ['REQUEST_METHOD'=>'POST'], ['user_id'=>$target], $state);
    return [$result, $state];
};

$context(1);
$assert($list(false, 8) === [30], 'Superadmin lists only active members of the working tenant: '.json_encode($list(false, 8)));
[$denied, $state] = $start(false, 8, 31);
$assert(str_contains((string)($denied['redirect'] ?? ''), 'impersonate_failed') && !isset($state['user_id']), 'Superadmin must not impersonate a member of another tenant');
[$ok, $state] = $start(false, 8, 30);
$assert(($ok['redirect'] ?? '') === '/system?impersonated=1' && ($state['user_id'] ?? 0) === 30, 'Superadmin impersonates a member of the working tenant');
$context(2);
$assert($list(false, 8) === [31], 'Other working tenant, other members');
$context(null);
$assert($list(false, 8) === [], 'Without working tenant nobody');
$assert($list(true, 7) === [30, 31, 32, 8], 'Sysadmin lists every other active user: '.json_encode($list(true, 7)));
[$sys, $state] = $start(true, 7, 31);
$assert(($state['user_id'] ?? 0) === 31, 'Sysadmin unchanged');
echo "user_impersonation_tenant_scope_test: OK\n";
