<?php
declare(strict_types=1);
require __DIR__.'/offer_sales_order_mail_pdf_test.php';
use App\Services\{OfferDailyOrderMailService as Daily,OfferContactPdfService as DailyPdf,OfferSalesOrderMailService as DailySales,OfferPdfGenerationService as DailyGeneration};
$pdo->query('ALTER TABLE offer_templates ADD pdf_layout_key TEXT');
$pdo->exec("UPDATE offer_templates SET pdf_layout_key=CASE WHEN id=201 THEN 'daily' ELSE 'annual' END;UPDATE offers SET template_id=201 WHERE id=10");
$offer['template_id']=201;
$test['content']['offer']['template_id']=201;$test['catalogs']['template'][201]['pdf_layout_key']='daily';
$on=['offer_daily_order_mail_present'=>1,'offer_daily_order_mail'=>'1','offer_daily_order_mail_contact'=>'21','offer_daily_order_mail_email'=>'orders.sales@example.test'];
$off=['offer_daily_order_mail_present'=>1];
foreach(['on'=>$on,'off'=>$off] as $mode=>$post){
 DailyPdf::save($pdo,10,$post);
 $expected=$mode==='on'?['orders.sales@example.test']:array_values(array_unique(array_filter(array_column(App\Services\OfferContactDataService::bookingRowsForPdf(10),'email'))));
 contactRoleAssert($expected!==[],'Automatic test fixture must have an address');
 contactRoleAssert(DailySales::coverEmails($pdo,10)===$expected,'Live cover '.$mode);
 $test['content']['offer']['contact_pdf_roles_json']=$pdo->query('SELECT contact_pdf_roles_json FROM offers WHERE id=10')->fetchColumn();
 $resolved=$capture($test);contactRoleAssert($resolved['cover_order_mails']===$expected,'Captured cover '.$mode);
 $noContacts=$test;$noContacts['structure']['blocks']=[];
 contactRoleAssert($capture($noContacts)['cover_order_mails']===$expected,'No-contact-block capture '.$mode);
 $stand=$test;$stand['contact_presentation']=$resolved;
 $count=$pdo->queryCount;$html=(new App\Tenancy\TenantOfferPdfDocument())->compose($stand)['body_html'];
 contactRoleAssert($count===$pdo->queryCount,'Captured renderer live query');
 foreach($expected as $email)contactRoleAssert(str_contains($html,$email),'Captured PDF address '.$mode);
 if($mode==='off')contactRoleAssert(!str_contains($html,'orders.sales@example.test'),'Off retained sales override');
 file_put_contents($out.'/daily-'.$mode.'.pdf',DailyGeneration::render($pdo,$offer,$rows,$settings,null,null));
 $stand['sha256']=hash('sha256',json_encode($stand,JSON_THROW_ON_ERROR));
 file_put_contents($out.'/daily-'.$mode.'-captured.pdf',(new App\Tenancy\TenantOfferPdfRenderer($out.'/mpdf'))->render($stand));
 $pdo->exec("UPDATE wenzel_contacts SET email='changed@example.test' WHERE id=21");
 contactRoleAssert((new App\Tenancy\TenantOfferPdfDocument())->compose($stand)['body_html']===$html,'Historical PDF changed');
 $pdo->exec("UPDATE wenzel_contacts SET email='orders.sales@example.test' WHERE id=21");
}
$pdo->exec('UPDATE offers SET template_id=202 WHERE id=10');$offer['template_id']=202;
$annualAfter=App\Views\OfferPdfDocumentRenderer::bodyHtml($offer,App\Services\OfferPdfPresentationService::prepareRows($pdo,$rows,10),$settings,null);
contactRoleAssert($annualAfter===$annualHtml,'Annual HTML changed');
echo "PASS daily PDF: on sales only/off automatic, real mPDF, captured/direct parity, missing contact blocks, no live reads, immutable snapshots, annual HTML identical.\n";
