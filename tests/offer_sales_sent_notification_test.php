<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$service=(string)file_get_contents($root.'/app/Services/OfferMailSendService.php');
$templates=(string)file_get_contents($root.'/app/Http/Controller/MailTemplateSettingsController.php');
$legacy=(string)file_get_contents($root.'/public/index.php');
$view=(string)file_get_contents($root.'/app/Views/offers/show.php');
$migration=(string)file_get_contents($root.'/_database/migrations/256_offer_sales_sent_notification.sql');
$titleMigration=(string)file_get_contents($root.'/_database/migrations/257_offer_sales_sent_notification_title.sql');

foreach([
    'private function notifyAssignedSales',
    'oca.assignment_role="sales"',
    'offer_sales_sent_notice_subject',
    'offer_sales_sent_notice_body',
    "Audit::log('offer.mail.sales_notified'",
    "Audit::log('offer.mail.sales_notification_failed'",
    'sales_notice_sent=',
    'sales_notice_failed=',
] as $needle){
    if(!str_contains($service,$needle)){throw new RuntimeException('sales notification send flow incomplete: '.$needle);}
}
if(!str_contains($service,"if (\$mailMode !== 'internal')")||!str_contains($service,'$salesNotice=$this->notifyAssignedSales')){
    throw new RuntimeException('sales notification is not limited to successful customer delivery');
}
foreach(['offer_sales_sent_notice_subject','offer_sales_sent_notice_body'] as $needle){
    if(!str_contains($templates,$needle)||!str_contains($migration,$needle)){throw new RuntimeException('sales notification template missing: '.$needle);}
}
foreach(['{offer.title}','Angebotstitel: {offer.title}'] as $needle){
    if(!str_contains($service,$needle)||!str_contains($templates,$needle)||!str_contains($titleMigration,$needle)){throw new RuntimeException('offer title missing from sales notification: '.$needle);}
}
if(!str_contains($service,'$subjectParts=array_values(array_filter([')||!str_contains($service,'$bodyTemplate=$offerTitle!==\'\'?$defaultBodyTemplate:$legacyBodyTemplate')){
    throw new RuntimeException('sales notification must handle offers without a title cleanly');
}
if(!str_contains($legacy,'offer_sales_sent_notice_eyebrow')||!str_contains($view,'Der zugeordnete Außendienst wurde automatisch')){
    throw new RuntimeException('sales notification presentation incomplete');
}

echo "offer sales sent notification test passed\n";
