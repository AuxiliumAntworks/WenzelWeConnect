<?php
declare(strict_types=1);
// GM-5 (29.11.2026, Nutzerentscheidung Paket 1): customer letter layout (incl. place) of every tenant – the legacy owner
// included – from its design profile (own before base); documents without tenant keep offer_settings. Synthetic SQLite.
require dirname(__DIR__).'/app/bootstrap.php';
$assert = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
putenv('TENANT_DESIGN_PARAMETERS=1'); $_ENV['TENANT_DESIGN_PARAMETERS'] = '1';
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT,name TEXT)');
$pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel'),(2,'globalmind','Global Mind')");
$pdo->exec('CREATE TABLE tenant_operation_primary(id INTEGER PRIMARY KEY,tenant_id INTEGER)'); $pdo->exec('INSERT INTO tenant_operation_primary VALUES(1,1)');
$pdo->exec('CREATE TABLE offer_settings(setting_key TEXT,setting_value TEXT,is_active INT)');
$pdo->exec("INSERT INTO offer_settings VALUES('customer_document_sender_line','Alt GmbH - Altweg 1',1),('customer_document_place','Altort',1),('customer_document_heading_size_pt','13',1)");
$pdo->exec('CREATE TABLE tenant_design_parameter_profiles(scope_id INTEGER PRIMARY KEY,values_json TEXT,revision INTEGER)');
$profile = $pdo->prepare('INSERT INTO tenant_design_parameter_profiles VALUES(?,?,1)');
$profile->execute([0, json_encode(['customer_document_place'=>'Grundort','customer_document_heading_size_pt'=>'11'])]);
$profile->execute([1, json_encode(['customer_document_sender_line'=>'Wenzel Design GmbH','customer_document_place'=>'Werndorf'])]);
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$layout = new ReflectionMethod(App\Services\CustomerDocumentService::class, 'layoutForDocument');
$wenzel = $layout->invoke(null, $pdo, ['tenant_id'=>1]);
$assert($wenzel['sender_line'] === 'Wenzel Design GmbH' && $wenzel['place'] === 'Werndorf' && (float)$wenzel['heading_size'] === 11.0, 'Legacy owner reads its design profile: '.json_encode([$wenzel['sender_line'], $wenzel['place'], $wenzel['heading_size']]));
$gm = $layout->invoke(null, $pdo, ['tenant_id'=>2]);
$assert($gm['place'] === 'Grundort' && $gm['sender_line'] !== 'Alt GmbH - Altweg 1', 'Further tenant inherits the base value, never offer_settings');
$none = $layout->invoke(null, $pdo, ['offer_company_id'=>0]);
$assert($none['sender_line'] === 'Alt GmbH - Altweg 1' && $none['place'] === 'Altort' && (float)$none['heading_size'] === 13.0, 'Document without tenant unchanged');
echo "customer_document_layout_tenant_test: OK\n";
