<?php
declare(strict_types=1);
// Paket B-II-b Kundenansichten, Teilpaket 1 Angebote (decisions E1, E2, A1, A2 – 26.11.2026). Runs inside the
// synthetic tenant offer workflow fixture ($pdo, $w, $g); isolated MariaDB only.

use App\Core\Database;
use App\Services\OfferListRowService;
use App\Tenancy\{OfferObjectPermission,OfferReadFilter,TenantOfferListActions,TenantOfferSalesPotential,TenantOfferSalesPotentialAdministration};

$oldEnv=[];
foreach (['APP_ENV'=>'local','TENANT_OFFER_READS'=>'1','TENANT_WORKSPACE_UI'=>'1'] as $key=>$value) { $oldEnv[$key]=$_ENV[$key]??null; $_ENV[$key]=$value; }
$oldSession=$_SESSION??[];
$databasePdo=new ReflectionProperty(Database::class,'pdo');$oldPdo=$databasePdo->getValue();$databasePdo->setValue(null,$pdo);
$_SESSION=['user_id'=>1];
try {
    $pdo->exec('ALTER TABLE offers ADD expected_revenue DECIMAL(15,2) NULL, ADD expected_revenue_period VARCHAR(10) NULL, ADD closing_probability INT NULL');
    $pdo->exec('UPDATE offers SET expected_revenue=1000, expected_revenue_period=\'year\', closing_probability=50');

    // A2: migration 557 adds the start values only for admin/sales_external, keeps existing decisions, repeatable.
    $pdo->exec("UPDATE tenant_roles SET code='admin' WHERE id=3");
    $pdo->exec("INSERT INTO tenant_role_action_permissions VALUES ($w,1,'offers','action.offers.sales_potential.view',0)");
    $migration=(string)file_get_contents(dirname(__DIR__,2).'/_database/migrations/557_tenant_sales_potential_rights.sql');
    foreach (App\Database\MigrationRunner::splitStatements($migration) as $sql) $pdo->exec($sql);
    $grants=static fn():array=>$pdo->query("SELECT CONCAT(tenant_id,':',role_id,':',action_code,'=',is_allowed) FROM tenant_role_action_permissions WHERE action_code LIKE 'action.offers.sales\\_potential.%' ORDER BY tenant_id,role_id,action_code")->fetchAll(PDO::FETCH_COLUMN);
    $expected=["$w:1:action.offers.sales_potential.edit=1","$w:1:action.offers.sales_potential.view=0","$g:3:action.offers.sales_potential.edit=1","$g:3:action.offers.sales_potential.view=1"];
    repairAssert($grants()===$expected,'Migration 557 start values: '.json_encode($grants()));
    foreach (App\Database\MigrationRunner::splitStatements($migration) as $sql) $pdo->exec($sql);
    repairAssert($grants()===$expected,'Migration 557 not repeatable');
    repairAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_role_action_permissions WHERE tenant_id=$w AND role_id=2 AND action_code LIKE 'action.offers.sales\\_potential.%'")->fetchColumn()===0,'Other role codes must not get the start value');
    repairAssert(TenantOfferSalesPotential::rights($pdo,1,$w)===['view'=>false,'edit'=>true],'Existing denial kept, edit granted');
    $pdo->exec("UPDATE tenant_role_action_permissions SET is_allowed=1 WHERE tenant_id=$w AND role_id=1 AND action_code='action.offers.sales_potential.view'");

    // E2: row actions per action and object scope, identical to the object permission of each offer; no foreign tenant.
    $ids=[1,2,3,4,5];
    $actions=new TenantOfferListActions($pdo);
    $checkActions=static function(int $actor,string $why)use($actions,$pdo,$w,$ids):void {
        $permitted=$actions->permitted($actor,$w,$ids);
        $object=new OfferObjectPermission($pdo);
        foreach (TenantOfferListActions::ACTIONS as $key=>$action) foreach ($ids as $id) {
            repairAssert(isset($permitted[$key][$id])===$object->permits($actor,$w,$id,'action.offers.'.$action),$why.": $key/$id differs from object permission");
        }
    };
    $checkActions(1,'Member');
    $permitted=$actions->permitted(1,$w,$ids);
    repairAssert(array_keys($permitted['pdf'])===[1,2] && !isset($permitted['pdf'][4]),'PDF action must follow own scope and tenant: '.json_encode($permitted));
    repairAssert($permitted['approval']===[],'Approval without right must stay hidden');
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.pdf.open',0)");
    repairAssert($actions->permitted(1,$w,$ids)['pdf']===[],'Personal denial must hide the PDF action');
    $pdo->exec('DELETE FROM tenant_user_action_overrides');
    $pdo->exec("INSERT IGNORE INTO roles VALUES(90,'sysadmin','Sysadmin')");$pdo->exec('INSERT IGNORE INTO user_roles VALUES(3,90)');
    $checkActions(3,'Sysadmin');
    repairAssert(array_keys($actions->permitted(3,$w,$ids)['edit'])===[1,2,3],'Sysadmin sees all actions of the tenant, never foreign/unassigned offers');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3 AND role_id=90');

    // E2/A2: shared row preparation in the tenant path.
    $rows=$pdo->query('SELECT '.OfferListRowService::tenantColumns($pdo).' FROM offers o WHERE o.id IN (1,2) ORDER BY o.id')->fetchAll(PDO::FETCH_ASSOC);
    repairAssert(!array_key_exists('tenant_id',$rows[0]) && array_key_exists('expected_revenue',$rows[0]),'Bounded tenant projection');
    $prepared=(new OfferListRowService())->prepare($pdo,$rows,$w);
    repairAssert($prepared['canViewOfferSalesPotential']===true && (string)$prepared['offers'][0]['expected_revenue']==='1000.00','Sales potential visible with tenant right');
    repairAssert($prepared['offers'][0]['list_actions']===['pdf'=>true,'edit'=>true,'approval'=>false],'Row action flags: '.json_encode($prepared['offers'][0]['list_actions']));
    $pdo->exec("UPDATE tenant_role_action_permissions SET is_allowed=0 WHERE tenant_id=$w AND role_id=1 AND action_code='action.offers.sales_potential.view'");
    $prepared=(new OfferListRowService())->prepare($pdo,$rows,$w);
    repairAssert($prepared['canViewOfferSalesPotential']===false && !array_key_exists('expected_revenue',$prepared['offers'][0]),'Sales potential removed without tenant right');
    $pdo->exec("UPDATE tenant_role_action_permissions SET is_allowed=1 WHERE tenant_id=$w AND role_id=1 AND action_code='action.offers.sales_potential.view'");

    // A1: customer offer analysis counts only offers of the working tenant within the read rights.
    $load=new ReflectionMethod(App\Services\CustomerOfferAnalysisService::class,'loadOffers');
    $analysis=new App\Services\CustomerOfferAnalysisService();
    $scoped=array_map('intval',array_column($load->invoke($analysis,$pdo,1,OfferReadFilter::forUser(1,$w)),'id'));
    repairAssert($scoped===[1,2],'Tenant analysis must follow tenant and read scope: '.json_encode($scoped));
    // Separate correction (user decision 26.11.2026): the previous path shows/counts only offers of the legacy owner.
    // The workflow fixture keeps an older tenant/customer key; live, offers of further tenants exist for shared customers.
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    $pdo->exec("INSERT INTO offers (id,customer_id,offer_number,title,status,hidden_at,tenant_id) VALUES (90,1,'FOREIGN-SAME-CUSTOMER','Foreign tenant, same customer','sent',NULL,$g)");
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    $legacyOwner=App\Tenancy\TenantLegacyOwner::id($pdo);
    repairAssert($legacyOwner===$w,'Fixture legacy owner');
    $legacy=array_map('intval',array_column($load->invoke($analysis,$pdo,1,null),'id'));
    repairAssert($legacy===[1,2,3],'Previous analysis path must count only legacy owner offers: '.json_encode($legacy));
    $pdo->exec('CREATE TABLE IF NOT EXISTS permissions(id INT PRIMARY KEY,code VARCHAR(100)) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE IF NOT EXISTS role_permissions(role_id INT,permission_id INT,PRIMARY KEY(role_id,permission_id)) ENGINE=InnoDB');
    $sections=new App\Services\CustomerDetailSections($pdo,null);
    $legacyTab=$sections->offers(1,[],[]);
    repairAssert($legacyTab['customerOfferCount']===3 && !in_array(90,array_map('intval',array_column($legacyTab['customerOffers'],'id')),true),'Previous customer offer tab must not show offers of other tenants: '.json_encode(array_column($legacyTab['customerOffers'],'id')));
    $pdo->exec('DELETE FROM offers WHERE id=90');
    // Same correction for tenders (user decision 26.11.2026): only tenders of the legacy owner in the previous path.
    if (!\App\Core\DatabaseSchema::tableExists($pdo,'tenders')) {
        $pdo->exec('CREATE TABLE tenders(id INT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NULL,customer_id INT UNSIGNED,title VARCHAR(100),status_code VARCHAR(40),priority_code VARCHAR(40) NULL,owner_user_id INT UNSIGNED NULL,processor_contact_id INT UNSIGNED NULL,submission_deadline DATETIME NULL,created_at DATETIME NULL,updated_at DATETIME NULL)');
    }
    $pdo->exec('ALTER TABLE wenzel_contacts ADD COLUMN IF NOT EXISTS name VARCHAR(190) NULL');
    \App\Core\DatabaseSchema::forget($pdo);
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    $pdo->exec("INSERT INTO tenders(id,tenant_id,customer_id,title,status_code) VALUES(501,$w,1,'Own tender','open'),(502,$g,1,'Foreign tender','open'),(503,NULL,1,'Unassigned legacy tender','open')");
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    $legacyTenders=$sections->tenders(1,[],['tenders.view'=>true]);
    $tenderIds=array_map('intval',array_column($legacyTenders['customerTenders'],'id'));sort($tenderIds);
    repairAssert($legacyTenders['customerTenderCount']===2 && $tenderIds===[501,503],'Previous customer tender tab must not show tenders of other tenants: '.json_encode($tenderIds));
    // Teilpaket 2 (26.11.2026): tenant tender rows with the previous row data (priority, responsible person) and order.
    $pdo->exec("UPDATE wenzel_contacts SET name='Synthetic processor' WHERE id=11");
    $pdo->exec("UPDATE tenders SET priority_code='high',processor_contact_id=11,submission_deadline='2026-12-01 10:00:00' WHERE id=501");
    $pdo->exec("INSERT INTO tenders(id,tenant_id,customer_id,title,status_code,priority_code,owner_user_id,submission_deadline) VALUES(504,$w,1,'Own tender later','open','normal',1,'2026-12-20 10:00:00')");
    $pdo->exec("INSERT IGNORE INTO tenant_role_permissions VALUES ($w,2,'tenders',3)");
    $tenantTenders=(new App\Tenancy\TenantCustomerTenders($pdo))->page(1,$w,1);
    $rows=array_column($tenantTenders['rows'],null,'id');
    repairAssert(array_map('intval',array_keys($rows))===[504,501],'Tenant tender rows: own tenant only, ordered by deadline: '.json_encode(array_keys($rows)));
    repairAssert($rows[501]['priority_code']==='high' && $rows[501]['processor_name']==='Synthetic processor' && $rows[504]['owner_name']!==null,'Tenant tender rows carry priority and responsible person');
    repairAssert((new App\Tenancy\TenantTenderWorkspace($pdo))->allowed(1,$w,3) && !(new App\Tenancy\TenantTenderWorkspace($pdo))->allowed(1,$g,3),'Tender write level per tenant');
    $pdo->exec('DELETE FROM tenders WHERE id IN (501,502,503,504)');

    // A2 administration: load and save by Sysadmin with own audit, foreign role rejected.
    $pdo->exec("INSERT IGNORE INTO roles VALUES(90,'sysadmin','Sysadmin')");$pdo->exec('INSERT IGNORE INTO user_roles VALUES(3,90)');
    $admin=new TenantOfferSalesPotentialAdministration($pdo);
    repairAssert($admin->available(),'Sales potential audit table installed by migration 557');
    $panel=$admin->load(3,$w,'role',2);
    repairAssert($panel['decisions']===['sales_potential.view'=>'inherit','sales_potential.edit'=>'inherit'],'Administration panel decisions');
    $admin->save(3,$w,'role',2,$panel['version'],['sales_potential.view'=>'allow','sales_potential.edit'=>'deny']);
    repairAssert($admin->load(3,$w,'role',2)['decisions']===['sales_potential.view'=>'allow','sales_potential.edit'=>'deny'],'Administration save');
    repairAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_sales_potential_action_permission_audit WHERE tenant_id=$w AND subject_id=2")->fetchColumn()===1,'Administration audit');
    try { $admin->save(3,$w,'role',3,$panel['version'],['sales_potential.view'=>'allow','sales_potential.edit'=>'allow']); repairAssert(false,'Foreign role accepted'); }
    catch (DomainException|App\Tenancy\PermissionConflict) {}
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3 AND role_id=90');
    echo "Customer offer views: migration 557 start values (repeatable, existing kept), row actions = object permission (member/denial/Sysadmin/foreign), bounded projection, tenant sales potential column, tenant-filtered analysis, legacy customer offers and tenders limited to the legacy owner, tenant tender rows (priority, responsible, order) and rights administration passed.\n";
} finally {
    foreach ($oldEnv as $key=>$value) { if ($value===null) unset($_ENV[$key]); else $_ENV[$key]=$value; }
    $_SESSION=$oldSession;$databasePdo->setValue(null,$oldPdo);
}
