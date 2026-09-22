<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
function userSignatureAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE TABLE users(id INT,name TEXT,status TEXT,wenzel_contact_id INT,signature_text TEXT);
 CREATE TABLE app_tenants(id INT,access_enabled INT);
 CREATE TABLE user_tenant_memberships(user_id INT,tenant_id INT,status TEXT);
 CREATE TABLE tenant_internal_contacts(tenant_id INT,contact_id INT);
 INSERT INTO app_tenants VALUES(1,1),(2,1);
 INSERT INTO tenant_internal_contacts VALUES(1,17),(1,18),(2,17);
 INSERT INTO users VALUES(1,'B','active',17,'User B'),(2,'A','active',17,'User A'),(3,'Foreign','active',18,'Foreign text'),(4,'Locked','locked',17,'Locked text');
 INSERT INTO user_tenant_memberships VALUES(1,1,'active'),(2,1,'active'),(3,2,'active'),(4,1,'active');");
$service=new App\Tenancy\TenantOfferPdfUserSignatures($pdo);
try{$service->capture(1,[17]);throw new RuntimeException('Capture outside transaction accepted');}catch(LogicException){}
$capture=static function()use($pdo,$service){$pdo->beginTransaction();try{return $service->capture(1,[17,18]);}finally{$pdo->rollBack();}};
$first=$capture();userSignatureAssert($first[17]['text']==='User A'&&$first[18]===null,'Selection crossed tenant or ordering changed');
$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=2");
userSignatureAssert($capture()[17]['text']==='User B','Disabled membership used');
$pdo->exec("UPDATE users SET status='disabled' WHERE id=1");userSignatureAssert($capture()[17]===null,'Disabled user used');
$pdo->exec("UPDATE users SET status='active' WHERE id=1; UPDATE app_tenants SET access_enabled=0 WHERE id=1");
userSignatureAssert($capture()[17]===null,'Disabled tenant used');
$pdo->exec("UPDATE app_tenants SET access_enabled=1 WHERE id=1;DELETE FROM tenant_internal_contacts WHERE tenant_id=1 AND contact_id=17");
userSignatureAssert($capture()[17]===null,'Revoked contact used');
userSignatureAssert($first[17]['text']==='User A','Captured text mutated');
echo "Linked user signature capture: active membership, account, tenant/contact scope, ordering, transaction and immutable stand passed.\n";
