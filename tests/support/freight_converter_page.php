<?php
declare(strict_types=1);
namespace App\Auth {
 if (!in_array(PHP_SAPI, ['cli', 'cli-server'], true)) { http_response_code(404); exit; }
 final class Auth {
  public static function user():array{return ['id'=>7,'name'=>'Lokaler Test'];}
  public static function isImpersonating():bool{return false;}
  public static function isViewAsActive():bool{return false;}
  public static function can(string $p):bool{return false;}
  public static function isSysadmin(int $id=0):bool{return false;}
  public static function isSuperadmin(int $id=0):bool{return false;}
 }
}
namespace App\Core {
 final class Database {
  public static function optionalPdo():?\PDO{return null;}
  public static function pdo():\PDO{throw new \RuntimeException('Isolated fixture: no operational database');}
 }
}
namespace App\Services {
 final class FreightConverterAccess {public static function menu(?array $u):bool{return true;}}
}
namespace {
require dirname(__DIR__,2).'/app/bootstrap.php';
require dirname(__DIR__,2).'/app/Helpers/admin.php';
$context=['tenant'=>3,'owner'=>7,'signed'=>['context'=>'fixture','signature'=>'fixture']];
echo (new App\Views\ViewRenderer())->render('tools/freight-converter',compact('context'));
}
