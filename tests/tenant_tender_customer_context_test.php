<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth { public static function user(): array { return ['id'=>1]; } }
}
namespace {
    spl_autoload_register(static function(string $class): void {
        if (str_starts_with($class, 'App\\')) require dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
    });
    function contextAssert(bool $condition, string $message): void {
        if (!$condition) throw new RuntimeException($message);
    }
    function contextDenied(callable $action): void {
        try { $action(); } catch (RuntimeException $error) {
            contextAssert($error->getCode() === 403, 'Unexpected context error: '.$error->getMessage());
            return;
        }
        throw new RuntimeException('Invalid workspace was accepted');
    }
    $_ENV['APP_ENV']='production';
    $_ENV['TENANT_OFFER_READS']='0';
    $_ENV['TENANT_TENDER_WORKFLOWS']='1';
    $_ENV['TENANT_WORKSPACE_UI']='1';
    unset($_SERVER['HTTP_HOST']); // Synthetic CLI context; no production connection.
    $_GET=[]; $_SESSION=[];
    $pdo=new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,status TEXT); INSERT INTO users VALUES(1,'active')");
    $pdo->exec("CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT,name TEXT,access_enabled INTEGER); INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel',1),(2,'other','Other',1)");
    $pdo->exec("CREATE TABLE user_tenant_memberships(user_id INTEGER,tenant_id INTEGER,status TEXT); INSERT INTO user_tenant_memberships VALUES(1,1,'active')");
    $pdo->exec('CREATE TABLE tenant_workspace_releases(tenant_id INTEGER,is_ready INTEGER); INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1)');
    $pdo->exec('CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT,parent_customer_id INTEGER,main_customer_number TEXT,city TEXT,country_code TEXT,status TEXT,payment_terms_days INTEGER)');
    $pdo->exec("INSERT INTO customers VALUES(888,'Testfirma',NULL,'K00888','Wien','AT','active',30)");
    $pdo->exec('CREATE TABLE customer_payment_discount_tiers(id INTEGER,customer_id INTEGER,sort_order INTEGER,days INTEGER,discount_percent NUMERIC); INSERT INTO customer_payment_discount_tiers VALUES(1,888,10,10,2)');
    // Deliberately no customer_tenant_relations or customer_tenant_discount_tiers:
    // tender activation does not install the separate customer/offer pilot schema.
    $search=new App\Services\CustomerLiveSearchService();
    contextAssert($search->search($pdo,'K00888')[0]['id']===888, 'Tender rollout broke legacy customer search');
    contextAssert($search->selected($pdo,888)['name']==='Testfirma', 'Selected customer unavailable');
    contextAssert(App\Services\CustomerHierarchyService::find($pdo,888)['status']==='active', 'Customer detail switched to tenant overlay');
    contextAssert(App\Services\CustomerPaymentTermsService::discountTiers($pdo,888)===[['days'=>10,'discount_percent'=>2.0]], 'Legacy payment terms changed');
    contextAssert(App\Tenancy\TenantCustomerRelation::context($pdo)===null, 'Tender switch activated customer pilot');

    $context=App\Tenancy\TenantCustomerRelation::tenderContext($pdo);
    contextAssert($context['tenant']===1 && $context['actor']===1 && $context['workspace']!=='', 'Tender context unavailable with production flag');
    $_GET=['tenant'=>2];
    contextDenied(fn()=>App\Tenancy\TenantCustomerRelation::tenderContext($pdo));
    $_GET=[];
    $pdo->exec("UPDATE user_tenant_memberships SET status='inactive'");
    contextDenied(fn()=>App\Tenancy\TenantCustomerRelation::tenderContext($pdo));
    $pdo->exec("UPDATE user_tenant_memberships SET status='active'");
    $_SESSION=[];
    $pdo->exec('UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=1');
    contextDenied(fn()=>App\Tenancy\TenantCustomerRelation::tenderContext($pdo));
    $pdo->exec('UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=1');
    $_SESSION=[];
    $_ENV['TENANT_TENDER_WORKFLOWS']='0';
    contextDenied(fn()=>App\Tenancy\TenantCustomerRelation::tenderContext($pdo));
    $_ENV['APP_ENV']='local'; $_ENV['TENANT_OFFER_READS']='1';
    $pilot=App\Tenancy\TenantCustomerRelation::context($pdo);
    contextAssert($pilot['tenant']===1, 'Offer pilot lost its original context');
    contextAssert(App\Tenancy\TenantCustomerRelation::context($pdo,1,$pilot['workspace'])['tenant']===1, 'Signed offer context changed');
    try {
        App\Tenancy\TenantCustomerRelation::context($pdo,1,'stale');
        throw new LogicException('Stale workspace accepted');
    } catch (App\Tenancy\PermissionConflict) {}
    // All tender entry points must opt into the tender context explicitly.
    $controllers=glob(dirname(__DIR__).'/app/Http/Controller/TenantTender*Controller.php');
    $count=0;
    foreach ($controllers as $file) {
        $source=file_get_contents($file);
        contextAssert(!str_contains($source,'TenantCustomerRelation::context('), basename($file).' still uses the customer pilot context');
        $count+=substr_count($source,'TenantCustomerRelation::tenderContext(');
    }
    contextAssert($count===12, 'Expected all twelve tender context entry points');
    echo "Tender/customer context separation: production search/detail/payment terms, workspace boundaries, revocation and signed offer pilot passed.\n";
}
