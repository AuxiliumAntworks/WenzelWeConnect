<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){http_response_code(403);exit;}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-contacts-20261007';
if(is_link($runtime)||fileowner($runtime)!==$uid||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Synthetic local server required');
$db=getenv('PAYMENT_TEST_DATABASE');if(!preg_match('/^weconnect_payment_test_[a-f0-9]{10}$/D',$db))throw new RuntimeException('Synthetic database required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$db.';charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$runtimeInfo=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
if(realpath($runtimeInfo['d'])!==realpath($runtime.'/data')||(int)$runtimeInfo['n']!==1||$runtimeInfo['e']!=='OFF')throw new RuntimeException('Invalid server');
if(!is_dir($runtime.'/payment-sessions'))mkdir($runtime.'/payment-sessions',0700);
session_save_path($runtime.'/payment-sessions');session_start();
require_once dirname(__DIR__,2).'/app/bootstrap.php';
$actor=1;$id=42;$request=new App\Tenancy\CustomerPaymentRequest($pdo);$store=new App\Tenancy\TenantCustomerPaymentTerms($pdo);
$ctx=$request->resolve($actor,$id,$_GET,$_POST,$_SESSION,$_SERVER['REQUEST_METHOD'],true);
if($path==='/system/customers/show'){require __DIR__.'/customer_payment_detail_page.php';exit;}
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 try{
  $net=trim((string)($_POST['payment_terms_days']??''));
  $net=$net===''?null:(int)$net;
  $tiers=App\Services\CustomerPaymentTermsService::tiersFromInput($_POST['payment_discount_days']??[],$_POST['payment_discount_percent']??[],$net);
  $store->locked(function()use($pdo,$store,$ctx,$id,$net,$tiers):void{$pdo->beginTransaction();try{$store->save($ctx,$id,$net,App\Services\CustomerPaymentTermsService::invoiceCycleFromInput($_POST),$tiers);$pdo->commit();}catch(Throwable $e){$pdo->rollBack();throw $e;}});
  header('Location: /system/customers/edit?id=42&payment_tenant='.$ctx['tenant'].'&saved=1#customer-edit-register',true,303);exit;
 }catch(Throwable $e){$_SESSION['customer_upload_error']=$e->getMessage();}
}
$paymentFixture=static function(array $customer)use($request,$store,$ctx,$id):array{
 $paymentProfiles=$request->profiles($ctx,$id,$_SESSION['customer_payment_form_key']);
 $profile=$store->read($ctx['tenant'],$id);
 $customer['uid_number']='';$customer['uid_absence_reason']='small_business';
 $customer['payment_terms_days']=$profile['payment_terms_days'];$customer['invoice_cycle']=$profile['invoice_cycle'];
 if($_SERVER['REQUEST_METHOD']==='POST'){$customer['payment_terms_days']=$_POST['payment_terms_days'];$customer['invoice_cycle']=App\Services\CustomerPaymentTermsService::invoiceCycleFromInput($_POST);$profile['tiers']=array_map(static fn($d,$p):array=>['days'=>$d,'discount_percent'=>$p],$_POST['payment_discount_days']??[],$_POST['payment_discount_percent']??[]);}
 return ['customer'=>$customer,'paymentContext'=>$ctx,'paymentProfiles'=>$paymentProfiles,'paymentDiscountTiers'=>$profile['tiers']];
};
ob_start();require __DIR__.'/customer_form_sections_page.php';$html=ob_get_clean();
echo str_replace(['</head>','</body>'],['<link rel="stylesheet" href="/assets/admin/tenant-toolbar.css"></head>','<script src="/assets/admin/tenant-toolbar.js"></script></body>'],$html);
