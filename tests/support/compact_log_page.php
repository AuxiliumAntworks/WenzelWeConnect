<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static function requirePermission(string $permission): void {
            $actor=$_GET['actor']??'sysadmin';
            if (!in_array($actor,['sysadmin','reader'],true) || ($actor==='reader' && $permission!=='logging.view')) {
                http_response_code(403); throw new \DomainException('Zugriff verweigert');
            }
        }
    }
}
namespace {
    if (PHP_SAPI!=='cli' && !in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)) { http_response_code(403); exit; }
    spl_autoload_register(static function(string $class):void {
        if(str_starts_with($class,'App\\')) { require_once dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php'; }
    });
    function e(mixed $value):string { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); }
    function selected(mixed $a,mixed $b):string { return (string)$a===(string)$b?' selected':''; }
    function require_login():void {}
    function page_start(string $title,string $subtitle):void {
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
        foreach(['/vendor/uikit/uikit.min.css','/assets/admin/admin-pro.css','/assets/design-system/wc-design-system.css'] as $asset) { echo '<link rel="stylesheet" href="'.$asset.'">'; }
        echo '</head><body class="wc-design-system"><main class="uk-container uk-margin-top"><h1>'.e($title).'</h1><p>'.e($subtitle).'</p>';
    }
    function page_end():void { echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>'; }
    $runtime='/private/tmp/weconnect-mariadb-'.posix_geteuid().'-compactlogs';
    if(is_link($runtime) || fileowner($runtime)!==posix_geteuid() || trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1') { throw new RuntimeException('Synthetic instance required'); }
    $pdo=new \PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname=weconnect_compact_log_ui;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    (new ReflectionProperty(\App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    try { (new \App\Http\Controller\SystemAdministrationController())->logging(); }
    catch(DomainException $error) { echo e($error->getMessage()); }
}
