<?php
declare(strict_types=1);
// Decision S1 (2026-11-04): a new tenant created through TenantRegistry receives the start values in the same
// transaction. Runs ONLY against the local synthetic web instance (marker check) with the production PDO wrapper.
$runtime = '/private/tmp/weconnect-web-'.posix_geteuid();
if (trim((string)@file_get_contents($runtime.'/instance-marker')) !== 'weconnect-local-web-synthetic-only-v1') { fwrite(STDERR, "Synthetic web instance required\n"); exit(2); }
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) { $file = $root.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; if (is_file($file)) require $file; }
});
require $root.'/app/Helpers/helpers.php';
// Run: php -d pdo_mysql.default_socket=/private/tmp/weconnect-mariadb-$UID/mysql.sock tests/tenant_start_values_registry_web_test.php
App\Core\Env::load($runtime.'/site/.env');
$_SESSION = [];
function registryAssert(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }

$pdo = App\Core\Database::pdo();
registryAssert(App\Tenancy\TenantStartValues::ready($pdo), 'Migration 482 missing in the synthetic instance');
$actor = (int)$pdo->query("SELECT u.id FROM users u WHERE u.username='local-admin' OR u.email LIKE 'local-admin%' LIMIT 1")->fetchColumn();
registryAssert($actor > 0, 'Local admin missing');
$code = 'st'.bin2hex(random_bytes(4));
$id = (new App\Tenancy\TenantRegistry($pdo))->save($actor, 0, 0, $code, 'Startwerte-Test '.$code);
$source = App\Tenancy\TenantLegacyOwner::id($pdo);
$state = (new App\Tenancy\TenantStartValues($pdo))->state($id);
registryAssert($state['available'] && $state['complete'], 'New tenant must start with complete start values: '.json_encode($state['items']));
// Decision T3 (06.11.2026): own copies of all legacy-owner templates (incl. annual/daily, T2) and text templates;
// annual/daily stay granted as well (S9).
foreach (['template','text_template'] as $kind) {
    $s = $pdo->prepare('SELECT COUNT(*) FROM tenant_offer_resources WHERE owner_tenant_id=? AND resource_kind=?');
    $s->execute([$source,$kind]);$sources = (int)$s->fetchColumn();
    $s->execute([$id,$kind]);
    registryAssert((int)$s->fetchColumn() === $sources, 'Own copies of '.$kind);
}
$s = $pdo->prepare("SELECT COUNT(*) FROM tenant_offer_resource_grants g JOIN offer_templates t ON t.id=g.resource_id WHERE g.resource_kind='template' AND g.tenant_id=? AND t.pdf_layout_key IN ('annual','daily')"); $s->execute([$id]);
registryAssert((int)$s->fetchColumn() === 2, 'Annual and daily templates must be granted');
$s = $pdo->prepare("SELECT after_values FROM tenant_registry_audit WHERE tenant_id=? ORDER BY id DESC LIMIT 1"); $s->execute([$id]);
$after = json_decode((string)$s->fetchColumn(), true);
registryAssert(is_array($after['start_values'] ?? null) && !isset($after['start_values']['skipped']), 'Registry audit must record the copy');
$s = $pdo->prepare("SELECT COUNT(*) FROM tenant_area_release_audit WHERE tenant_id=? AND area='startvalues' AND action='start'"); $s->execute([$id]);
registryAssert((int)$s->fetchColumn() === 1, 'Start value audit missing');
$s = $pdo->prepare('SELECT values_json FROM tenant_warehouse_catalogs WHERE tenant_id=?'); $s->execute([$id]);
$warehouse = json_decode((string)$s->fetchColumn(), true);
registryAssert(trim((string)($warehouse['locations_json'] ?? '')) === '[]', 'Warehouse locations must not be copied');
registryAssert($id !== $source, 'Source must stay the legacy owner');
echo "tenant_start_values_registry_web_test OK (Mandant $id)\n";
