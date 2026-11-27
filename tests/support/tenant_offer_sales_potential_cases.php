<?php
declare(strict_types=1);

use App\Core\Database;
use App\Services\OfferSalesPotentialEditService;
use App\Services\OfferFormValidationException;
use App\Tenancy\TenantOfferSalesPotential;

$oldEnv=[];
foreach (['APP_ENV'=>'local','TENANT_OFFER_READS'=>'1','TENANT_WORKSPACE_UI'=>'1'] as $key=>$value) {
    $oldEnv[$key]=$_ENV[$key]??null; $_ENV[$key]=$value;
}
$oldSession=$_SESSION??[];
$databasePdo=(new ReflectionProperty(Database::class,'pdo'));
$oldPdo=$databasePdo->getValue();
$databasePdo->setValue(null,$pdo);
$_SESSION=['user_id'=>1];
$pdo->exec('ALTER TABLE offers ADD expected_revenue DECIMAL(15,2) NULL,
    ADD expected_revenue_period VARCHAR(10) NULL, ADD closing_probability INT NULL');
$pdo->exec('CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(100)) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE role_permissions(role_id INT,permission_id INT,PRIMARY KEY(role_id,permission_id)) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE audit_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),
    entity_type VARCHAR(40),entity_id VARCHAR(40),ip_address VARCHAR(60),user_agent VARCHAR(255),
    message VARCHAR(255),new_data TEXT,created_at DATETIME) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE change_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),
    entity_type VARCHAR(40),entity_id VARCHAR(40),table_name VARCHAR(40),record_id VARCHAR(40),
    changed_fields TEXT,created_at DATETIME) ENGINE=InnoDB');
