<?php
declare(strict_types=1);
// Real Auth, Router, rollout lock, controllers, view and transactional services.
// Only login establishment and the shared page frame are synthetic.
if (PHP_SAPI!=='cli-server' || ($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1') {http_response_code(404);exit;}
require __DIR__.'/tenant_offer_contacts_database.php';
$pdo=offerContactsTestDatabase();
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$_ENV['TENANT_WORKSPACE_UI']='0';
$sessionDir=(string)getenv('WECONNECT_OFFER_CONTACTS_TEST_SESSIONS');
if (is_link($sessionDir)||!is_dir($sessionDir)||fileowner($sessionDir)!==posix_geteuid()
    ||realpath(dirname($sessionDir))!=='/private/tmp'||!str_starts_with(basename($sessionDir),'weconnect-offer-contacts-')) {
    throw new RuntimeException('Synthetic session directory required');
}
session_save_path($sessionDir);session_name('OFFER_CONTACTS_SYNTHETIC');session_start();
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if ($path==='/fixture/session') {
    $actor=(int)($_GET['actor']??1);
    if (!in_array($actor,[0,1,2,3,4,5],true)){http_response_code(400);exit;}
    $_SESSION=['user_id'=>$actor,'2fa_passed'=>($_GET['mfa']??'1')==='1','device_credential_id'=>10+$actor];
    if (isset($_GET['view'])) $_SESSION['superadmin_view_role_id']=2;
    header('Content-Type: application/json'); echo json_encode(['csrf'=>csrf_token()]);return;
}
function require_login(): void {App\Auth\Auth::requireLogin();}
function csrf_check(): void {App\Security\Csrf::verifyRequest();}
function current_user_is_superadmin(): bool {return App\Auth\Auth::isSuperadmin();}
function current_user_is_sysadmin(): bool {return App\Auth\Auth::isSysadmin();}
function current_user_id(): int {return (int)(App\Auth\Auth::user()['id']??0);}
function selected($a,$b): string {return (string)$a===(string)$b?' selected':'';}
function checked($a): string {return $a?' checked':'';}
function alert_saved(): void {}
function page_start(string $title,string $subtitle='',mixed $badge=null,string $kicker=''): void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><title>'.e($title).'</title></head><body><main><header><h1>'.e($title).'</h1><p>'.e($subtitle).'</p></header>';
}
function page_end(): void {echo '</main></body></html>';}
$router=require $root.'/app/Http/routes.php';
if (!$router->dispatch($_SERVER['REQUEST_METHOD'],$path)){http_response_code(404);echo 'Missing route';}
