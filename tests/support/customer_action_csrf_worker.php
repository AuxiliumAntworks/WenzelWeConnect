<?php
declare(strict_types=1);

namespace App\Auth {
    // Authentication is the boundary here; controller, action service, PDO and
    // the actual CSRF verifier execute below without mocked business methods.
    final class Auth {
        public static function requireLogin(): void {}
        public static array $permissions=[];
        public static function requirePermission(string $permission): void { self::$permissions[]=$permission; }
    }
}
namespace {
    require __DIR__.'/../../app/bootstrap.php';
    function require_login(): void {}
    function csrf_check(): void { verify_csrf(); }
    final class CustomerCsrfProbePdo extends PDO {
        public int $accesses=0;
        public function __construct() { parent::__construct('sqlite::memory:'); }
        public function prepare(string $query,array $options=[]): PDOStatement|false { $this->accesses++;throw new RuntimeException('Database access before CSRF rejection'); }
        public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false { $this->accesses++;throw new RuntimeException('Database access before CSRF rejection'); }
        public function exec(string $statement): int|false { $this->accesses++;throw new RuntimeException('Database write before CSRF rejection'); }
    }
    $pdo=new CustomerCsrfProbePdo();
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $_SERVER=['REQUEST_METHOD'=>'POST','REQUEST_URI'=>$argv[2]];
    $_SESSION=['user_id'=>1,'_csrf'=>'test-session-token'];
    $_POST=['customer_id'=>10];
    if ($argv[3]==='invalid') { $_POST['_csrf']='wrong-token'; }
    ob_start();
    register_shutdown_function(static function() use ($pdo): void {
        echo json_encode(['status'=>http_response_code(),'body'=>ob_get_clean(),'queries'=>$pdo->accesses,'permissions'=>App\Auth\Auth::$permissions],JSON_THROW_ON_ERROR);
    });
    (new App\Http\Controller\CustomerController())->{$argv[1]}();
}
