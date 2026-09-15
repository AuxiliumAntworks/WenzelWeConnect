<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\ImprovementSuggestionNotificationService as Notifications;
function db_column_exists(string $table,string $column): bool { return false; }
function wenzel_absolute_admin_url(string $path): string { return 'https://example.test'.$path; }
function current_user_id(): int { return 7; }
function branding_asset_path(string $key): ?string { return null; }
$pdo=new MailTestPdo();
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,email TEXT,status TEXT)');
$pdo->exec("INSERT INTO users VALUES (7,'sysadmin@example.test','active')");
$pdo->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY,code TEXT,name TEXT)');
$pdo->exec('CREATE TABLE user_roles (user_id INTEGER,role_id INTEGER)');
$pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'); INSERT INTO user_roles VALUES(7,1)");
$pdo->exec("INSERT INTO users VALUES(8,'inactive@example.test','inactive'),(9,'bad-address','active'); INSERT INTO user_roles VALUES(7,1),(8,1),(9,1)");
mailSame(['sysadmin@example.test'],Notifications::sysadminRecipients($pdo),'Only active valid sysadmin emails, deduplicated');
$pdo->exec('CREATE TABLE user_preferences (user_id INTEGER,preference_key TEXT,preference_value TEXT)');
$pdo->exec("INSERT INTO user_preferences VALUES (7,'notifications.improvement_received','0'),(7,'notifications.improvement_confirmation','0')");
$transport=new class implements App\Services\MailTransport {
    public array $messages=[];
    public function send(App\Services\MailMessage $message): bool { $this->messages[]=$message; return true; }
};
$suggestion=['id'=>9,'user_email'=>'sysadmin@example.test','subject'=>'Müller <Test>','description'=>'<script>Test</script>','user_name'=>'Jörg'];
mailSame(true,Notifications::sysadmins($pdo,$suggestion,$transport)['skipped'],'Disabled sysadmin notice must skip.');
mailSame(true,Notifications::submitter($pdo,$suggestion,$transport)['skipped'],'Disabled confirmation must skip.');
mailSame(0,count($transport->messages),'Disabled suggestions must not reach the transport.');
$pdo->exec("UPDATE user_preferences SET preference_value='1'");
mailSame(true,Notifications::sysadmins($pdo,$suggestion,$transport)['sent'],'Enabled sysadmin notice must still work after extraction.');
mailSame(true,Notifications::submitter($pdo,$suggestion,$transport)['sent'],'Enabled confirmation must still work after extraction.');
mailSame(2,count($transport->messages),'Two independent enabled notifications expected.');
mailCheck(str_contains($transport->messages[0]->body,'&lt;script&gt;Test&lt;/script&gt;'),'Suggestion description must remain escaped.');
echo "improvement notification preferences test passed\n";