$pdo->exec("INSERT INTO permissions VALUES(1,'offers.view'),(2,'offers.edit'),(3,'offers.sales_potential')");
$pdo->exec("INSERT INTO roles VALUES(91,'offer_sales_potential','Sales potential')");
$pdo->exec('INSERT INTO role_permissions VALUES(91,1),(91,2),(91,3)');
$pdo->exec('INSERT INTO user_roles VALUES(1,91)');
// Decision A2 (26.11.2026): tenant rights "Umsatzpotenzial ansehen/bearbeiten" decide, not the global permission.
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES ($w,1,'offers','action.offers.sales_potential.view',1),($w,1,'offers','action.offers.sales_potential.edit',1)");
$state=static fn():string=>serialize([
    $pdo->query('SELECT id,expected_revenue,expected_revenue_period,closing_probability,status,sent_at,approval_status FROM offers ORDER BY id')->fetchAll(),
    $pdo->query('SELECT user_id,event_type,entity_type,entity_id,new_data FROM audit_logs ORDER BY id')->fetchAll(),
    $pdo->query('SELECT user_id,event_type,entity_type,entity_id,changed_fields FROM change_logs ORDER BY id')->fetchAll(),
]);
$reject=static function(callable $run,string $expected=DomainException::class)use($state):void {
    $before=$state();
    try { $run(); throw new LogicException('Expected sales-potential denial'); }
    catch (Throwable $error) {
        repairAssert($error instanceof $expected, 'Unexpected sales-potential denial '.get_class($error).': '.$error->getMessage());
    }
    repairAssert($before===$state(), 'Denied sales-potential action changed data or audit');
};
try {
    $service=new TenantOfferSalesPotential($pdo);
    $post=['offer_sales_potential_present'=>'1','expected_revenue'=>'25.000,50',
        'expected_revenue_period'=>'month','closing_probability'=>'75'];
    $offer=$service->offer(1,$w,1);
    repairAssert((int)$offer['id']===1 && TenantOfferSalesPotential::formData($offer)['ready'],
        'Original sales-potential form did not load in the current tenant');
    $pdo->exec("UPDATE offers SET status='accepted',sent_at=NOW(),approval_status='approved' WHERE id=1");
    $service->save(1,$w,1,$post,'127.0.0.1','Synthetic test');
    $saved=$pdo->query('SELECT expected_revenue,expected_revenue_period,closing_probability,status,approval_status FROM offers WHERE id=1')->fetch();
    repairAssert($saved['expected_revenue']==='25000.50' && $saved['expected_revenue_period']==='month'
        && (int)$saved['closing_probability']===75 && $saved['status']==='accepted'
        && $saved['approval_status']==='approved', 'Accepted/locked offer changed or sales estimate failed');
    $audit=$pdo->query('SELECT * FROM audit_logs WHERE entity_id=1')->fetch();
    repairAssert($audit['event_type']==='offer.sales_potential.saved' && (int)$audit['user_id']===1
        && json_decode($audit['new_data'],true)['tenant_id']===$w,'Sales-potential event missing');
    $change=$pdo->query('SELECT * FROM change_logs WHERE entity_id=1')->fetch();
    repairAssert($change['event_type']==='offer.sales_potential.saved'
        && json_decode($change['changed_fields'],true)===['expected_revenue','expected_revenue_period','closing_probability'],
        'Atomic field-level change event missing');
    $_ENV['TENANT_OFFER_READS']='0';
    (new OfferSalesPotentialEditService())->save($pdo,2,$post);
    $_ENV['TENANT_OFFER_READS']='1';
    $legacy=$pdo->query('SELECT expected_revenue,expected_revenue_period,closing_probability FROM offers WHERE id=2')->fetch();
    repairAssert(array_intersect_key($saved,$legacy)===$legacy,'Existing validation/result differs from delivered service');
    $reject(fn()=>$service->save(1,$w,1,['offer_sales_potential_present'=>'1','expected_revenue'=>'invalid']),OfferFormValidationException::class);
    $reject(fn()=>$service->save(1,$w,1,['expected_revenue'=>'40']),OfferFormValidationException::class);
    foreach ([3,4,5,6] as $id) $reject(fn()=>$service->save(1,$w,$id,$post));
    $reject(fn()=>$service->save(1,$g,1,$post));
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.edit',0)");
    $reject(fn()=>$service->save(1,$w,1,$post));
    $pdo->exec('DELETE FROM tenant_user_action_overrides');
    $service->offer(1,$w,1);
    // Global permission alone no longer suffices; without it the tenant right still decides (decision A2).
    $pdo->exec("DELETE FROM tenant_role_action_permissions WHERE tenant_id=$w AND action_code='action.offers.sales_potential.edit'");
    $reject(fn()=>$service->save(1,$w,1,$post));
    repairAssert(TenantOfferSalesPotential::rights($pdo,1,$w)===['view'=>true,'edit'=>false],'Tenant sales potential rights not resolved per action');
    $pdo->exec("INSERT INTO tenant_role_action_permissions VALUES ($w,1,'offers','action.offers.sales_potential.edit',1)");
    $pdo->exec('DELETE FROM role_permissions WHERE role_id=91 AND permission_id=3');
    $service->save(1,$w,1,$post);
    $pdo->exec('INSERT INTO role_permissions VALUES(91,3)');
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.sales_potential.edit',0)");
    $reject(fn()=>$service->save(1,$w,1,$post));
    $pdo->exec('DELETE FROM tenant_user_action_overrides');
    repairAssert(TenantOfferSalesPotential::rights($pdo,1,$g)===['view'=>false,'edit'=>false],'Sales potential rights leaked to another tenant');
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
    $reject(fn()=>$service->save(1,$w,1,$post));
    $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");
    $reject(fn()=>$service->save(1,$w,1,$post));
    $pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $pdo->exec("CREATE TRIGGER sales_potential_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    $reject(fn()=>$service->save(1,$w,1,[...$post,'expected_revenue'=>'99.000,00']),PDOException::class);
    $pdo->exec('DROP TRIGGER sales_potential_audit_failure');
    $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin')");
    $pdo->exec('INSERT INTO user_roles VALUES(3,90)');
    $_SESSION['user_id']=3;
    $service->save(3,$w,3,$post);
    repairAssert($pdo->query('SELECT expected_revenue FROM offers WHERE id=3')->fetchColumn()==='25000.50',
        'Active Sysadmin without tenant membership could not save the estimate');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3');
    $reject(fn()=>$service->save(3,$w,3,$post));
    repairAssert(!$pdo->inTransaction(),'Sales-potential service left a transaction open');
    echo "Offer sales potential: delivered values, accepted offer, tenant sales potential rights (A2), tenant/object rights, Sysadmin and atomic audit passed.\n";
} finally {
    $_SESSION=$oldSession;
    $databasePdo->setValue(null,$oldPdo);
    foreach($oldEnv as $key=>$value){if($value===null)unset($_ENV[$key]);else $_ENV[$key]=$value;}
    $pdo->exec('DROP TABLE change_logs,audit_logs,role_permissions,permissions');
    $pdo->exec('DELETE FROM user_roles WHERE role_id IN (90,91)');
    $pdo->exec('DELETE FROM roles WHERE id IN (90,91)');
    $pdo->exec('ALTER TABLE offers DROP COLUMN expected_revenue,DROP COLUMN expected_revenue_period,DROP COLUMN closing_probability');
    $pdo->exec("UPDATE offers SET status='draft',sent_at=NULL,approval_status=NULL WHERE id=1");
}
