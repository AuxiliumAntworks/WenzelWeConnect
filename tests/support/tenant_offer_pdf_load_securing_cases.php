<?php
// Required only by the guarded disposable MariaDB workflow fixture.
$pdo->exec('ALTER TABLE customers ADD load_securing_requirements TEXT');
$pdo->exec('CREATE TABLE customer_load_securing_images(id INT PRIMARY KEY,customer_id INT,original_name VARCHAR(255),storage_path VARCHAR(500),sort_order INT)');
$pdo->exec("UPDATE customers SET load_securing_requirements='Shared company securing text' WHERE id=1");
$securingOffer=['id'=>1,'tenant_id'=>$w,'customer_id'=>1,'show_load_securing'=>1,'load_securing_mode'=>'custom','load_securing_requirements'=>'Private Wenzel requirements'];
$securingService=new App\Tenancy\TenantOfferPdfLoadSecuring();
$securingCapture=static function(array $offer,int $tenant)use($pdo,$securingService):array{
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
    try{return $securingService->capture($pdo,$tenant,$offer,dirname(__DIR__,2));}finally{$pdo->rollBack();}
};
$wenzelSecuring=$securingCapture($securingOffer,$w);
repairAssert($wenzelSecuring['text']==='Private Wenzel requirements','Private offer securing text lost');
$sharedSecuring=$securingOffer;$sharedSecuring['id']=4;$sharedSecuring['tenant_id']=$g;$sharedSecuring['load_securing_mode']='customer';
$globalSecuring=$securingCapture($sharedSecuring,$g);
repairAssert($globalSecuring['text']==='Shared company securing text','Shared requirements unavailable to other tenant');
repairAssert(!str_contains(json_encode($globalSecuring),'Private Wenzel'),'Private offer text leaked into company requirements');
$fails(fn()=>$securingCapture($securingOffer,$g));
$pdo->exec("UPDATE customers SET load_securing_requirements='Changed shared securing text' WHERE id=1");
$nextSecuring=$securingCapture($sharedSecuring,$g);
repairAssert($nextSecuring!==$globalSecuring&&$globalSecuring['text']==='Shared company securing text','Shared input drift or immutable snapshot broken');
repairAssert($securingCapture($securingOffer,$w)===$wenzelSecuring,'Shared text replaced private offer override');
echo "Load securing MariaDB: read-only capture, shared company/private offer split, foreign context denial and captured input drift passed.\n";
