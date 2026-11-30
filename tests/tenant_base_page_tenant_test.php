<?php
declare(strict_types=1);
// ZM-2b (Nutzerentscheidung 30.11.2026): superadmin pages limited to the working tenant get a tenant tab in the
// Grundmandant-Kontext „Verwaltung“ (own active memberships of enabled tenants). Foreign or invalid requests yield 0.
// Outside Verwaltung unchanged (working tenant, no tabs). Impersonation follows the page tab. Synthetic SQLite data.
require dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/Helpers/admin.php';
use App\Tenancy\{TenantBaseContext,TenantRequestContext};
use App\Services\UserImpersonationService as Impersonation;

$assert = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,name TEXT,access_enabled INTEGER)');
$pdo->exec('CREATE TABLE user_tenant_memberships(user_id INTEGER,tenant_id INTEGER,status TEXT)');
$pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT,username TEXT,email TEXT,status TEXT)");
$pdo->exec("CREATE TABLE roles(id INTEGER PRIMARY KEY,code TEXT,name TEXT)");
$pdo->exec("CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER)");
$pdo->exec("INSERT INTO app_tenants VALUES(1,'Wenzel',1),(2,'Global Mind',1),(3,'WeCombi',0)");
// 8 = superadmin: member of 2 and 3 (3 disabled tenant), inactive in 1. 30 = member of 1, 31 = member of 2.
$pdo->exec("INSERT INTO user_tenant_memberships VALUES(8,2,'active'),(8,3,'active'),(8,1,'inactive'),(30,1,'active'),(31,2,'active')");
$pdo->exec("INSERT INTO users VALUES(8,'Super','super','u@x.test','active'),(30,'Anna','anna','a@x.test','active'),(31,'Ben','ben','b@x.test','active')");
$pdo->exec("INSERT INTO roles VALUES(2,'superadmin','Superadmin')");
$pdo->exec('INSERT INTO user_roles VALUES(8,2)');
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);

// Outside Verwaltung: unchanged.
TenantRequestContext::reset(['tenant'=>1,'name'=>'Wenzel','legacy_owner'=>true,'areas'=>[]], true);
$assert(TenantBaseContext::pageTenant($pdo, 8, '2') === ['tenant'=>1, 'tabs'=>[]], 'Working tenant outside Verwaltung, request ignored');
TenantRequestContext::reset(null, true);
$assert(TenantBaseContext::pageTenant($pdo, 8) === ['tenant'=>0, 'tabs'=>[]], 'No context: nothing');

// Verwaltung: own active memberships of enabled tenants.
TenantRequestContext::reset(TenantBaseContext::requestContext(), true);
$assert(TenantBaseContext::pageTenant($pdo, 8) === ['tenant'=>2, 'tabs'=>[2=>'Global Mind']], 'First own tab by default');
$assert(TenantBaseContext::pageTenant($pdo, 8, '2')['tenant'] === 2, 'Valid tab');
foreach (['1', '3', '9', 'x', '2 ', ['2']] as $foreign) $assert(TenantBaseContext::pageTenant($pdo, 8, $foreign)['tenant'] === 0, 'Foreign/invalid request yields 0: '.json_encode($foreign));
$assert(TenantBaseContext::pageTenant($pdo, 77) === ['tenant'=>0, 'tabs'=>[]], 'No membership: nothing');

// Tab partial: only in Verwaltung.
$render = static function (array $vars): string { extract($vars); ob_start(); include dirname(__DIR__).'/app/Views/tenancy/page-tenant-tabs.php'; return (string)ob_get_clean(); };
$html = $render(['pageTenantTabs'=>[2=>'Global Mind'], 'pageTenant'=>2, 'pageTenantPath'=>'/system/settings/mail-log']);
$assert(str_contains($html, 'wc-tenant-switcher') && str_contains($html, 'href="/system/settings/mail-log?tenant=2"') && str_contains($html, 'aria-current="page"'), 'Tabs rendered in Verwaltung');
$assert(str_contains($render(['pageTenantTabs'=>[], 'pageTenant'=>0, 'pageTenantPath'=>'/x']), 'Kein Mandant'), 'Notice without membership');
TenantRequestContext::reset(['tenant'=>2,'name'=>'GM','legacy_owner'=>false,'areas'=>[]], true);
$assert($render(['pageTenantTabs'=>[], 'pageTenant'=>2, 'pageTenantPath'=>'/x']) === '', 'Nothing outside Verwaltung');

// Impersonation follows the page tab in Verwaltung.
TenantRequestContext::reset(TenantBaseContext::requestContext(), true);
$state = [];
$list = Impersonation::start($pdo, 8, true, false, ['REQUEST_METHOD'=>'GET'], [], $state, []);
$assert(array_map('intval', array_column($list['data']['users'], 'id')) === [31] && $list['data']['pageTenantTabs'] === [2=>'Global Mind'], 'List: members of the first own tab');
$list = Impersonation::start($pdo, 8, true, false, ['REQUEST_METHOD'=>'GET'], [], $state, ['tenant'=>'1']);
$assert($list['data']['users'] === [], 'Foreign tab lists nobody');
$denied = Impersonation::start($pdo, 8, true, false, ['REQUEST_METHOD'=>'POST'], ['user_id'=>30, 'tenant'=>'2'], $state);
$assert(str_contains((string)($denied['redirect'] ?? ''), 'impersonate_failed') && !isset($state['user_id']), 'No impersonation outside the tab tenant');
$state = [];
$ok = Impersonation::start($pdo, 8, true, false, ['REQUEST_METHOD'=>'POST'], ['user_id'=>31, 'tenant'=>'2'], $state);
$assert(($state['user_id'] ?? 0) === 31, 'Impersonation of a member of the tab tenant');
TenantRequestContext::reset(null, false);
echo "tenant_base_page_tenant_test: OK\n";
