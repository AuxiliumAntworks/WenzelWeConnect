<?php
declare(strict_types=1);
// Finding 05.11.2026: on the previous (legacy owner) offer path, offer templates and text templates owned by another
// tenant must stay invisible and unchangeable (settings page, block text choice, automatic intro, template choice).
// Runs ONLY against the local synthetic web instance (marker check); all fixtures inside a rolled-back transaction.
$runtime = '/private/tmp/weconnect-web-'.posix_geteuid();
if (trim((string)@file_get_contents($runtime.'/instance-marker')) !== 'weconnect-local-web-synthetic-only-v1') { fwrite(STDERR, "Synthetic web instance required\n"); exit(2); }
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) { $file = $root.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; if (is_file($file)) require $file; }
});
require $root.'/app/Helpers/helpers.php';
// Run: php -d pdo_mysql.default_socket=/private/tmp/weconnect-mariadb-$UID/mysql.sock tests/legacy_offer_resource_filter_web_test.php
// Previous offer path: the synthetic configuration without the tenant offer mode switch.
$envCopy = tempnam(sys_get_temp_dir(), 'wc-env-');
file_put_contents($envCopy, preg_replace('/^TENANT_OFFER_READS=.*$/m', '', (string)file_get_contents($runtime.'/site/.env')));
App\Core\Env::load($envCopy);
unlink($envCopy);
$_SESSION = [];
function filterAssert(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }

