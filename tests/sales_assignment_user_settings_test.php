<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static bool $superadmin=true;
        public static function isSuperadmin(): bool {return self::$superadmin;}
    }
}
namespace {
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\SalesAssignmentSettingsService as Settings;
use App\Services\SalesAssignmentUserService as UserSettings;
function page_start(string $title): void {echo '<h1>'.e($title).'</h1>';}
function page_end(): void {}
function checked(mixed $value): string {return $value?' checked':'';}
function current_user_is_superadmin(): bool {return App\Auth\Auth::$superadmin;}
function current_user_is_sysadmin(): bool {return false;}
function wenzel_person_display_name(string $first,string $last,string $fallback): string {return trim($first.' '.$last) ?: $fallback;}
$pdo=mailFixture();
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,name TEXT,email TEXT,status TEXT)');
$pdo->exec("INSERT INTO users VALUES (7,'Admin','admin@example.test','active'),(8,'Benutzer Müller','user@example.test','active'),(9,'Sysadmin','sys@example.test','active'),(10,'Gesperrt','locked@example.test','locked'),(11,'Ohne Mail','','active')");
$pdo->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY,code TEXT,name TEXT)');
$pdo->exec('CREATE TABLE user_roles (user_id INTEGER,role_id INTEGER)');
$pdo->exec("INSERT INTO roles VALUES (1,'superadmin','Superadmin'),(2,'sysadmin','Sysadmin')");
$pdo->exec('INSERT INTO user_roles VALUES (7,1),(9,2)');
$input=['sales_assignment_allowed'=>1,'sales_assignment_recipient'=>1];
$pdo->queries=[];
mailThrows(fn()=>UserSettings::save($pdo,8,$input,8,false,false),'Nur Superadmins');
mailSame([],$pdo->queries,'Denied per-user configuration must not read or write data.');
mailThrows(fn()=>UserSettings::save($pdo,9,$input,7,true,false),'ausschließlich von einem Sysadmin');
mailThrows(fn()=>UserSettings::save($pdo,99,$input,7,true,false),'nicht gefunden');
mailThrows(fn()=>UserSettings::save($pdo,10,$input,7,true,false),'Nur aktive');
mailThrows(fn()=>UserSettings::save($pdo,8,['sales_assignment_recipient'=>1],7,true,false),'auch zur Änderung berechtigt');
UserSettings::save($pdo,8,$input,7,true,false);
mailSame(['user_ids'=>[8],'recipient_id'=>8],Settings::config($pdo),'Per-user grant and notification selection must persist.');
mailSame(false,Settings::allows($pdo,7),'Configuration authority must not imply assignment authority.');
UserSettings::save($pdo,9,$input,9,true,true);
mailSame(['user_ids'=>[8,9],'recipient_id'=>9],Settings::config($pdo),'Editing a second user must preserve existing grants and move the single recipient.');
$before=Settings::config($pdo);
mailThrows(fn()=>UserSettings::save($pdo,11,$input,7,true,false),'gültiger E-Mail-Adresse');
mailSame($before,Settings::config($pdo),'Invalid recipient must roll back the user grant too.');
UserSettings::save($pdo,8,[],7,true,false);
mailSame(['user_ids'=>[9],'recipient_id'=>9],Settings::config($pdo),'Revocation must preserve unrelated recipient.');
UserSettings::save($pdo,9,[],9,true,true);
mailSame(['user_ids'=>[],'recipient_id'=>0],Settings::config($pdo),'Revoking recipient must clear the recipient.');
UserSettings::save($pdo,8,$input,7,true,false);
$pdo->exec("UPDATE users SET status='locked' WHERE id=8");
mailSame(false,Settings::allows($pdo,8),'Locked users must lose access immediately.');
mailSame(null,Settings::recipient($pdo),'Locked recipient must not receive notifications.');
$pdo->exec("UPDATE users SET status='active' WHERE id=8");
$pdo->exec('CREATE TABLE user_webauthn_credentials (id INTEGER PRIMARY KEY,user_id INTEGER,revoked_at TEXT,created_at TEXT)');
$_SESSION=[];$_GET=[];
$data=['id'=>8,'u'=>['first_name'=>'Jörg','last_name'=>'Müller','email'=>'user@example.test','status'=>'active'],'formErrors'=>[],'loadWarnings'=>[],'targetIsDeleted'=>false,'totpSetupNotice'=>null,'userColumns'=>[],'hasContactLink'=>false,'sysadminCount'=>1,'roles'=>[],'userRoles'=>[]];
$prepared=(new App\Services\UserEditPageService())->data($pdo,$data,$_GET,$_SESSION,App\Auth\Auth::isSuperadmin());
$html=(new App\Views\ViewRenderer())->render('users/edit',$prepared);
foreach(['Benutzer bearbeiten','/system/users/edit/?id=8','Geräte','sales_assignment_allowed','sales_assignment_recipient','value="1" checked','/system/users/sales-assignment-access'] as $text)mailCheck(str_contains($html,$text),'User editor integration missing: '.$text);
App\Auth\Auth::$superadmin=false;
$prepared=(new App\Services\UserEditPageService())->data($pdo,$data,$_GET,$_SESSION,App\Auth\Auth::isSuperadmin());
$html=(new App\Views\ViewRenderer())->render('users/edit',$prepared);
mailCheck(!str_contains($html,'name="sales_assignment_allowed"'),'Ordinary user managers must not see editable grants.');
mailCheck(str_contains($html,'name="username"'),'Ordinary user management must remain available.');
$view=file_get_contents(dirname(__DIR__).'/app/Views/users/edit.php');
mailCheck(!str_contains($view,'->prepare(')&&!str_contains($view,'->query('),'Extracted user view must not query data.');
$routes=file_get_contents(dirname(__DIR__).'/app/Http/routes.php');
mailCheck(str_contains($routes,"'userSettings'], [Router::SUPERADMIN, 'users.manage']"),'Per-user configuration route must retain admin and user-management checks.');
echo "sales assignment user settings test passed\n";
}
