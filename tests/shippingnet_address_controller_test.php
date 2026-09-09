<?php
declare(strict_types=1);
require __DIR__.'/support/shippingnet_address_bootstrap.php';
function require_login():void {}
function current_user_is_superadmin():bool { return true; }
function page_start(string $title,string $subtitle=''):void { echo '<main><h1>'.e($title).'</h1>'; }
function page_end():void { echo '</main>'; }
$_SESSION['_csrf']='fixture-csrf';$_SERVER['REQUEST_METHOD']='GET';$_GET=[];
$pdo=shippingnetAddressFixture();(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$root=sys_get_temp_dir().'/sn-controller-'.bin2hex(random_bytes(5));mkdir($root,0700);
$_ENV['SHIPPINGNET_COMPANIES_DIR']=$root;$_ENV['SHIPPINGNET_COMPANIES_QUEUE_DIR']=$root.'/queue';
try {
    // A malformed incoming CSV must never be parsed while opening the settings page.
    file_put_contents($root.'/broken.csv','invalid;header');
    $controller=new App\Http\Controller\ShippingnetAddressController();
    $html=$controller->index();mailCheck(str_contains($html,'broken.csv'),'Initial page lists input without processing');
    mailCheck(!is_dir($root.'/queue'),'GET does not create queue jobs');
    mailSame(0,(int)$pdo->query('SELECT COUNT(*) FROM shippingnet_address_runs')->fetchColumn(),'GET does not import');
    // Missing migration used to escape the page; now operators receive a reference and a usable page.
    $pdo->exec('DROP TABLE shippingnet_address_runs');
    $html=$controller->index();mailCheck(str_contains($html,'Referenz: SNADDR-'),'Settings database failure is contained and referenced');
    mailCheck(str_contains($html,'Shipping.net'),'Failure keeps administrative page renderable');
    echo "shippingnet address controller tests passed\n";
} finally { unlink($root.'/broken.csv');rmdir($root); }
