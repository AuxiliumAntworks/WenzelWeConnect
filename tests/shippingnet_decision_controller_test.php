<?php
declare(strict_types=1);
namespace App\Http\Controller {function header(string $value,bool $replace=true,int $code=0):void {}}
namespace {
require __DIR__.'/support/shippingnet_address_bootstrap.php';
function require_login():void {}
function current_user_is_superadmin():bool {return $GLOBALS['sn_admin'];}
function current_user_id():int {return 7;}
function csrf_check():void {if (($_POST['_csrf'] ?? '')!=='fixture') throw new RuntimeException('CSRF');}
$pdo=shippingnetAddressFixture();(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$pdo->exec("UPDATE customers SET street='Hauptstraße 1' WHERE id=1");
$data=array_replace(array_fill_keys(App\Services\ShippingnetAddressCsv::HEADERS,''),['ID'=>'SRC','BusinessPartnerNumber'=>'001','AddressName1'=>'Müller Logistik GmbH','AddressName2'=>'Lager West','AddressLine1'=>'Lagerstraße 2','AddressPostalCode'=>'8010','AddressCity'=>'Graz','AddressCountryID'=>'AT','_uid'=>'ATU12345678']);
$row=['line'=>2,'number'=>'001','status'=>'manual','data'=>$data,'is_customer_flag'=>1];
$pdo->prepare("INSERT INTO shippingnet_address_runs(id,status,result_json) VALUES(1,'completed',?)")->execute([json_encode(['rows'=>[$row]])]);
$root=sys_get_temp_dir().'/sn-decision-controller-'.bin2hex(random_bytes(4));mkdir($root);$_ENV['SHIPPINGNET_COMPANIES_DIR']=$root;
$_SESSION=[];$GLOBALS['sn_admin']=true;$controller=new App\Http\Controller\ShippingnetDecisionController();
try {
    $_POST=['mode'=>'preview','decision'=>'new_branch','customer_id'=>1,'run_id'=>1,'line'=>2];
    mailThrows(fn()=>$controller->handle(),'CSRF');$_POST['_csrf']='fixture';
    $GLOBALS['sn_admin']=false;mailSame('',$controller->handle(),'Non-admin receives no preview');$GLOBALS['sn_admin']=true;
    $preview=json_decode($controller->handle(),true,512,JSON_THROW_ON_ERROR);mailSame(true,$preview['ok'],'Preview allowed for admin with CSRF');
    mailSame(0,(int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn(),'Controller preview does not write');
    $_POST=['mode'=>'apply','token'=>$preview['token'],'_csrf'=>'fixture','street'=>'Client-forged address'];
    $saved=json_decode($controller->handle(),true,512,JSON_THROW_ON_ERROR);mailSame(true,$saved['ok'],'Server preview saves');
    mailSame('Lagerstraße 2',$pdo->query('SELECT street FROM customer_addresses')->fetchColumn(),'Browser cannot override source fields');
    mailSame('Ergänzender Firmenname: Lager West',$pdo->query('SELECT note FROM customer_addresses')->fetchColumn(),'Branch preserves second SN name');
    mailSame(false,json_decode($controller->handle(),true)['ok'],'Token is single-use');
    mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn(),'Replay cannot duplicate a branch');
    $event=end(App\Core\Audit::$events);mailSame('shippingnet.decision_applied',$event[0],'Decision audited');
    mailSame(7,$event[1][0],'Audit API receives actor as integer');
    mailCheck(str_contains(file_get_contents(dirname(__DIR__).'/app/Http/routes.php'),"'/system/settings/shippingnet-companies/decision', [\\App\\Http\\Controller\\ShippingnetDecisionController::class, 'handle'], Router::SUPERADMIN"),'Explicit superadmin route');
    echo "shippingnet decision controller tests passed\n";
} finally {if(is_file($root.'/.companies.lock'))unlink($root.'/.companies.lock');rmdir($root);}
}
