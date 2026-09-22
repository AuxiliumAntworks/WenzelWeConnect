<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
use App\Services\LeadSalesPotentialService as Sales;
if(($argv[1]??'')==='normalize'){
    parse_str(stream_get_contents(STDIN),$post);echo json_encode(Sales::normalize($post),JSON_THROW_ON_ERROR);exit;
}
$data=isset($argv[1])?json_decode($argv[1],true):['expected_revenue'=>'','expected_revenue_period'=>'year','offer_types'=>[]];
$salesPotential=['is_sales_opportunity'=>$data['is_sales_opportunity']??0,'closing_probability'=>$data['closing_probability']??null,'ready'=>true,'amount'=>(string)($data['expected_revenue']??''),'period'=>$data['expected_revenue_period'],'types'=>$data['offer_types']];
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main class="uk-container"><form method="post" action="/save">';
require __DIR__.'/../../app/Views/leads/sales-potential-fields.php';
echo '<button type="submit">Speichern</button></form>';
require __DIR__.'/../../app/Views/leads/sales-potential-summary.php';
echo '</main></body></html>';
