<?php
declare(strict_types=1);
namespace App\Services { final class OfferPdfDataService {public static function rows(...$args):array{return $GLOBALS['contactNativeRows'];}} }
namespace {
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';
$pdo=$contactPdo;$offer=pdfGenerationTestOffer();$id=10;
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_contact_blocks_mode TEXT)');$contactPdo->exec("INSERT INTO offer_templates VALUES(201,NULL),(202,'hide'),(203,'show')");
$marginLeft=$marginRight=15;$marginTop=$marginBottom=20;$pdfFontFamily='Helvetica';$pdfFontSizeBase=10;$pdfFontSizeHeading=16;
$source=file_get_contents(dirname(__DIR__).'/app/Services/OfferPdfService.php');$start=strpos($source,'$renderNativePdf = static function()');$end=strpos($source,'        // Wichtig: Die ursprüngliche Angebotsformatierung',$start);
$pdo->query('ALTER TABLE offers ADD template_id INTEGER');
$pdo->query('ALTER TABLE offers ADD contact_pdf_roles_json TEXT');
$pdo->query('ALTER TABLE offer_templates ADD pdf_sales_order_mail_position TEXT');
$pdo->query('ALTER TABLE offer_templates ADD pdf_contact_defaults_json TEXT');
$pdo->exec("UPDATE offer_templates SET pdf_contact_defaults_json='{\"cover_roles\":1,\"cover_processor_label\":\"Verantwortliche(r)\"}' WHERE id=202");
$pdo->exec("UPDATE offer_templates SET pdf_sales_order_mail_position='cover'; UPDATE offers SET template_id=202 WHERE id=10");
$pdo->exec("INSERT INTO wenzel_contact_departments(id,name,sort_order,is_active,order_mail_contact_id) VALUES(20,'Vertrieb',20,1,21)");
$pdo->exec('UPDATE wenzel_contacts SET department_id=20 WHERE id=2');
$pdo->exec("INSERT INTO wenzel_contacts(id,name,email,department_id,role_id,is_active,sort_order) VALUES(21,'Auftragsmail Tagespreise','orders.sales@example.test',20,5,1,20)");
$pdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_pdf,show_on_offer) VALUES(10,1,'processor',1,1),(10,2,'sales',1,1)");
App\Services\OfferContactPdfService::save($pdo,10,['offer_contact_pdf_present'=>1,'offer_contact_pdf'=>['processor'=>1],'offer_sales_order_mail_present'=>1,'offer_sales_order_mail_seen'=>[21=>'orders.sales@example.test'],'offer_sales_order_mail'=>[21=>'orders.sales@example.test']]);
$rows=pdfGenerationTestRows();
$rows['blocks'][]=pdfDocumentTestBlock('wenzel.contact_group','Kontakt','contact_group',[],['id'=>101,'offer_id'=>10,'display_number'=>'3']);
$rows['blocks'][]=pdfDocumentTestBlock('wenzel.contact_persons_placeholder','Ansprechpartner','contact_placeholder',[],['id'=>102,'offer_id'=>10,'display_number'=>'3.1','structure_parent_id'=>101]);
$rows['blocks'][]=pdfDocumentTestBlock('wenzel.booking_contact_placeholder','Auftragskontakt','contact_placeholder',[],['id'=>103,'offer_id'=>10,'display_number'=>'3.2','structure_parent_id'=>101]);
$rows=App\Services\OfferPdfPresentationService::prepareRows($pdo,$rows,10);
$out=getenv('WECONNECT_CONTACT_OUTPUT');if(!$out)throw new RuntimeException('Output directory required');
foreach([201=>'legacy',202=>'hidden',203=>'shown',204=>'expected'] as $templateId=>$name){
 $offer['template_id']=$templateId===204?201:$templateId;
 $GLOBALS['contactNativeRows']=$rows;
 if($templateId===204)$GLOBALS['contactNativeRows']['blocks']=App\Services\OfferPdfContactVisibility::blocks($rows['blocks'],'hide');
 eval('namespace App\\Services; use App\\Pdf\\SimplePdf; '.substr($source,$start,$end-$start));
 file_put_contents($out.'/native-'.$name.'.pdf',$renderNativePdf());
 contactRoleAssert($rows['blocks']===App\Services\OfferPdfContactVisibility::blocks($rows['blocks'],'show'),'Source rows modified');
}
echo "PASS: actual native fallback renders old/show/hide and contact-free reference with retained source rows.\n";
}
