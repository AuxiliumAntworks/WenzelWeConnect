<?php
declare(strict_types=1);
require __DIR__.'/offer_sales_order_mail_pdf_test.php';
$pdo->query('ALTER TABLE offer_templates ADD pdf_contact_defaults_json TEXT');
$q=$pdo->prepare('UPDATE offer_templates SET pdf_contact_defaults_json=? WHERE id=201');$q->execute([json_encode(['processor'=>1,'sales'=>0,'dispatcher'=>0,'area_lead'=>0,'dispatcher_mail'=>0,'cover_roles'=>1])]);
$pdo->exec('UPDATE offers SET template_id=201,contact_pdf_roles_json=NULL WHERE id=10');$offer['template_id']=201;
$contexts=App\Services\OfferContactAreaService::orderMailContextsForDispatchers($pdo,[3]);
$defaults=App\Services\OfferContactPdfDefaults::form($pdo,10,$offer,$contexts);
App\Services\OfferContactPdfService::save($pdo,10,[
 'offer_contact_pdf_present'=>1,'offer_contact_pdf'=>array_filter($defaults['contactPdfRoles']),
 'offer_order_mail_pdf_present'=>1,'offer_order_mail_pdf_seen'=>array_column($contexts,'email'),
 'offer_sales_order_mail_present'=>1,'offer_sales_order_mail_seen'=>[21=>'orders.sales@example.test'],'offer_sales_order_mail'=>[21=>'orders.sales@example.test']
]);
[$inside,$outside]=App\Services\OfferPdfDataService::coverContacts($offer);
contactRoleAssert($inside!==null && $outside===null,'Saved cover default selection missing');
file_put_contents($out.'/daily-defaults.pdf',App\Services\OfferPdfGenerationService::render($pdo,$offer,$rows,$settings,null,null));
$test['content']['offer']['contact_pdf_roles_json']=$pdo->query('SELECT contact_pdf_roles_json FROM offers WHERE id=10')->fetchColumn();
$test['catalogs']['template'][201]['pdf_contact_defaults_json']=json_encode(['cover_roles'=>1]);
$test['content']['offer_contact_assignments']=$pdo->query('SELECT * FROM offer_contact_assignments WHERE offer_id=10')->fetchAll();
$test['contact_presentation']=$capture($test);
$html=(new App\Tenancy\TenantOfferPdfDocument())->compose($test)['body_html'];
contactRoleAssert(str_contains($html,'Innendienst') && str_contains($html,'orders.sales@example.test') && !str_contains($html,'Kundenbetreuer'),'Captured cover roles mismatch');
contactRoleAssert(!str_contains($html,'Beauftragung'),'Daily contacts unhidden');
contactRoleAssert(array_column(App\Services\OfferContactAssignmentService::personsForPdf($pdo,10),'id')===[1],'Saved person output defaults missing');
echo "PASS saved daily role defaults, hidden booking and daily cover respects selection.\n";

$annual=$offer;$annual['template_id']=202;
contactRoleAssert(App\Services\OfferPdfDataService::coverContacts($annual)[1]!==null,'Annual cover changed');
$oldStand=$test;unset($oldStand['catalogs']['template'][201]['pdf_contact_defaults_json']);
contactRoleAssert(str_contains((new App\Tenancy\TenantOfferPdfDocument())->compose($oldStand)['body_html'],'Kundenbetreuer'),'Historical captured cover changed');
App\Services\OfferContactPdfService::save($pdo,10,['offer_contact_pdf_present'=>1,'offer_contact_pdf'=>['processor'=>1,'sales'=>1]]);
contactRoleAssert(App\Services\OfferPdfDataService::coverContacts($offer)[1]!==null,'Explicit customer advisor selection ignored');
