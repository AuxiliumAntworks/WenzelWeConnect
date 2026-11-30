<?php
declare(strict_types=1);
// GM-5 (29.11.2026, Nutzerentscheidung): rule V5 of the public offer page applies to every tenant, the legacy owner included:
// logo, footer text and links only from own values, label = tenant name without own label. Synthetic SQLite data.
require dirname(__DIR__).'/app/bootstrap.php';
$assert = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>'; $sha = hash('sha256', $svg);
$pdo->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,name TEXT)');
$pdo->exec("INSERT INTO app_tenants VALUES(1,'Wenzel Logistics GmbH'),(2,'Global Mind GmbH')");
$pdo->exec('CREATE TABLE tenant_operation_primary(id INTEGER PRIMARY KEY,tenant_id INTEGER)'); $pdo->exec('INSERT INTO tenant_operation_primary VALUES(1,1)');
$pdo->exec('CREATE TABLE tenant_design_parameter_profiles(scope_id INTEGER PRIMARY KEY,values_json TEXT)');
$pdo->exec('CREATE TABLE tenant_design_parameter_assets(sha256 TEXT,mime_type TEXT,file_name TEXT,contents BLOB,created_at TEXT)');
$pdo->prepare('INSERT INTO tenant_design_parameter_assets VALUES(?,?,?,?,NULL)')->execute([$sha, 'image/svg+xml', 'l.svg', $svg]);
$profile = $pdo->prepare('INSERT INTO tenant_design_parameter_profiles VALUES(?,?)');
$profile->execute([0, json_encode(['customer_portal_footer_label'=>'Basis','customer_portal_footer_text'=>'Basistext','customer_portal_footer_website_url'=>'https://base.example.invalid','asset:main_logo'=>$sha])]);
$profile->execute([1, json_encode(['color_primary'=>'#123456'])]);
$design = (new App\Tenancy\TenantOfferPortalDesign($pdo))->load(1);
$values = $design['values'];
$assert($values['customer_portal_footer_label'] === 'Wenzel Logistics GmbH' && $values['customer_portal_footer_text'] === '' && $values['customer_portal_footer_website_url'] === '' && $design['logo'] === '', 'Legacy owner without own values follows V5: '.json_encode([$values, $design['logo']]));
$pdo->prepare('UPDATE tenant_design_parameter_profiles SET values_json=? WHERE scope_id=1')->execute([json_encode(['customer_portal_footer_label'=>'Wenzel Logistics','customer_portal_footer_text'=>'Eigener Text','customer_portal_footer_website_url'=>'https://wenzel.example.invalid','asset:main_logo_dark'=>$sha])]);
$design = (new App\Tenancy\TenantOfferPortalDesign($pdo))->load(1);
$assert($design['values']['customer_portal_footer_label'] === 'Wenzel Logistics' && $design['values']['customer_portal_footer_text'] === 'Eigener Text' && str_starts_with((string)$design['logo'], 'data:image/svg+xml;base64,'), 'Own values of the legacy owner shown unchanged (live case)');
echo "tenant_offer_portal_design_v5_test: OK\n";
