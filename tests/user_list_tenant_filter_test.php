<?php
declare(strict_types=1);

// Filter "Mandant" der Benutzerliste /system/users (Nutzerauftrag 09.11.2026).
require __DIR__.'/../app/bootstrap.php';

use App\Services\UserTenantFilter;

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
    if (!$ok) { $failures++; fwrite(STDERR, "FAIL: $label\n"); }
};

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

// Ohne Mandantentabellen: kein Filter, keine Abfrage auf fehlende Tabellen.
$missing = new UserTenantFilter($pdo);
$check($missing->available() === false, 'not available without tenant tables');
$check($missing->options() === [], 'no options without tenant tables');
$check($missing->userIds(1) === [], 'no ids without tenant tables');

$pdo->exec('CREATE TABLE app_tenants (id INTEGER PRIMARY KEY, code TEXT, name TEXT)');
$pdo->exec('CREATE TABLE user_tenant_memberships (user_id INTEGER, tenant_id INTEGER, status TEXT, PRIMARY KEY(user_id, tenant_id))');
$pdo->exec("INSERT INTO app_tenants VALUES (1,'wenzel','Wenzel Logistics GmbH'),(2,'globalmind','GlobalMind'),(3,'wecombi','WeCombi')");
$pdo->exec("INSERT INTO user_tenant_memberships VALUES (10,1,'active'),(11,2,'active'),(12,1,'disabled'),(12,3,'active'),(13,1,'active')");
\App\Core\DatabaseSchema::forget($pdo);

$filter = new UserTenantFilter($pdo);
$options = $filter->options();
$check(array_column($options, 'name') === ['GlobalMind', 'WeCombi', 'Wenzel Logistics GmbH'], 'options sorted by name');
$check(array_column($options, 'id') === [2, 3, 1], 'option ids are integers');

$check(UserTenantFilter::selected('3', $options) === 3, 'valid tenant selected');
$check(UserTenantFilter::selected('0', $options) === 0, 'all tenants');
$check(UserTenantFilter::selected('99', $options) === 0, 'unknown tenant ignored');
$check(UserTenantFilter::selected(['1'], $options) === 0, 'array input ignored');
$check(UserTenantFilter::selected('abc', $options) === 0, 'text input ignored');
$check(UserTenantFilter::selected(null, []) === 0, 'no options');

$wenzel = $filter->userIds(1);
ksort($wenzel);
$check(array_keys($wenzel) === [10, 13], 'only active memberships of tenant 1 (disabled membership excluded)');
$check(array_keys($filter->userIds(3)) === [12], 'user 12 belongs to WeCombi');
$check($filter->userIds(0) === [], 'tenant 0 yields no ids');

// Spalte "Mandant" (Nutzerauftrag 10.11.2026): aktive Mitgliedschaften mit Mandantenrolle, ohne Rollentabellen nur Name.
$plain = $filter->assignments();
$check(array_column($plain['memberships'][12] ?? [], 'tenant') === ['WeCombi'], 'disabled membership not shown');
$check(($plain['memberships'][10][0]['roles'] ?? null) === [], 'no roles without role tables');
$check($plain['primary'] === [], 'no primary without preference table');
$pdo->exec('CREATE TABLE tenant_roles (id INTEGER PRIMARY KEY, tenant_id INTEGER, name TEXT)');
$pdo->exec('CREATE TABLE tenant_user_roles (user_id INTEGER, tenant_id INTEGER, role_id INTEGER)');
$pdo->exec('CREATE TABLE user_tenant_preferences (user_id INTEGER PRIMARY KEY, primary_tenant_id INTEGER)');
$pdo->exec("INSERT INTO tenant_roles VALUES (1,1,'Kundenbetreuer'),(2,1,'Disponent'),(3,3,'Innendienst'),(4,2,'Administrator')");
// Rolle 4 gehört zu Mandant 2 und darf bei Mandant 1 nicht erscheinen; Rolle 3 im gesperrten Mandanten 1 von Benutzer 12 ebenso nicht.
$pdo->exec("INSERT INTO tenant_user_roles VALUES (10,1,2),(10,1,1),(10,1,4),(12,3,3),(12,1,1)");
$pdo->exec("INSERT INTO user_tenant_preferences VALUES (10,1),(14,3)");
\App\Core\DatabaseSchema::forget($pdo);
$full = (new UserTenantFilter($pdo))->assignments();
$check(($full['memberships'][10] ?? null) === [['tenant' => 'Wenzel Logistics GmbH', 'roles' => ['Disponent', 'Kundenbetreuer']]], 'roles of active tenant sorted, foreign tenant role ignored');
$check(($full['memberships'][12] ?? null) === [['tenant' => 'WeCombi', 'roles' => ['Innendienst']]], 'only active tenant with its role');
$check(!isset($full['memberships'][14]), 'user without membership has no entry');
$check($full['primary'] === [10 => 'Wenzel Logistics GmbH', 14 => 'WeCombi'], 'login default names');

// Controller und View verwenden den Filter.
$controller = (string)file_get_contents(__DIR__.'/../app/Http/Controller/SystemAdministrationController.php');
$check(str_contains($controller, 'UserTenantFilter::selected($_GET[\'tenant\'] ?? 0, $tenantOptions)'), 'controller reads tenant parameter');
$check(str_contains($controller, "if (\$tenantFilter > 0 && !isset(\$tenantUserIds[(int)(\$row['id'] ?? 0)])) { return false; }"), 'controller filters rows');
$view = (string)file_get_contents(__DIR__.'/../app/Views/system/users.php');
$check(str_contains($view, 'data-sort-key="tenant">Mandant') && str_contains($view, "Ui::badge('Kein Mandant', 'warning', 'warning')") && str_contains($view, "Ui::badge('Alle Mandanten (Sysadmin)'"), 'view renders Mandant column');
$check(str_contains($controller, '$userTenantFilter->assignments()'), 'controller loads assignments once');
$check(str_contains($view, 'for="users-tenant">Mandant</label>') && str_contains($view, 'name="tenant"><option value="0">Alle Mandanten</option>'), 'view renders Mandant filter');

if ($failures > 0) { fwrite(STDERR, "$failures failure(s)\n"); exit(1); }
echo "user list tenant filter tests passed\n";
