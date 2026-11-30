<?php
declare(strict_types=1);
require __DIR__.'/support/portal_reminder_lead_bootstrap.php';

use App\Services\OfferPortalActionService;
use App\Services\OfferPortalNotificationService;
use App\Services\OfferPortalTokenService;
use App\Services\UserNotificationPreferenceService;

$pdo = domainFixture();
$pdo->exec('CREATE TABLE wenzel_contact_departments (id INTEGER PRIMARY KEY,name TEXT)');
$pdo->exec('ALTER TABLE users ADD COLUMN status TEXT DEFAULT "active"');
$pdo->exec('CREATE TABLE user_preferences (user_id INTEGER,preference_key TEXT,preference_value TEXT,created_at TEXT,updated_at TEXT,PRIMARY KEY(user_id,preference_key))');
$pdo->exec("UPDATE wenzel_contacts SET email='shared@example.test' WHERE id IN (11,12)");
$pdo->exec("INSERT INTO users (id,name,email,status) VALUES (9,'Former colleague','shared@example.test','deleted')");
$pdo->exec("INSERT INTO users (id,name,email,status) VALUES (10,'Author','author@example.test','active')");
$pdo->exec('ALTER TABLE offers ADD COLUMN created_by INTEGER');
$pdo->exec('UPDATE offers SET created_by=10 WHERE id=21');
$pdo->exec("INSERT INTO offer_contact_assignments VALUES (21,11,'processor')");
$pdo->exec("DELETE FROM offer_contact_assignments WHERE offer_id=21 AND assignment_role='sales'");
$pdo->exec("INSERT INTO user_preferences VALUES (8,'notifications.offer_customer_response','0',NOW(),NOW())");
communicationSetting($pdo, 'system_mail_template_enabled', '0');
$token = OfferPortalTokenService::token($pdo, 21);
$transport = new RecordingOfferTransport();
$notify = static function () use ($pdo, $token, $transport): void {
    mailSame(false, $pdo->inTransaction(), 'Notify only after commit');
    OfferPortalNotificationService::notify($pdo, OfferPortalTokenService::find($pdo, $token), 'accepted', '', 'Customer', 'customer@example.test', $transport);
};
mailSame(false, UserNotificationPreferenceService::allowsEmail($pdo, 'shared@example.test', 'offer_customer_response'), 'Regression fixture reproduces the deleted email account veto');
mailSame(['done'=>'accepted'], OfferPortalActionService::apply($pdo, $token, ['customer_action'=>'accepted'], [], null, static function (): void {}, $notify), 'Portal acceptance succeeds');
mailSame(['shared@example.test'], array_column($transport->messages, 'to'), 'Assigned active processor receives mail despite deleted email account and unrelated opted-out shared-mailbox colleague');
mailCheck(str_contains($transport->messages[0]->body, '/angebot/download?token='.$token), 'Acceptance keeps PDF link');
OfferPortalActionService::apply($pdo, $token, ['customer_action'=>'accepted'], [], null, static function (): void {}, $notify);
mailSame(1, count($transport->messages), 'Repeat acceptance cannot duplicate the mail');

$send = static function (string $action = 'accepted') use ($pdo, $token): array {
    $transport = new RecordingOfferTransport();
    OfferPortalNotificationService::notify($pdo, OfferPortalTokenService::find($pdo, $token), $action, 'Reason', '', '', $transport);
    return array_column($transport->messages, 'to');
};
foreach (['rejected','change_requested'] as $action) {
    mailSame(['shared@example.test'], $send($action), 'Assigned processor preference applies to '.$action);
}
$pdo->exec("INSERT INTO user_preferences VALUES (7,'notifications.offer_customer_response','0',NOW(),NOW())");
mailSame([], $send(), 'Explicit processor opt-out is respected without author fallback');
$pdo->exec("INSERT INTO offer_contact_assignments VALUES (21,12,'sales')");
$pdo->exec("UPDATE user_preferences SET preference_value='1' WHERE user_id=8");
mailSame(['shared@example.test'], $send(), 'Eligible sales contact sharing the address is checked before deduplication');
$pdo->exec("UPDATE user_preferences SET preference_value='1' WHERE user_id=7");
mailSame(['shared@example.test'], $send(), 'Two eligible assignments sharing a mailbox produce one mail');
$pdo->exec("DELETE FROM offer_contact_assignments WHERE offer_id=21 AND assignment_role='sales'");
$pdo->exec("UPDATE users SET status='blocked' WHERE id=7");
mailSame([], $send(), 'Blocked explicitly linked processor remains excluded');
$pdo->exec("UPDATE users SET status='active' WHERE id=7");
$pdo->exec("INSERT INTO wenzel_contacts (id,name,email,is_active,sort_order) VALUES (14,'External sales','external@example.test',1,4)");
$pdo->exec("INSERT INTO offer_contact_assignments VALUES (21,14,'sales'),(21,12,'dispatcher')");
mailSame(['shared@example.test','external@example.test'], $send(), 'External contact and legacy dispatcher remain eligible, shared mailbox deduplicates');
$pdo->exec("UPDATE wenzel_contacts SET email='dispatcher@example.test' WHERE id=12");
mailSame(['shared@example.test','external@example.test','dispatcher@example.test'], $send(), 'Legacy dispatcher identity also preserves explicit user preferences');
$pdo->exec("UPDATE user_preferences SET preference_value='0' WHERE user_id=8");
mailSame(['shared@example.test','external@example.test'], $send(), 'Legacy dispatcher opt-out respected');
$pdo->exec('DROP TABLE user_preferences');
mailSame(['shared@example.test','external@example.test','dispatcher@example.test'], $send(), 'Installations without preferences keep previous delivery behavior');
// GM-5 (28.11.2026): mail values (sender, archive BCC, frame) of the offer tenant, also via an old portal token.
$capture = new class($pdo) implements App\Services\MailTransport {
    public array $tenants = [];
    public function __construct(private PDO $pdo) {}
    public function send(App\Services\MailMessage $message): bool { $this->tenants[] = App\Services\TenantMailTemplateStore::explicitTenant($this->pdo); return true; }
};
if (!App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'tenant_id')) { $pdo->exec('ALTER TABLE offers ADD COLUMN tenant_id INTEGER'); App\Core\DatabaseSchema::forget($pdo); }
$pdo->exec('UPDATE offers SET tenant_id=3 WHERE id=21');
OfferPortalNotificationService::notify($pdo, OfferPortalTokenService::find($pdo, $token), 'rejected', 'Reason', '', '', $capture);
mailCheck($capture->tenants !== [] && array_unique($capture->tenants) === [3], 'Portal notice uses the offer tenant: '.json_encode($capture->tenants));
mailSame(null, App\Services\TenantMailTemplateStore::explicitTenant($pdo), 'Tenant context reset after the portal notice');
echo "offer portal shared mailbox notification test passed\n";
