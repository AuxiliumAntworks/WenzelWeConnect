<?php
declare(strict_types=1);
if (!str_starts_with(realpath(__DIR__.'/../..'),'/private/tmp/') || getenv('WC_TRANSPORT_BROWSER_ROOT')!==realpath(__DIR__.'/../..')) {http_response_code(500);exit('Isolated synthetic copy required');}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$asset=realpath(__DIR__.'/../../public'.$path);$public=realpath(__DIR__.'/../../public');
if ($asset && is_file($asset) && str_starts_with($asset,$public.'/')) {header('Content-Type: '.(str_ends_with($asset,'.js')?'application/javascript':(str_ends_with($asset,'.css')?'text/css':'application/octet-stream')));readfile($asset);return;}
if($path==='/asset/portal-logo'){header('Content-Type: image/svg+xml');readfile(__DIR__.'/../../tools/local-test/logo.svg');return;}
require __DIR__.'/transport_order_fixture.php';
$db=getenv('WC_TRANSPORT_BROWSER_DB');if(!preg_match('/^wc_transport_browser_[a-f0-9]+$/D',$db))throw new RuntimeException('Unsafe DB');
$pdo=transportPdo();$pdo->exec('USE `'.$db.'`');
session_start();
if ($path==='/fixture/detail') {
    $lead=(int)$pdo->query('SELECT lead_id FROM public_lead_requests ORDER BY id DESC LIMIT 1')->fetchColumn();
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><body class="wc-design-system"><main class="uk-container uk-margin-top">'.App\Services\TransportOrderDetailRenderer::render($pdo,$lead).'</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';return;
}
$controller=new App\Http\Controller\TransportOrderController();
if ($path==='/fixture/disabled') {$_ENV['TRANSPORT_DOCUMENT_ORDERS_ENABLED']='0';$controller->form();return;}
if ($path==='/transportauftrag') {$controller->form();return;}
foreach(['upload','remove','submit','document'] as $action) if($path==='/transportauftrag/'.$action){$controller->$action();return;}
$access=App\Services\TransportOrderAccess::resolve($pdo,'WZL-AAAA-BBBB-CCCC-DDDD');
if (!isset($_SESSION['fixture_form']))$_SESSION['fixture_form']=App\Services\TransportOrderDraft::create($_SESSION,$access);
$form=$_SESSION['fixture_form'];$draft=App\Services\TransportOrderDraft::get($_SESSION,$form);
$vars=['bookingLinks'=>App\Services\CustomerTimeSlotBookingLinks::forCustomer($pdo,(int)$access['customer_id']),'form'=>$form,'draft'=>$draft,'access'=>$access,'countries'=>['AT'=>'Österreich','DE'=>'Deutschland','IT'=>'Italien'],'logoUrl'=>'/asset/portal-logo','requestLogoHeight'=>88,'requestLogoHeightMobile'=>58,'requestFont'=>'Montserrat','requestPrimary'=>'#82BC21','requestDark'=>'#111429','requestLight'=>'#F5F5F5','requestText'=>'#000000'];
echo (new App\Views\ViewRenderer())->render('transport-orders/form',$vars);
