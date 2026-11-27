<?php
declare(strict_types=1);
// Nutzerauftrag 25.11.2026: „Verbesserung vorschlagen“ in allen Mandanten; Verwaltung bleibt beim Bestandsmandanten,
// der Detaillink der Sysadmin-Mail zeigt auf dessen Einstiegsdomain. Absender und Datensatz bleiben unverändert.
require __DIR__.'/support/mail_communication_bootstrap.php';
require_once dirname(__DIR__).'/app/Helpers/admin.php';

use App\Http\TenantAreaBoundary;
use App\Services\ImprovementSuggestionNotificationService as Notifications;
use App\Services\ImprovementSuggestionUrlService as Urls;
use App\Tenancy\{TenantNavigationFilter,TenantRequestContext};

function current_user_id(): int { return 7; }
function branding_asset_path(string $key): ?string { return null; }

$create = '/system/improvement-suggestions/create';
$enforce = static function(string $path): array {
    http_response_code(200);
    ob_start(); $allowed = TenantAreaBoundary::enforce($path, false); ob_end_clean();
    return [$allowed, http_response_code()];
};

// Further tenant without any released area: the suggestion form is open, its administration stays closed.
TenantRequestContext::reset(['tenant'=>3,'name'=>'WeCombi','legacy_owner'=>false,'areas'=>['customers'=>false,'offers'=>false,'tenders'=>false,'revenue'=>false]], true);
mailCheck(in_array($create, TenantAreaBoundary::NEUTRAL, true), 'Suggestion form must be a basic function.');
mailSame([true,200], $enforce($create), 'Further tenant must be able to submit a suggestion.');
mailCheck(TenantNavigationFilter::allows($create), 'Footer button must be shown in a further tenant.');
foreach (['/system/settings/improvement-suggestions','/system/settings/improvement-suggestions/show','/system/settings/improvement-suggestions/screenshot'] as $path) {
    mailSame([false,403], $enforce($path), 'Administration must stay closed in a further tenant: '.$path);
    mailCheck(!TenantNavigationFilter::allows($path), 'Administration link must stay hidden in a further tenant: '.$path);
}
// Legacy owner and requests without context: unchanged.
TenantRequestContext::reset(['tenant'=>1,'name'=>'Wenzel','legacy_owner'=>true,'areas'=>[]], true);
mailCheck($enforce($create)[0] && $enforce('/system/settings/improvement-suggestions')[0], 'Legacy owner must keep form and administration.');
TenantRequestContext::reset(null, true);
mailCheck($enforce($create)[0], 'Without tenant context nothing may change.');

// Detail link: legacy owner entry domain, generic via tenant_operation_primary (no tenant code).
$tenantServer = ['HTTP_HOST'=>'weconnect.global-mind.at','HTTPS'=>'on'];
$pdo = new MailTestPdo();
mailSame('https://weconnect.global-mind.at/system/settings/improvement-suggestions/show?id=5', Urls::adminDetail($pdo, $tenantServer, 5), 'Without tenant tables the request host stays.');
$pdo->exec('CREATE TABLE app_tenants (id INTEGER PRIMARY KEY, code TEXT, entry_domain TEXT)');
$pdo->exec('CREATE TABLE tenant_operation_primary (id INTEGER PRIMARY KEY, tenant_id INTEGER)');
$pdo->exec("INSERT INTO app_tenants VALUES (4,'haupt','WeConnect.Haupt.example.'),(5,'gm','weconnect.global-mind.at')");
$pdo->exec('INSERT INTO tenant_operation_primary VALUES (1,4)');
App\Core\DatabaseSchema::forget($pdo);
mailSame('https://weconnect.haupt.example/system/settings/improvement-suggestions/show?id=5', Urls::adminDetail($pdo, $tenantServer, 5), 'Detail link must use the legacy owner domain.');
$pdo->exec("UPDATE app_tenants SET entry_domain=NULL WHERE id=4");
mailSame('https://weconnect.global-mind.at/system/settings/improvement-suggestions/show?id=5', Urls::adminDetail($pdo, $tenantServer, 5), 'Missing legacy domain falls back to the request host.');
$pdo->exec("UPDATE app_tenants SET entry_domain='weconnect.haupt.example' WHERE id=4");
$_ENV['APP_ENV'] = 'local'; putenv('APP_ENV=local');
mailSame('https://weconnect.global-mind.at/system/settings/improvement-suggestions/show?id=5', Urls::adminDetail($pdo, $tenantServer, 5), 'Local preview must not link into the live system.');
unset($_ENV['APP_ENV']); putenv('APP_ENV');

// Sysadmin mail for a suggestion from a further tenant: detail link on the legacy domain, page link on the tenant domain.
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,email TEXT,status TEXT)');
$pdo->exec("INSERT INTO users VALUES (7,'sysadmin@example.test','active')");
$pdo->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY,code TEXT,name TEXT)');
$pdo->exec('CREATE TABLE user_roles (user_id INTEGER,role_id INTEGER)');
$pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'); INSERT INTO user_roles VALUES(7,1)");
$transport = new class implements App\Services\MailTransport {
    public array $messages = [];
    public function send(App\Services\MailMessage $message): bool { $this->messages[] = $message; return true; }
};
$suggestion = ['id'=>11,'subject'=>'Mandantenvorschlag','description'=>'Text','user_name'=>'Test','user_email'=>'user@example.test','page_url'=>'https://weconnect.global-mind.at/system/tenant-home'];
$result = Notifications::sysadmins($pdo, $suggestion, $transport, ['host'=>'weconnect.global-mind.at','server'=>$tenantServer]);
mailSame(true, $result['sent'], 'Sysadmin notice must be sent.');
$body = $transport->messages[0]->body;
mailCheck(str_contains($body, 'https://weconnect.haupt.example/system/settings/improvement-suggestions/show?id=11'), 'Mail detail link must point to the legacy owner domain.');
mailCheck(str_contains($body, 'https://weconnect.global-mind.at/system/tenant-home'), 'Form page link must stay on the tenant domain.');

echo "improvement suggestion tenant access test passed\n";
