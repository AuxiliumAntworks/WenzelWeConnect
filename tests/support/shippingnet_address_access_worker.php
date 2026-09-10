<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
function require_login(): void { if ($GLOBALS['mode'] === 'anonymous') { http_response_code(401); exit; } }
function current_user_is_superadmin(): bool { return $GLOBALS['mode']==='csrf'; }
function csrf_check():void {http_response_code(419);exit;}
[$script,$method,$mode]=$argv;
final class ShippingnetAccessProbePdo extends PDO
{
    public int $accesses=0;
    public function __construct() { parent::__construct('sqlite::memory:'); }
    public function prepare(string $query,array $options=[]):PDOStatement|false { $this->accesses++;throw new RuntimeException('Unexpected database access'); }
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false { $this->accesses++;throw new RuntimeException('Unexpected database access'); }
}
$pdo=new ShippingnetAccessProbePdo();(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
ob_start();register_shutdown_function(static function()use($pdo):void { echo json_encode(['status'=>http_response_code(),'body'=>ob_get_clean(),'queries'=>$pdo->accesses]); });
(new App\Http\Controller\ShippingnetAddressController())->$method();
