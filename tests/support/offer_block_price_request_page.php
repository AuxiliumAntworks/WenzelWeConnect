<?php
declare(strict_types=1);
$argv[1]='price';
ob_start();require __DIR__.'/mail_offer_page.php';ob_end_clean();
$blockPrefill=App\Services\OfferBlockPriceRequestService::prefill(
    ['id'=>4850,'offer_id'=>331,'customer_id'=>1,'customer_contact_id'=>2],
    ['spot_service_date_from'=>'2026-10-02','spot_transit_time'=>'24h','spot_service_description'=>'Bausteintransport',
     'spot_rows'=>[['spot_type'=>'ltl','quantity'=>'2','loading_unit_code'=>'EUR','weight_kg'=>'500','price'=>'200',
        'sender_stops'=>[['country'=>'AT','zip'=>'8401']], 'recipient_stops'=>[['country'=>'DE','zip'=>'80331']]]]]
);
$mailPrefill=$blockPrefill;
ob_start();require __DIR__.'/../../app/Views/offers/price-request-create.php';$html=ob_get_clean();
echo str_replace('</head>','<link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js"></script></head>',$html);
