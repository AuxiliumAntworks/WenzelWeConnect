<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static array $checks=[];
        public static function requireLogin():void { self::$checks[]='login'; if ($GLOBALS['mode']==='anonymous') { http_response_code(401);exit; } }
        public static function requirePermission(string $permission):void { self::$checks[]=$permission; if ($GLOBALS['mode']==='denied') { http_response_code(403);exit; } }
    }
}
namespace {
    require __DIR__.'/../../app/bootstrap.php';
    function csrf_check():void { verify_csrf(); }
    final class UserAccessProbePdo extends PDO {
        public int $accesses=0;
        public function __construct() { parent::__construct('sqlite::memory:'); }
        public function prepare(string $query,array $options=[]):PDOStatement|false { $this->accesses++;throw new RuntimeException('Unexpected database access'); }
        public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false { $this->accesses++;throw new RuntimeException('Unexpected database access'); }
        public function exec(string $statement):int|false { $this->accesses++;throw new RuntimeException('Unexpected database access'); }
    }
    [$script,$class,$method,$mode]=$argv;
    $pdo=new UserAccessProbePdo();(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $_SERVER=['REQUEST_METHOD'=>'POST','REQUEST_URI'=>'/system/users/edit'];
    $_SESSION=['user_id'=>1,'_csrf'=>'fixture-session-token'];$_GET=[];$_POST=['_csrf'=>'wrong-token'];
    ob_start();
    register_shutdown_function(static function()use($pdo):void { echo json_encode(['status'=>http_response_code(),'body'=>ob_get_clean(),'queries'=>$pdo->accesses,'checks'=>App\Auth\Auth::$checks],JSON_THROW_ON_ERROR); });
    (new $class())->$method();
}
