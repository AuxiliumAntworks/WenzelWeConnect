<?php
declare(strict_types=1);
namespace App\Http\Controller {
    function header(string $value,bool $replace=true,int $code=0):void { $GLOBALS['navigation_headers'][]=$value; }
}
namespace {
    require __DIR__.'/shippingnet_address_bootstrap.php';
    function require_login():void {}
    function current_user_is_superadmin():bool { return true; }
    function csrf_check():void { if (($_POST['_csrf'] ?? '')!=='fixture') throw new RuntimeException('CSRF failure'); }
    $pdo=shippingnetAddressFixture();(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $_ENV['SHIPPINGNET_COMPANIES_QUEUE_DIR']=$argv[1];$_SERVER['REQUEST_METHOD']='POST';$_GET=[];
    $_POST=json_decode($argv[2],true,512,JSON_THROW_ON_ERROR);$_SESSION=[];
    register_shutdown_function(static function():void {
        echo json_encode(['headers'=>$GLOBALS['navigation_headers'] ?? [],'draft'=>$_SESSION['sn_address_draft'] ?? []],JSON_THROW_ON_ERROR);
    });
    (new App\Http\Controller\ShippingnetAddressController())->index();
}
