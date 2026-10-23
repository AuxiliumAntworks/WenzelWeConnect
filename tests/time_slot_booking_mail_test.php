<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';require __DIR__.'/../app/Helpers/helpers.php';
use App\Services\{CustomerTimeSlotBookingLinks as Links,PublicRequestMailService};
$link=Links::normalize([['label'=>'Lager <Graz>','url'=>'https://example.test/graz?a=1&b=2']])[0];
$html=PublicRequestMailService::customerSummaryHtml(['transport_order_summary'=>'Drei Teilaufträge','booking_link'=>$link]);
if(!str_contains($html,'background:#82BC21')||!str_contains($html,'href="https://example.test/graz?a=1&amp;b=2"')||!str_contains($html,'Zeitfenster buchen: Lager &lt;Graz&gt;'))throw new RuntimeException('Mail button/escaping failed');
if(Links::snapshotHtml(['label'=>'x','url'=>'javascript:alert(1)'],true)!=='')throw new RuntimeException('Unsafe snapshot rendered');
echo "PASS shared internal/customer mail summary contains escaped named booking button; no transport invoked.\n";
