<?php
declare(strict_types=1);
// Paket C-II-b2 (decisions W1, W5–W7, 05.11.2026): price request rights of tenant roles (migration 487 standards),
// tenant dispatchers, request ownership in the tenant path and invisibility of other tenants' requests on the previous
// path. Runs ONLY against the local synthetic web instance (marker check); all fixtures in a rolled-back transaction.
// Fixtures are removed explicitly afterwards: price request schema helpers may run DDL (implicit commit).
// Run: php -d pdo_mysql.default_socket=/private/tmp/weconnect-mariadb-$UID/mysql.sock tests/tenant_price_request_access_web_test.php
$runtime = '/private/tmp/weconnect-web-'.posix_geteuid();
if (trim((string)@file_get_contents($runtime.'/instance-marker')) !== 'weconnect-local-web-synthetic-only-v1') { fwrite(STDERR, "Synthetic web instance required\n"); exit(2); }
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) { $file = $root.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; if (is_file($file)) require $file; }
});
require $root.'/app/Helpers/helpers.php';
App\Core\Env::load($runtime.'/site/.env');
function priceAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException("FAIL: $message"); }
use App\Tenancy\{LegacyOfferTenantGate, OfferActionPermissionResolver, TenantLegacyOwner, TenantPriceRequestAccess};

$pdo = App\Core\Database::pdo();
priceAssert(LegacyOfferTenantGate::active(), 'Test needs the tenant offer mode of the synthetic instance');
priceAssert(App\Core\DatabaseSchema::hasColumn($pdo, 'spot_price_requests', 'tenant_id'), 'Migration 487 missing locally');
$tenant = (int)$pdo->query("SELECT id FROM app_tenants WHERE code='globalmind'")->fetchColumn();
$legacy = TenantLegacyOwner::id($pdo);
priceAssert($tenant > 0 && $tenant !== $legacy, 'Further tenant missing');
$users = [];$requests = [];
try {
    foreach (['disponent','viewer','sales_internal'] as $role) {
        $pdo->prepare("INSERT INTO users(username,email,name,password_hash,status,created_at,updated_at) VALUES(?,?,?,'x','active',NOW(),NOW())")
            ->execute(['pr-'.$role.'-'.bin2hex(random_bytes(3)), $role.'@example.invalid', 'Test '.$role]);
        $id = (int)$pdo->lastInsertIdForTable('users');
        $pdo->prepare("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(?,?,'active')")->execute([$id, $tenant]);
        $pdo->prepare('INSERT INTO tenant_user_roles(user_id,tenant_id,role_id) SELECT ?,tenant_id,id FROM tenant_roles WHERE tenant_id=? AND code=?')->execute([$id, $tenant, $role]);
        $users[$role] = $id;
    }
    // Role standards W5 (migration 487) through the shared resolver.
    $resolver = new OfferActionPermissionResolver($pdo);
    $expected = ['disponent'=>['view'=>true,'create'=>false,'respond'=>true], 'viewer'=>['view'=>true,'create'=>false,'respond'=>false],
        'sales_internal'=>['view'=>true,'create'=>true,'respond'=>false]];
    foreach ($expected as $role => $actions) foreach ($actions as $action => $granted) {
        priceAssert($resolver->resolve($users[$role], $tenant, 'action.offers.price_requests.'.$action)->permissionGranted === $granted, "Standard $role/$action");
    }
    // The confirmed 39-action standard is unchanged (decision W6).
    priceAssert(count(App\Tenancy\OfferActionCatalog::LABELS) === 39, 'Offer action standard changed');

    // Tenant context of the disponent in the Global Mind workspace.
    $_SERVER['HTTP_HOST'] = '127.0.0.1:8088';
    $_SESSION = ['user_id'=>$users['disponent'], '2fa_passed'=>true];
    $workspace = new App\Tenancy\TenantWorkspace($pdo);
    $workspace->state($users['disponent'], $_SESSION);
    $_SESSION['tenant_workspace']['tenant'] = $tenant;
    $access = TenantPriceRequestAccess::current();
    priceAssert($access !== null && $access->tenant() === $tenant, 'Tenant context missing');
    priceAssert($access->allows('respond') && !$access->allows('create'), 'Live right check of the disponent');
    // W1: only members of the tenant with the tenant role "disponent".
    $dispatchers = array_map(static fn(array $row): int => (int)$row['id'], $access->dispatchers());
    priceAssert($dispatchers === [$users['disponent']], 'Tenant dispatchers: '.json_encode($dispatchers));
    priceAssert($access->filterDispatchers([$users['disponent'], $users['viewer'], 1]) === [$users['disponent']], 'Dispatcher filter');
    priceAssert(App\Services\SpotPriceRequestService::dispatcherUsers($pdo) === $access->dispatchers(), 'Legacy dispatcher list not tenant-aware');

    // Request ownership: own request visible, legacy/unassigned request refused.
    $insert = $pdo->prepare("INSERT INTO spot_price_requests(tenant_id,request_type,status_code,source_code,title,data_json,created_by,updated_by,created_at,updated_at) VALUES(?,'ltl','submitted','quick',?,'{}',1,1,NOW(),NOW())");
    $insert->execute([$tenant, 'GM-Anfrage']);$own = $requests[] = (int)$pdo->lastInsertIdForTable('spot_price_requests');
    $insert->execute([null, 'Bestandsanfrage']);$old = $requests[] = (int)$pdo->lastInsertIdForTable('spot_price_requests');
    priceAssert((int)$access->request($own, 'view')['id'] === $own, 'Own request refused');
    try { $access->request($old, 'view'); priceAssert(false, 'Legacy request visible in the tenant path'); } catch (DomainException) {}
    try { $access->request($own, 'create'); priceAssert(false, 'Edit without create right'); } catch (DomainException) {}
    priceAssert(App\Services\SpotPriceRequestService::full($pdo, $own) !== [] && App\Services\SpotPriceRequestService::full($pdo, $old) === [], 'Central loader not scoped');
    // Mail of a further tenant's request uses the tenant transport; legacy requests keep the global path.
    priceAssert(App\Tenancy\TenantPriceRequestMail::tenantOf($pdo, $own) === $tenant && App\Tenancy\TenantPriceRequestMail::tenantOf($pdo, $old) === null, 'Mail tenant');

    // Previous path (legacy owner, without tenant offer mode): the further tenant's request stays invisible.
    (new ReflectionProperty(App\Core\Env::class, 'values'))->setValue(null, ['TENANT_OFFER_READS'=>'0'] + (new ReflectionProperty(App\Core\Env::class, 'values'))->getValue());
    priceAssert(!LegacyOfferTenantGate::active(), 'Previous path expected');
    priceAssert(App\Services\SpotPriceRequestService::full($pdo, $own) === [] && App\Services\SpotPriceRequestService::full($pdo, $old) !== [], 'Previous path scope');
    try { TenantPriceRequestAccess::requireVisible($pdo, $own); priceAssert(false, 'Foreign request visible on the previous path'); } catch (DomainException) {}
    TenantPriceRequestAccess::requireVisible($pdo, $old);
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    foreach ($requests as $id) $pdo->prepare('DELETE FROM spot_price_requests WHERE id=?')->execute([$id]);
    foreach ($users as $id) {
        foreach (['tenant_user_roles','user_tenant_memberships'] as $table) $pdo->prepare("DELETE FROM $table WHERE user_id=?")->execute([$id]);
        $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
    }
}
echo "tenant_price_request_access_web_test OK\n";
