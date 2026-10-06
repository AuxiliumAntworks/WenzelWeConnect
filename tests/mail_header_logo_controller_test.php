<?php
declare(strict_types=1);
namespace App\Core { final class Database { public static \PDO $pdo; public static function pdo():\PDO{return self::$pdo;} } }
namespace {
ob_start();
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
$pdo=App\Core\Database::$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE tenant_mail_header_logos(scope_id INTEGER,sha256 TEXT,mime_type TEXT,file_name TEXT,contents BLOB,PRIMARY KEY(scope_id,sha256))');
$bytes=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lR8AAAAASUVORK5CYII=');$sha=hash('sha256',$bytes);
$pdo->prepare('INSERT INTO tenant_mail_header_logos VALUES(?,?,?,?,?)')->execute([22,$sha,'image/png','logo.png',$bytes]);
$c=new App\Http\Controller\MailHeaderLogoController();
$_GET=['tenant'=>'22','v'=>$sha];if($c->show()!==$bytes)throw new RuntimeException('Published logo missing');
foreach([['tenant'=>'11','v'=>$sha],['tenant'=>'22','v'=>str_repeat('0',64)],['tenant'=>'-1','v'=>$sha],['v'=>$sha],['tenant'=>['22'],'v'=>$sha],['tenant'=>'22','v'=>['sha']]] as $q){$_GET=$q;http_response_code(200);if($c->show()!==''||http_response_code()!==404)throw new RuntimeException('Invalid public logo accepted');}
$pdo->exec("UPDATE tenant_mail_header_logos SET contents='corrupt'");$_GET=['tenant'=>'22','v'=>$sha];if($c->show()!=='')throw new RuntimeException('Corrupt asset served');
ob_end_clean();echo "Public mail-header controller: published raster, tenant boundary, unknown hash, malformed input and integrity passed.\n";
}
