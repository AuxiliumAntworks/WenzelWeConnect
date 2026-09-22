<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
use App\Services\OfferSalesPotentialService as Sales;
if (($argv[1] ?? '') === 'normalize') {
    parse_str(stream_get_contents(STDIN), $post);
    echo json_encode(Sales::normalize($post), JSON_THROW_ON_ERROR); exit;
}
$o = isset($argv[1]) ? json_decode($argv[1], true) : ['expected_revenue'=>null,'expected_revenue_period'=>'year','closing_probability'=>null];
$canViewOfferSalesPotential = true;
$offerSalesPotential = ['ready'=>true,'amount'=>(string)($o['expected_revenue'] ?? ''),'period'=>$o['expected_revenue_period'],'closing_probability'=>$o['closing_probability']];
echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><body><main style="max-width:1100px;margin:auto;padding:16px"><form action="/save" method="post" class="w-form-panel">';
require __DIR__.'/../../app/Views/offers/sales-potential-fields.php';
echo '<button type="submit">Speichern</button></form>';
require __DIR__.'/../../app/Views/offers/sales-potential-summary.php';
echo '</main></body></html>';
