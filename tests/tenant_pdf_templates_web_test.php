<?php
declare(strict_types=1);
// Paket C-II-c2a (decision T2, 06.11.2026): own annual/daily PDF templates per tenant. With a tenant-owned copy of the
// annual template the tenant path prefers it (daily stays the granted shared template), the previous path never sees
// it (template choice, selection, letterhead, PDF layout panel), the template feature stays enabled and an existing
// letterhead is carried over to the copy. Runs ONLY against the local synthetic web instance (marker check) with
// migration 488 applied; fixtures are removed explicitly afterwards.
// Run: php -d pdo_mysql.default_socket=/private/tmp/weconnect-mariadb-$UID/mysql.sock tests/tenant_pdf_templates_web_test.php
$runtime = '/private/tmp/weconnect-web-'.posix_geteuid();
if (trim((string)@file_get_contents($runtime.'/instance-marker')) !== 'weconnect-local-web-synthetic-only-v1') { fwrite(STDERR, "Synthetic web instance required\n"); exit(2); }
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) { $file = $root.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; if (is_file($file)) require $file; }
});
require $root.'/app/Helpers/helpers.php';
App\Core\Env::load($runtime.'/site/.env');
function pdfAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException('FAIL: '.$message); }
use App\Tenancy\{TenantLegacyOwner, TenantPdfTemplates};

$pdo = App\Core\Database::pdo();
$legacy = TenantLegacyOwner::id($pdo);
$tenant = (int)$pdo->query("SELECT id FROM app_tenants WHERE code='globalmind'")->fetchColumn();
$admin = (int)$pdo->query("SELECT id FROM users WHERE username='local-admin'")->fetchColumn();
$annual = (int)$pdo->query("SELECT id FROM offer_templates WHERE pdf_layout_key='annual' ORDER BY id LIMIT 1")->fetchColumn();
$daily = (int)$pdo->query("SELECT id FROM offer_templates WHERE pdf_layout_key='daily' ORDER BY id LIMIT 1")->fetchColumn();
pdfAssert($tenant > 0 && $annual > 0 && $daily > 0 && $admin > 0, 'Fixtures missing');
$copy = 0;
$enabledBefore = App\Services\OfferCreationTemplateCatalog::enabled($pdo);
try {
    // Simulated start-value copy of the annual template owned by the tenant (same layout key, migration 488).
    $row = $pdo->query('SELECT * FROM offer_templates WHERE id='.$annual)->fetch(PDO::FETCH_ASSOC);
    unset($row['id']);$row['name'] = 'Jahresofferte GM-Kopie';
    $pdo->prepare('INSERT INTO offer_templates (`'.implode('`,`', array_keys($row)).'`) VALUES ('.implode(',', array_fill(0, count($row), '?')).')')->execute(array_values($row));
    $copy = (int)$pdo->lastInsertIdForTable('offer_templates');
    $pdo->prepare("INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) VALUES('template',?,?)")->execute([$copy, $tenant]);

    $ids = static fn(array $rows): array => array_map(static fn(array $r): int => (int)$r['id'], $rows);
    pdfAssert($ids(TenantPdfTemplates::rows($pdo, null)) === [$annual, $daily], 'Previous path must keep its templates');
    pdfAssert($ids(TenantPdfTemplates::rows($pdo, $tenant)) === [$copy, $daily], 'Tenant path must prefer its own copy');
    // Locally the template feature may be off for other reasons (missing event table); a copy must not change it.
    pdfAssert(App\Services\OfferCreationTemplateCatalog::enabled($pdo) === $enabledBefore, 'A tenant copy changed the template feature state');
    pdfAssert((int)$pdo->query("SELECT COUNT(DISTINCT pdf_layout_key) FROM offer_templates WHERE pdf_layout_key IN ('annual','daily')")->fetchColumn() === 2, 'Both layout keys must stay counted once');
    pdfAssert($ids(App\Services\OfferCreationTemplateCatalog::choices($pdo, null, 0)) === [$annual, $daily], 'Legacy choice');
    pdfAssert($ids(App\Services\OfferCreationTemplateCatalog::choices($pdo, $tenant, 0)) === [$copy, $daily], 'Tenant choice');
    pdfAssert(in_array($annual, $ids(App\Services\OfferCreationTemplateCatalog::choices($pdo, $tenant, $annual)), true), 'Current granted template of an existing offer must stay selectable');
    $pdo->beginTransaction();
    try { App\Services\OfferCreationTemplateCatalog::selection($pdo, $copy, null); pdfAssert(false, 'Legacy owner selected the tenant copy'); }
    catch (DomainException) {}
    pdfAssert((int)App\Services\OfferCreationTemplateCatalog::selection($pdo, $copy, $tenant)['id'] === $copy, 'Tenant selection of its copy');
    $pdo->rollBack();
    // Letterhead page: the annual template of the context.
    $letterheads = new App\Services\OfferTemplateLetterheadService($pdo);
    pdfAssert((int)$letterheads->annual($admin, $tenant)['id'] === $copy, 'Tenant letterhead must use its copy');
    pdfAssert((int)$letterheads->annual($admin, $legacy)['id'] === $annual, 'Legacy letterhead must keep its template');
    // PDF layout panel: no duplicate tabs for the legacy owner, only the tenant's own templates in its context.
    $settings = new App\Services\OfferPdfTemplateSettings($pdo);
    pdfAssert(!in_array($copy, $ids($settings->rows($admin, $legacy)), true) && in_array($annual, $ids($settings->rows($admin, $legacy)), true), 'Legacy panel shows the tenant copy');
    pdfAssert($ids($settings->rows($admin, $tenant)) === [$copy], 'Tenant panel must list only its own templates');
    // Start values (T2): an existing letterhead of the tenant for the shared template is carried over to the copy.
    if (App\Core\DatabaseSchema::tableExists($pdo, 'offer_template_letterheads')) {
        $pdo->prepare("INSERT INTO offer_template_letterheads(tenant_id,template_id,first_filename,following_filename,pdf_bytes,sha256,revision,updated_by,updated_at) VALUES(?,?,?,?,?,?,1,?,NOW())")
            ->execute([$tenant, $annual, 'erste.pdf', 'folge.pdf', '%PDF-1.4 test', hash('sha256', '%PDF-1.4 test'), $admin]);
        $method = new ReflectionMethod(App\Tenancy\TenantStartValues::class, 'copyLetterhead');
        $method->invoke(new App\Tenancy\TenantStartValues($pdo), $tenant, $annual, $copy);
        pdfAssert((string)$pdo->query("SELECT sha256 FROM offer_template_letterheads WHERE tenant_id=$tenant AND template_id=$copy")->fetchColumn() === hash('sha256', '%PDF-1.4 test'), 'Letterhead not carried over');
    }
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($copy > 0) {
        $pdo->exec("DELETE FROM offer_template_letterheads WHERE tenant_id=$tenant AND template_id IN ($annual,$copy) AND first_filename='erste.pdf'");
        $pdo->exec("DELETE FROM tenant_offer_resources WHERE resource_kind='template' AND resource_id=$copy");
        $pdo->exec("DELETE FROM offer_templates WHERE id=$copy");
    }
}
echo "tenant_pdf_templates_web_test OK\n";
