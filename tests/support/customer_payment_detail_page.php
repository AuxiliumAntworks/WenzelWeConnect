<?php
declare(strict_types=1);
// Render the actual, unchanged surrounding finance panel with synthetic tenant data.
$c=['id'=>42,'name'=>'Synthetischer Zahlungskunde','uid_number'=>'','payment_terms_days'=>$store->read($ctx['tenant'],42)['payment_terms_days'],'invoice_cycle'=>$store->read($ctx['tenant'],42)['invoice_cycle']];
$id=42;$paymentContext=$ctx;$paymentDiscountTiers=$store->read($ctx['tenant'],42)['tiers'];
$customerUidDisplay='Keine UID – Kleinunternehmer';$customerBmdDebitorNumber='000123';
$customerCompanyRegisterNumber=$customerOpenFirmenbuchUrl=$customerZvrNumber=$customerFinancialDataText='';
$customerZvrSearchUrl='https://example.test/register';$vatChecks=[];
$path=dirname(__DIR__,2).'/app/Views/customers/show.php';$source=file_get_contents($path);
$start=strpos($source,'$customerPaymentNetDays =');$end=strpos($source,'echo \'<script id="wenzel-vies-show-check-v548">',$start);
if($start===false||$end===false)throw new RuntimeException('Finance panel boundaries changed; update fixture.');
$source=substr($source,$start,$end-$start);
$source=str_replace("__DIR__.'/payment-tenant-tabs.php'",var_export(dirname($path).'/payment-tenant-tabs.php',true),$source);
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/tenant-toolbar.css'] as $asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
echo '</head><body class="wc-design-system"><main class="uk-container w-container">';
eval($source);
echo '</main><script>document.getElementById("customer-tab-panel-financial").hidden=false;</script><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/tenant-toolbar.js"></script></body></html>';
