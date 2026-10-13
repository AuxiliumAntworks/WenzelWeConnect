<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_bootstrap.php';
use App\Services\OfferOrderMailPdfService as Mail;
use App\Services\OfferContactPdfService as Pdf;
use App\Services\OfferContactDataService as Data;
use App\Services\OfferBookingFallbackService as Fallback;
use App\Views\OfferContactRenderer as Renderer;
$contactPdo->exec('CREATE TABLE offers(id INTEGER PRIMARY KEY, contact_pdf_roles_json TEXT, booking_fallback_text TEXT)');
$contactPdo->exec("INSERT INTO offers VALUES(1,NULL,'Nach Abstimmung & Beauftragung'),(2,NULL,NULL)");
$contactPdo->exec('UPDATE wenzel_contact_departments SET order_mail_contact_id=6 WHERE id=10');
$contactPdo->exec("INSERT INTO wenzel_contact_departments(id,name,sort_order,is_active,order_mail_contact_id) VALUES(20,'Zweite Abteilung',20,1,5)");
$contactPdo->exec('UPDATE wenzel_contacts SET department_id=20 WHERE id=8');
$contactPdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_pdf) VALUES(1,8,'dispatcher',1)");
$assignments=$contactPdo->query('SELECT * FROM offer_contact_assignments ORDER BY offer_id,contact_id')->fetchAll();
$original=Data::bookingRowsForPdf(1);
orderingAssertSame(['contact6@example.test','contact5@example.test'],array_column($original,'email'),'Historical default');
$all=array_fill_keys(array_keys(Pdf::LABELS),1);
Pdf::save($contactPdo,1,['offer_contact_pdf_present'=>1,'offer_contact_pdf'=>$all,'offer_order_mail_pdf_present'=>1,'offer_order_mail_pdf_seen'=>['contact5@example.test','contact6@example.test'],'offer_order_mail_pdf'=>['CONTACT5@EXAMPLE.TEST','forged@example.test',['nested']]]);
orderingAssertSame(['contact6@example.test'],Mail::stored($contactPdo,1),'Only derived unchecked address stored');
orderingAssertSame(['contact5@example.test'],array_column(Data::bookingRowsForPdf(1),'email'),'One hidden, one retained');
orderingAssertSame([],Pdf::stored($contactPdo,1),'Person roles retain individual defaults');
$html=Renderer::bookingPdfHtml(Data::bookingRowsForPdf(1));
orderingAssertSame(false,str_contains($html,'contact6@example.test'),'Hidden email and QR absent');
orderingAssertSame(false,str_contains($html,'data-offer-booking-fallback'),'Partial choice has no extra fallback');
Pdf::save($contactPdo,1,['offer_contact_pdf_present'=>1,'offer_contact_pdf'=>['sales'=>1]]);
orderingAssertSame(['contact6@example.test'],Mail::stored($contactPdo,1),'Already-open old form preserves mail selection');
$roleState=Pdf::stored($contactPdo,1);
$contactPdo->beginTransaction();
Pdf::save($contactPdo,1,['offer_order_mail_pdf_present'=>1,'offer_order_mail_pdf_seen'=>['contact5@example.test','contact6@example.test']]);
$contactPdo->rollBack();
orderingAssertSame(['contact6@example.test'],Mail::stored($contactPdo,1),'Selection participates in caller transaction and rollback');
Pdf::save($contactPdo,1,['offer_order_mail_pdf_present'=>1,'offer_order_mail_pdf_seen'=>['contact5@example.test','contact6@example.test']]);
$allHidden=Data::bookingRowsForPdf(1);
orderingAssertSame(['Nach Abstimmung & Beauftragung'],array_column($allHidden,'fallback_text'),'All hidden uses saved fallback');
orderingAssertSame($roleState,Pdf::stored($contactPdo,1),'Mail-only form preserves role gates');
$html=Renderer::bookingPdfHtml($allHidden);
orderingAssertSame(false,str_contains($html,'mailto:')||str_contains($html,'alt="QR-Code"'),'No QR or email in fallback');
orderingAssertSame(true,str_contains($html,'Nach Abstimmung &amp; Beauftragung'),'Fallback escaped');
orderingAssertSame([],Mail::stored($contactPdo,2),'Other offer unchanged');
orderingAssertSame($assignments,$contactPdo->query('SELECT * FROM offer_contact_assignments ORDER BY offer_id,contact_id')->fetchAll(),'Recipients and assignments unchanged');
try {Data::bookingRowsForPdf(1,$contactPdo,static function(int $id):void {throw new DomainException('Denied contact');},false);throw new RuntimeException('Hidden contact bypassed authorization');} catch (DomainException $error) {orderingAssertSame('Denied contact',$error->getMessage(),'Existing authorization runs before filtering');}
Pdf::save($contactPdo,1,['offer_order_mail_pdf_present'=>1,'offer_order_mail_pdf_seen'=>['contact5@example.test','contact6@example.test'],'offer_order_mail_pdf'=>['contact5@example.test','contact6@example.test']]);
orderingAssertSame($original,Data::bookingRowsForPdf(1),'Re-enabled output byte-equivalent data');
Pdf::save($contactPdo,1,['offer_order_mail_pdf_present'=>1,'offer_order_mail_pdf_seen'=>['contact5@example.test','contact6@example.test']]);
$contactPdo->exec("UPDATE wenzel_contacts SET email='replacement@example.test' WHERE id=6");
orderingAssertSame(['replacement@example.test'],array_column(Data::bookingRowsForPdf(1),'email'),'New address defaults visible');
Pdf::save($contactPdo,1,['offer_order_mail_pdf_present'=>1,'offer_order_mail_pdf_seen'=>['contact5@example.test','contact6@example.test']]);
orderingAssertSame(['replacement@example.test'],array_column(Data::bookingRowsForPdf(1),'email'),'Stale form cannot hide newly changed department address');
$contactPdo->exec('UPDATE wenzel_contact_departments SET order_mail_contact_id=NULL WHERE id=10');
$missing=Data::bookingRowsForPdf(1);
orderingAssertSame(1,count($missing),'Genuinely missing department fallback not duplicated');
orderingAssertSame('Transport',$missing[0]['area_name'],'Existing missing department context preserved');
orderingAssertSame([['email'=>'warehouse@example.test']],Mail::filter($contactPdo,1,[['email'=>'warehouse@example.test']]),'Unrelated address unchanged');
orderingAssertSame([],Mail::normalize(['<script>x</script>',123,[],str_repeat('a',300).'@example.test']),'Malformed input rejected');
$contactPdo->exec("UPDATE wenzel_contacts SET email='contact6@example.test' WHERE id=6");
$contactPdo->exec('UPDATE wenzel_contact_departments SET order_mail_contact_id=6 WHERE id=10');
if($directory=getenv('ORDER_MAIL_PDF_DIR')) {
    foreach(['before'=>$original,'partial'=>[$original[1]],'hidden'=>$allHidden] as $name=>$rows) {
        $mpdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-order-mail-mpdf','default_font'=>'dejavusans']);
        $mpdf->WriteHTML(Renderer::bookingPdfHtml($rows));
        $mpdf->Output($directory.'/'.$name.'.pdf',Mpdf\Output\Destination::FILE);
    }
}
echo "PASS offer order mail PDF: save/reload, partial/all/none, fallback, old forms, person roles, offer isolation, unchanged recipients, authorization, changed address and escaping.\n";
