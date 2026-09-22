<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
function page_start(string $title,string $subtitle=''):void { echo '<h1>'.e($title).'</h1>'; }
function page_end():void {}
$tenant=1;
$statusLabel='Offen';
$lead=['id'=>5,'customer_id'=>1,'offer_id'=>2,'subject'=>'<script>bad()</script>',
    'description'=>"<img src=x onerror=bad()>\nSecond line",'lead_type_code'=>'phone',
    'status_code'=>'open','activity_at'=>'2026-09-21 12:00:00'];
ob_start();require dirname(__DIR__).'/app/Views/tenancy/lead-detail.php';$html=ob_get_clean();
foreach(['&lt;script&gt;','&lt;img','Offen','Telefonat','21.09.2026 12:00',
    '/system/customers/show?id=1&amp;tenant=1#customer-leads-activities',
    '/system/offers/show?id=2&amp;tenant=1'] as $expected) {
    if(!str_contains($html,$expected))throw new RuntimeException('Missing detail: '.$expected);
}
foreach(['<script>','<img src=x','<form','/system/leads/edit','/system/offers/pdf'] as $forbidden) {
    if(str_contains($html,$forbidden))throw new RuntimeException('Unsafe detail: '.$forbidden);
}
$lead['offer_id']=null;$lead['description']=null;
ob_start();require dirname(__DIR__).'/app/Views/tenancy/lead-detail.php';$html=ob_get_clean();
if(str_contains($html,'/system/offers/show')||!str_contains($html,'Keine Beschreibung vorhanden.'))throw new RuntimeException('Empty lead detail failed');
echo "Tenant lead detail: escaped content, labels, scoped customer/offer links and empty description passed.\n";
