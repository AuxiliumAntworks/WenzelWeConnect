<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\ShippingnetAddressComparisonService;
use App\Views\ViewRenderer;

$data=['BusinessPartnerNumber'=>'0001','AddressName1'=>'<script>bad()</script>','AddressLine1'=>'Straße 1','_uid'=>'CHE123456789'];
$base=['line'=>2,'data'=>$data,'csv_data'=>['BusinessPartnerNumber'=>'0001','AddressName1'=>'<script>bad()</script>','AddressLine1'=>' Straße 1 ','VATID'=>'CHE-123.456.789']];
foreach ([true,false] as $simulation) {
    $plan=['simulation'=>$simulation];$job=null;$run=null;
    foreach (['matched','manual','branch','excluded','error'] as $status) {
        $row=$base+['status'=>$status];
        $html=(new ViewRenderer())->render('shippingnet-addresses/comparison',get_defined_vars());
        $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xpath=new DOMXPath($dom);
        $headers=$xpath->query('//table[contains(@class,"sn-comparison-table")]/thead/tr/th');
        mailSame(['Feld','Shipping.net','WeConnect','VIES'],array_map(static fn($n)=>$n->textContent,iterator_to_array($headers)),"Columns always visible for $status");
        mailCheck(str_contains($xpath->query('//tr[@data-field="uid_number"]/td[1]')->item(0)->textContent,'CHE-123.456.789'),'Original UID available in same cell');
        mailCheck(str_contains($xpath->query('//tr[@data-field="uid_number"]/td[1]')->item(0)->textContent,'CHE123456789'),'Normalized import UID shown separately');
        mailCheck(str_contains($html,' Straße 1 '),'Original whitespace retained in detail');
        mailSame(1,$xpath->query('//table')->length,'One shared comparison table');
        foreach (['shippingnet_number','name_addition'] as $field) {
            $cell=$xpath->query('//tr[@data-field="'.$field.'"]/td[@data-label="VIES"]')->item(0);
            mailSame('Nicht zutreffend',$cell->textContent,'Field does not exist in VIES');
            mailCheck(!$cell->hasAttribute('data-vies-result'),'VIES refresh and errors cannot overwrite the not-applicable label');
        }
        mailCheck(!str_contains($html,'<script>bad()'),'CSV field HTML escaped');
        mailCheck(str_contains($html,'CSV-Original'),'Normalization visibly marked even without a local target');
    }
}
// VIES live check for assignable and faulty rows (20.11.2026); value adoption only for assignable rows.
foreach ([['matched',1,true],['manual',1,true],['branch',1,true],['error',1,false],['excluded',0,false]] as [$status,$vies,$adopt]) {
    $plan=['simulation'=>true];$job=['id'=>'abc'];$run=null;$row=$base+['status'=>$status];
    $html=(new ViewRenderer())->render('shippingnet-addresses/comparison',get_defined_vars());
    mailSame($vies,substr_count($html,'sn-vies-live'),"VIES live check for $status");
    mailSame($vies,substr_count($html,'sn-vies-retry'),"VIES retry for $status");
    mailSame($adopt,str_contains($html,'sn-adopt-field'),"Value adoption for $status");
}
$plan=['simulation'=>true];$job=['id'=>'abc'];$row=['line'=>2,'data'=>[],'raw'=>'x','status'=>'error'];
mailSame(0,substr_count((new ViewRenderer())->render('shippingnet-addresses/comparison',get_defined_vars()),'sn-vies-live'),'Unreadable row has nothing to check');
$plan=['simulation'=>false];$job=null;$run=null;
$row=['line'=>2,'data'=>$data,'status'=>'error'];
$html=(new ViewRenderer())->render('shippingnet-addresses/comparison',get_defined_vars());
mailCheck(str_contains($html,'Originalfelder nicht verfügbar'),'Old reports do not masquerade as original CSV');
echo "shippingnet comparison view tests passed\n";
