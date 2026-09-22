<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
$id=7;$offerContext=['tenant'=>2];
$tenantRevenue=['years'=>[2026,2025],'selection'=>'2026','count'=>2,'currencies'=>[['currency_code'=>'EUR','booking_count'=>1,'revenue'=>'100','costs'=>'40','contribution_margin'=>'60'],['currency_code'=>'USD','booking_count'=>1,'revenue'=>'10','costs'=>'2','contribution_margin'=>'8']],'sources'=>[['source'=>'<script>alert(1)</script>','currency_code'=>'EUR','booking_count'=>1,'revenue'=>'100','costs'=>'40','contribution_margin'=>'60']]];
ob_start();require dirname(__DIR__).'/app/Views/customers/tenant-revenue.php';$html=ob_get_clean();
foreach(['EUR','USD','100,00','10,00','tenant=2','revenue_year=2025','&lt;script&gt;alert(1)&lt;/script&gt;','Gesamt je Währung'] as $expected)if(!str_contains($html,$expected))throw new RuntimeException('Missing '.$expected);
if(str_contains($html,'<script>alert(1)</script>')||str_contains($html,'href="/system/revenue'))throw new RuntimeException('Unsafe source or global reporting link');
echo "Tenant revenue view: currencies, amounts, scoped year links, escaping and no legacy reporting links passed.\n";
