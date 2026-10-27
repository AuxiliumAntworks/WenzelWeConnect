<?php
declare(strict_types=1);
$root=realpath(__DIR__.'/../..');
if (!str_starts_with($root,'/private/tmp/') || getenv('WC_PRICE_BROWSER_ROOT')!==$root) {http_response_code(500);exit('Isolated copy required');}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$asset=realpath($root.'/public'.$path);
if ($asset && is_file($asset) && (str_starts_with($asset,$root.'/public/assets/')||str_starts_with($asset,$root.'/public/vendor/'))) {header('Content-Type: '.(str_ends_with($asset,'.js')?'application/javascript':(str_ends_with($asset,'.css')?'text/css':'application/octet-stream')));readfile($asset);return;}
require __DIR__.'/customer_transport_prices_fixture.php';
require $root.'/app/Helpers/admin.php';
$p=transportPdo();$db=trim(file_get_contents($root.'/tmp-price-db.txt'));if(!preg_match('/^wc_transport_prices_[a-f0-9]+$/D',$db))exit('Unsafe database');$p->exec('USE `'.$db.'`');
$_ENV['APP_ENV']='local';$_ENV['TENANT_LEAD_WORKFLOWS']='0';$_ENV['TENANT_WORKSPACE_UI']='0';$_ENV['TENANT_OFFER_READS']='0';
session_name('WC_TRANSPORT_PRICE_SYNTHETIC');session_start();
if (!isset($_SESSION['user_id'])) $_SESSION+=['user_id'=>1,'2fa_passed'=>true,'device_credential_id'=>1];
if (isset($_GET['reader'])) {$_SESSION['user_id']=3;$_SESSION['device_credential_id']=3;}
if (isset($_GET['editor'])) {$_SESSION['user_id']=1;$_SESSION['device_credential_id']=1;}
$controller=new App\Http\Controller\CustomerTransportPriceController();
if($path==='/system/customers/transport-price'){$controller->save();return;}
if($path==='/system/customers/transport-prices'){echo $controller->index();return;}
if($path==='/system/leads/show'){require __DIR__.'/transport_price_lead_preview.php';return;}
$id=(int)($_GET['id']??1);$offerContext=null;$customerTransportPricesUrl=$controller::url($id,null);
// The exact existing customer lead area and tab script, with synthetic surrounding customer data.
$contacts=[];$customerLeads=[];$customerLeadCount=0;$leadStatusLabels=[];$customerPresentationTemplates=[];
$source=file_get_contents($root.'/app/Views/customers/show.php');
$start=strpos($source,"if(\$offerContext!==null){ require __DIR__.'/tenant-leads.php'; } else {");
$end=strpos($source,"echo '<script id=\"w-customer-offer-filter-js-v1337\">",$start);
$tabStart=strpos($source,"echo '<script id=\"w-customer-tabs-js-v1337\">");
$tabEnd=strpos($source,"</script>';",$tabStart)+strlen("</script>';");
echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
echo '<body class="wc-design-system"><main class="uk-container w-container"><header class="wc-page-header"><div class="wc-page-header__main"><h1>Synthetischer Kundenakt</h1><a class="wc-button wc-button--secondary" href="/">Zur Übersicht</a></div></header><nav id="customerTabs"><button id="customer-tab-button-overview" data-customer-tab="overview" role="tab">Übersicht</button><button id="customer-tab-button-leads" data-customer-tab="leads" role="tab">Leads</button></nav><div data-customer-tab-panel="overview">Synthetische Vorschau</div>';
eval('use App\\Admin\\Ui; use App\\Auth\\Auth; ?><?php '.substr($source,$start,$end-$start));
eval(substr($source,$tabStart,$tabEnd-$tabStart));
echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/row-link.js"></script></body></html>';
