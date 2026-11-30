<?php
declare(strict_types=1);
// GM-5 (28.11.2026, Nutzerentscheidung): price request mails of every tenant – including the legacy owner – use the tenant
// mail transport; Reply-To is the acting user. Only requests without tenant keep the global path. Synthetic SQLite data.
require dirname(__DIR__).'/app/bootstrap.php';
$assert = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE spot_price_requests(id INTEGER PRIMARY KEY,tenant_id INTEGER NULL)');
$pdo->exec('CREATE TABLE tenant_operation_primary(id INTEGER PRIMARY KEY,tenant_id INTEGER)');
$pdo->exec('INSERT INTO tenant_operation_primary VALUES(1,1)');
$pdo->exec('INSERT INTO spot_price_requests VALUES(10,1),(11,2),(12,NULL)');
$assert(App\Tenancy\TenantPriceRequestMail::tenantOf($pdo, 10) === 1, 'Legacy owner request uses its tenant transport');
$assert(App\Tenancy\TenantPriceRequestMail::tenantOf($pdo, ['id'=>11]) === 2, 'Further tenant request uses its tenant transport');
$assert(App\Tenancy\TenantPriceRequestMail::tenantOf($pdo, 12) === null, 'Request without tenant keeps the global path');
$source = (string)file_get_contents(dirname(__DIR__).'/app/Tenancy/TenantPriceRequestMail.php');
$assert(str_contains($source, 'TenantMailTemplateStore::within($pdo, $tenant,') && str_contains($source, 'MailSenderService::replyTo($replyUser)')
    && str_contains($source, "new MailMessage(\$to, \$subject, \$prepared, '', '', \$replyTo, '', '', \$html, [], 'text', \$tenant), true)"), 'Frame and Reply-To of the request tenant, Reply-To kept by the tenant transport');
foreach (['app/Services/SpotPriceRequestService.php'=>2, 'app/Services/PriceRequestConversationNotificationService.php'=>1] as $file=>$count) {
    $text = (string)file_get_contents(dirname(__DIR__).'/'.$file);
    $assert(substr_count($text, 'TenantPriceRequestMail::send(') === $count && substr_count($text, ', Auth::user() ?: [])') >= $count, 'Callers pass the acting user: '.$file);
}
echo "tenant_price_request_mail_scope_test: OK\n";
