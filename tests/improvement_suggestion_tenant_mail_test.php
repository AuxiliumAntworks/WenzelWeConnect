<?php
declare(strict_types=1);
// GM-5 (28.11.2026, Nutzerentscheidung A8, Migration 569): the confirmation to the submitter uses the mail values of the tenant
// in which the suggestion was created; suggestions without tenant keep the previous values. Creation stores the working tenant.
require __DIR__.'/support/offer_communication_bootstrap.php';
use App\Services\ImprovementSuggestionNotificationService as Notice;

$pdo = communicationFixture();
$pdo->exec('CREATE TABLE IF NOT EXISTS improvement_suggestions(id INTEGER PRIMARY KEY,user_id INTEGER,user_name TEXT,user_email TEXT,category TEXT,subject TEXT,description TEXT,confirmation_recipient TEXT,confirmation_sent_at TEXT,confirmation_error TEXT,tenant_id INTEGER NULL,updated_at TEXT)');
$pdo->exec("INSERT INTO improvement_suggestions(id,user_email,subject,tenant_id) VALUES(1,'gm@example.test','Idee',2),(2,'alt@example.test','Alt',NULL)");
$capture = new class($pdo) implements App\Services\MailTransport {
    public array $tenants = [];
    public function __construct(private PDO $pdo) {}
    public function send(App\Services\MailMessage $message): bool { $this->tenants[] = App\Services\TenantMailTemplateStore::explicitTenant($this->pdo); return true; }
};
$gm = Notice::submitter($pdo, ['id'=>1,'user_email'=>'gm@example.test','user_name'=>'Gina','subject'=>'Idee','description'=>'x','category'=>'improvement','tenant_id'=>2], $capture);
$old = Notice::submitter($pdo, ['id'=>2,'user_email'=>'alt@example.test','user_name'=>'Alt','subject'=>'Alt','description'=>'y','category'=>'other'], $capture);
mailCheck(!empty($gm['sent']) && !empty($old['sent']), 'Both confirmations sent: '.json_encode([$gm,$old]));
mailSame([2, null], $capture->tenants, 'Tenant of the submitter during delivery, previous values without tenant');
mailSame(null, App\Services\TenantMailTemplateStore::explicitTenant($pdo), 'Tenant context reset');
$create = (string)file_get_contents(dirname(__DIR__).'/app/Services/ImprovementSuggestionCreateService.php');
$reply = (string)file_get_contents(dirname(__DIR__).'/app/Services/ImprovementSuggestionReplyService.php');
mailCheck(str_contains($create, "\$data['tenant_id'] = \\App\\Tenancy\\TenantRequestContext::tenantId();") && str_contains($create, "hasColumn(\$pdo, 'improvement_suggestions', 'tenant_id')"), 'Creation stores the working tenant after migration 569 (NULL in Verwaltung, ZM-2a)');
mailCheck(str_contains($reply, 'TenantMailTemplateStore::within($pdo, $replyTenant,'), 'Reply uses the submitter tenant');
mailCheck(str_contains((string)file_get_contents(dirname(__DIR__).'/_database/migrations/569_improvement_suggestions_tenant.sql'), 'ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL'), 'Migration 569 repeatable');
echo "improvement_suggestion_tenant_mail_test: OK\n";
