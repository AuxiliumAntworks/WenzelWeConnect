<?php
// Included only by the guarded disposable MariaDB workflow; never reads app credentials.
// Earlier fixture starts at the old owned-customer schema; shared companies keep the customer_id FK.
$pdo->exec('ALTER TABLE offers DROP FOREIGN KEY fk_offer_tenant_customer');
$pdo->exec('ALTER TABLE customer_tenant_relations ADD payment_terms_days INT NULL,ADD invoice_cycle VARCHAR(255) NULL');
$pdo->exec('CREATE TABLE customer_tenant_discount_tiers(tenant_id INT,customer_id INT,sort_order INT,days INT,discount_percent DECIMAL(5,2))');
$pdo->exec('CREATE TABLE tenant_customer_defaults(tenant_id INT PRIMARY KEY,payment_terms_days INT,invoice_cycle_days INT,revision INT,use_base TINYINT)');
$pdo->exec('CREATE TABLE customer_default_base(id INT PRIMARY KEY,payment_terms_days INT,invoice_cycle_days INT,revision INT)');
$pdo->exec("INSERT INTO customer_default_base VALUES(1,30,30,1);INSERT INTO tenant_customer_defaults VALUES($w,45,60,1,0),($g,90,120,1,0);UPDATE customer_tenant_relations SET payment_terms_days=21,invoice_cycle='14' WHERE tenant_id=$w AND customer_id=1;INSERT INTO customer_tenant_discount_tiers VALUES($w,1,10,7,2);INSERT INTO customer_tenant_relations(tenant_id,customer_id,payment_terms_days,invoice_cycle) VALUES($g,1,99,'FREMD');UPDATE offers SET customer_id=1 WHERE id=4");
$paymentStand=static fn(int $tenant,int $offer):array=>['tenant_id'=>$tenant,'offer_id'=>$offer,'content'=>['offer'=>['id'=>$offer,'tenant_id'=>$tenant,'customer_id'=>1]],'design'=>['tenant_id'=>$tenant],'parties'=>['recipient'=>['id'=>1]],'structure_rules'=>App\Services\OfferStructureService::defaultRules(),'structure'=>['blocks'=>[]]];
$paymentService=new App\Tenancy\TenantOfferPdfPaymentTerms();
$paymentCapture=static function(array $s)use($pdo,$paymentService):array{
 $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
 try{return $paymentService->capture($pdo,$s);}finally{$pdo->rollBack();}
};
$wStand=$paymentStand($w,1);$gStand=$paymentStand($g,4);
$capturedPayment=$paymentCapture($wStand);
repairAssert($capturedPayment['values']['payment_terms_text']==='2 % Skonto in 7 Tagen, netto 21 Tage'&&$capturedPayment['values']['invoice_cycle_text']==='alle 14 Tage','MariaDB customer terms changed');
repairAssert($paymentCapture($gStand)['values']['invoice_cycle_text']==='FREMD','Same customer tenant conditions leaked');
$fails(fn()=>$paymentCapture($paymentStand($g,1)));
try{$paymentService->capture($pdo,$wStand);throw new RuntimeException('Missing payment snapshot transaction accepted');}catch(LogicException){}
$paymentWriter=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
try{
 $firstPayment=$paymentService->capture($pdo,$wStand);
 $paymentWriter->exec("UPDATE customer_tenant_relations SET payment_terms_days=42 WHERE tenant_id=$w AND customer_id=1;UPDATE customer_tenant_discount_tiers SET discount_percent=3 WHERE tenant_id=$w AND customer_id=1");
 repairAssert($paymentService->capture($pdo,$wStand)===$firstPayment,'Concurrent conditions mixed into PDF snapshot');
}finally{$pdo->rollBack();$paymentWriter=null;}
repairAssert($paymentCapture($wStand)['values']['payment_terms_text']==='3 % Skonto in 7 Tagen, netto 42 Tage'&&$capturedPayment['values']['payment_terms_text']==='2 % Skonto in 7 Tagen, netto 21 Tage','Next capture missed drift or old snapshot mutated');
$pdo->exec("DELETE FROM customer_tenant_discount_tiers WHERE tenant_id=$w;UPDATE customer_tenant_relations SET payment_terms_days=NULL,invoice_cycle=NULL WHERE tenant_id=$w AND customer_id=1");
repairAssert($paymentCapture($wStand)['values']['payment_terms_text']==='netto 45 Tage','Missing conditions failed tenant defaults');
$pdo->exec("UPDATE tenant_customer_defaults SET use_base=1 WHERE tenant_id=$w");repairAssert($paymentCapture($wStand)['values']['invoice_cycle_text']==='alle 30 Tage','Shared base fallback changed');
$dailyStand=$wStand;$dailyStand['structure']['blocks']=[['block_id'=>45,'block_code'=>'freight.spot']];repairAssert($paymentCapture($dailyStand)['values']['invoice_cycle_text']==='','Daily terms invoice cycle retained');
$dailyStand['structure']['blocks'][]=['block_code'=>'custom.table','title'=>'Transport'];repairAssert($paymentCapture($dailyStand)['values']['invoice_cycle_text']==='alle 30 Tage','Mixed terms invoice cycle removed');
$pdo->exec('UPDATE offers SET customer_id=2 WHERE id=4');
echo "Payment terms MariaDB: read-only repeatable capture, concurrent customer/tier changes, same-customer tenant separation, defaults and daily/mixed offers passed.\n";
