<?php
declare(strict_types=1);
// GM-5 (28.11.2026, Nutzerentscheidung A9): creator reports of the contact data completion run use the mail values of the
// recipient's tenant (legacy owner if member there, otherwise the lowest active membership); superadmin report unchanged.
require dirname(__DIR__).'/app/bootstrap.php';
$assert = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE user_tenant_memberships(user_id INTEGER,tenant_id INTEGER,status TEXT)');
$pdo->exec('CREATE TABLE tenant_operation_primary(id INTEGER PRIMARY KEY,tenant_id INTEGER)');
$pdo->exec('INSERT INTO tenant_operation_primary VALUES(1,1)');
// 15: Wenzel only; 40: Global Mind only; 41: WeCombi + Wenzel (legacy owner wins); 42: Global Mind + WeCombi (lowest id); 43: inactive.
$pdo->exec("INSERT INTO user_tenant_memberships VALUES(15,1,'active'),(40,2,'active'),(41,3,'active'),(41,1,'active'),(42,3,'active'),(42,2,'active'),(43,2,'disabled')");
$method = new ReflectionMethod(App\Services\ContactDataCompletionService::class, 'recipientTenants');
$tenants = $method->invoke(null, $pdo, [15, 40, 41, 42, 43, 0]);
ksort($tenants);
$assert($tenants === [15=>1, 40=>2, 41=>1, 42=>2], 'Recipient tenants: '.json_encode($tenants));
$assert($method->invoke(null, $pdo, []) === [], 'No recipients, no query result');
$source = (string)file_get_contents(dirname(__DIR__).'/app/Services/ContactDataCompletionService.php');
$assert(str_contains($source, 'TenantMailTemplateStore::within($pdo, $mailTenant, static fn() => self::sendMail($to, $subject, $body))'), 'Creator report sent inside the recipient tenant');
$assert(substr_count($source, 'TenantMailTemplateStore::within(') === 1, 'Superadmin report stays on the system values');
echo "contact_data_completion_tenant_mail_test: OK\n";
