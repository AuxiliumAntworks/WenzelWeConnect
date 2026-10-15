<?php
declare(strict_types=1);
require __DIR__.'/offer_sales_order_mail_native_test.php';
$pdo->query('ALTER TABLE offer_templates ADD pdf_layout_key TEXT');
$pdo->exec("UPDATE offer_templates SET pdf_layout_key='daily';UPDATE offers SET template_id=202 WHERE id=10");
$offer['template_id']=202;
$pdo->exec("UPDATE wenzel_contact_departments SET order_mail_contact_id=6 WHERE id=10");
$pdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_pdf,show_on_offer) VALUES(10,3,'dispatcher',1,1)");
foreach(['on'=>['offer_daily_order_mail'=>'1','offer_daily_order_mail_contact'=>'21','offer_daily_order_mail_email'=>'orders.sales@example.test'],'off'=>[]] as $mode=>$selection){
 App\Services\OfferContactPdfService::save($pdo,10,['offer_daily_order_mail_present'=>1]+$selection);
 contactRoleAssert(App\Services\OfferSalesOrderMailService::coverEmails($pdo,10)===[$mode==='on'?'orders.sales@example.test':'contact6@example.test'],'Native cover mail '.$mode);
 $GLOBALS['contactNativeRows']=$rows;
 eval('namespace App\\Services; use App\\Pdf\\SimplePdf; '.substr($source,$start,$end-$start));
 file_put_contents($out.'/daily-native-'.$mode.'.pdf',$renderNativePdf());
}
echo "PASS actual native daily on/off rendering.\n";
