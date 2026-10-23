<?php
declare(strict_types=1);
// Synthetic, database-free preview of the real form and tenant-switching asset.
if (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) { http_response_code(403); exit; }
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if (str_starts_with($path,'/assets/') || str_starts_with($path,'/vendor/')) return false;
if ($_SERVER['REQUEST_METHOD'] !== 'GET') { http_response_code(405); exit; }
$paymentFixture=static function(array $customer): array {
    $tenant=max(1,min(3,(int)($_GET['payment_tenant'] ?? 1)));
    $profiles=[
        1=>['payment_terms_days'=>30,'invoice_cycle'=>'14','tiers'=>[['days'=>10,'discount_percent'=>2.0]]],
        2=>['payment_terms_days'=>60,'invoice_cycle'=>'pro Auftrag','tiers'=>[]],
        3=>['payment_terms_days'=>null,'invoice_cycle'=>'','tiers'=>[]],
    ];
    foreach ($profiles as $id=>&$profile) $profile['fields']=['payment_context'=>'synthetic-'.$id,'payment_signature'=>'synthetic'];
    unset($profile);
    $customer['payment_terms_days']=$profiles[$tenant]['payment_terms_days'];
    $customer['invoice_cycle']=$profiles[$tenant]['invoice_cycle'];
    return ['customer'=>$customer,'paymentProfiles'=>$profiles,'paymentDiscountTiers'=>$profiles[$tenant]['tiers'],'paymentContext'=>['tenant'=>$tenant,'tenants'=>[['id'=>1,'name'=>'Testmandant Zeitraum'],['id'=>2,'name'=>'Testmandant pro Auftrag mit einer langen Unternehmensbezeichnung'],['id'=>3,'name'=>'Testmandant ohne Vorgabe']]]];
};
require __DIR__.'/customer_form_sections_page.php';
