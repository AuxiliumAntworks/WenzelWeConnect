<?php
declare(strict_types=1);
namespace App\Services {
    final class SystemErrorMailService {
        public static function send(?\PDO $pdo,array $recipients,string $subject,string $body,string $from): bool {
            file_put_contents(\App\Core\ServerErrorMonitor::directory().'/mail.txt',json_encode(compact('recipients','subject','body','from'),JSON_THROW_ON_ERROR));
            return getenv('TEST_ERROR_NOTIFIER_FAIL')!=='1';
        }
    }
}
namespace {
require dirname(__DIR__,2).'/app/Core/ServerErrorMonitor.php';
$_ENV['SYSTEM_ERROR_REPORT_DIR']=$argv[2];
$_ENV['SYSTEM_ERROR_MAIL_FROM']='system@example.test';
$_SERVER['REQUEST_METHOD']='POST';$_SERVER['REQUEST_URI']='/system/tenders/edit';
$_POST=['id'=>'42','password'=>'test-secret-never-send'];
ini_set('display_errors','0');
App\Core\ServerErrorMonitor::register(dirname(__DIR__,2));
require dirname(__DIR__,2).'/app/bootstrap.php';
$pdo=new PDO('sqlite::memory:');
$pdo->exec("CREATE TABLE users(id INTEGER,email TEXT,status TEXT);CREATE TABLE roles(id INTEGER,code TEXT,name TEXT);CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER);
INSERT INTO users VALUES(1,'sys@example.test','active'),(2,'other@example.test','active');
INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin');INSERT INTO user_roles VALUES(1,1),(2,2)");
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
switch ($argv[1]) {
    case 'exception': throw new RuntimeException('Save failed test-secret-never-send');
    case 'fatal': trigger_error('Fatal delivery fixture',E_USER_ERROR);break;
    case 'handled': http_response_code(500);echo 'Error';break;
    default: http_response_code(200);echo 'OK';
}
}