$pdo = App\Core\Database::pdo();
filterAssert(!App\Tenancy\LegacyOfferTenantGate::active(), 'Test needs the previous offer path');
$legacy = App\Tenancy\TenantLegacyOwner::id($pdo);
$other = (int)$pdo->query('SELECT id FROM app_tenants WHERE id<>'.$legacy.' ORDER BY id LIMIT 1')->fetchColumn();
filterAssert($other > 0, 'Second tenant missing');
$pdo->beginTransaction();
try {
    $title = 'Einleitung * Standard';
    // Same block as the legacy intro, default and first in order: on the previous code it would win the automatic intro.
    $introBlock = $pdo->query("SELECT block_id FROM offer_text_templates WHERE title='Einleitung * Standard' AND block_id IS NOT NULL LIMIT 1")->fetchColumn() ?: null;
    $pdo->prepare("INSERT INTO offer_text_templates(block_id,title,freight_type,content,text_align,is_default,is_active,sort_order,created_at,updated_at) VALUES(?,?,'general','Fremder Mandantentext','left',1,1,0,NOW(),NOW())")->execute([$introBlock, $title]);
    $foreignText = (int)$pdo->lastInsertIdForTable('offer_text_templates');
    $pdo->prepare("INSERT INTO offer_text_templates(block_id,title,freight_type,content,text_align,is_default,is_active,sort_order,created_at,updated_at) VALUES(NULL,'Eigener Bestandstext','general','Bestand','left',0,1,100,NOW(),NOW())")->execute();
    $ownText = (int)$pdo->lastInsertIdForTable('offer_text_templates');
    $template = $pdo->query('SELECT * FROM offer_templates WHERE pdf_layout_key IS NULL ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    filterAssert(is_array($template), 'Template fixture missing');
    unset($template['id']);$template['name'] = 'Fremde Vorlage';$template['is_active'] = 1;
    $template = array_intersect_key($template, App\Core\DatabaseSchema::columns($pdo, 'offer_templates'));
    $pdo->prepare('INSERT INTO offer_templates('.implode(',', array_keys($template)).') VALUES('.implode(',', array_fill(0, count($template), '?')).')')->execute(array_values($template));
    $foreignTemplate = (int)$pdo->lastInsertIdForTable('offer_templates');
    $own = $pdo->prepare('INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) VALUES(?,?,?)');
    $own->execute(['text_template', $foreignText, $other]);
    $own->execute(['template', $foreignTemplate, $other]);

    $ids = static fn(array $rows): array => array_map(static fn(array $r): int => (int)$r['id'], $rows);
    $data = App\Services\OfferTextTemplateService::settingsData($pdo, $foreignText);
    filterAssert(!in_array($foreignText, $ids($data['rows']), true), 'Settings list shows a foreign text template');
    filterAssert(in_array($ownText, $ids($data['rows']), true), 'Settings list must keep unregistered legacy rows');
    filterAssert($data['edit'] === null, 'Foreign text template must not open for editing');
    App\Services\OfferTextTemplateService::save($pdo, $foreignText, ['title'=>'Überschrieben','content'=>'x'], null);
    App\Services\OfferTextTemplateService::deactivate($pdo, $foreignText, null);
    $row = $pdo->query('SELECT title,is_active FROM offer_text_templates WHERE id='.$foreignText)->fetch(PDO::FETCH_ASSOC);
    filterAssert($row['title'] === $title && (int)$row['is_active'] === 1, 'Foreign text template must stay unchanged');
    App\Services\OfferTextTemplateService::deactivate($pdo, $ownText, null);
    filterAssert((int)$pdo->query('SELECT is_active FROM offer_text_templates WHERE id='.$ownText)->fetchColumn() === 0, 'Own text template must stay deactivatable');
    filterAssert(!in_array($foreignText, $ids(App\Services\OfferTextTemplateService::forBlock($introBlock ? (int)$introBlock : null, '')), true), 'Block text choice shows a foreign text template');
    $intro = App\Services\OfferTextTemplateService::automaticIntro($pdo, 'standard');
    filterAssert($intro === null || (int)$intro['id'] !== $foreignText, 'Automatic intro picks a foreign text template');
    // Template choice: OfferFormDataService::load() runs schema helpers (implicit commit), so the shared condition is
    // checked directly and its use in the form data source on the previous path.
    $choice = $pdo->query('SELECT t.id FROM offer_templates t WHERE t.is_active=1'.App\Tenancy\LegacyOfferResourceFilter::condition($pdo, 'template', 't'))->fetchAll(PDO::FETCH_COLUMN);
    filterAssert(!in_array($foreignTemplate, array_map('intval', $choice), true), 'Template choice shows a foreign template');
    filterAssert(count($choice) > 0, 'Template choice must keep the legacy templates');
    $source = (string)file_get_contents($root.'/app/Services/OfferFormDataService.php');
    filterAssert(str_contains($source, "WHERE t.is_active=1'.(\$tenantId===null?\\App\\Tenancy\\LegacyOfferResourceFilter::condition(\$pdo,'template','t')"), 'Form data must filter the template choice on the previous path');
    // Decision W4 (05.11.2026): a tariff set imported in another tenant's offer stays out of the legacy selection lists
    // (freight page, block editor, automatic set choice); unregistered sets keep their visibility.
    $set = $pdo->query("SELECT * FROM freight_tariff_sets WHERE is_active=1 ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    filterAssert(is_array($set), 'Tariff set fixture missing');
    unset($set['id']);$set['name'] = 'Fremder Importsatz';$set['matrix_key'] = 'offer_import_test_'.bin2hex(random_bytes(4));
    $pdo->prepare('INSERT INTO freight_tariff_sets('.implode(',', array_keys($set)).') VALUES('.implode(',', array_fill(0, count($set), '?')).')')->execute(array_values($set));
    $foreignSet = (int)$pdo->lastInsertIdForTable('freight_tariff_sets');
    $own->execute(['tariff', $foreignSet, $other]);
    $sets = array_map('intval', $pdo->query('SELECT s.id FROM freight_tariff_sets s WHERE s.is_active=1'.App\Tenancy\LegacyOfferResourceFilter::scope($pdo, 'tariff', 's'))->fetchAll(PDO::FETCH_COLUMN));
    filterAssert(!in_array($foreignSet, $sets, true), 'Legacy tariff list shows a set of another tenant');
    filterAssert(count($sets) > 0, 'Legacy tariff list must keep unregistered sets');
    foreach (['app/Http/Controller/OfferSettingsController.php','app/Http/Controller/OfferController.php','app/Services/OfferFreightSaveService.php'] as $file) {
        filterAssert(str_contains((string)file_get_contents($root.'/'.$file), "LegacyOfferResourceFilter::scope(\$pdo, 'tariff', 's')"), 'Tariff list without scope: '.$file);
    }
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
echo "legacy_offer_resource_filter_web_test OK\n";
