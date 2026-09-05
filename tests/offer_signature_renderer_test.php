<?php
declare(strict_types=1);
require __DIR__.'/support/offer_signature_bootstrap.php';

use App\Views\OfferSignatureRenderer as Renderer;

$pdo = $contactPdo;
$plainContact = ['id'=>0,'name'=>'Fallback Name','email'=>'name@example.test','signature_text'=>"Mit freundlichen Grüßen\nName & Partner\n\nSecond line"];
orderingAssertSame(['Name & Partner','','Second line'],Renderer::displayLines($plainContact),'Custom signature lost paragraph spacing or retained a duplicate greeting.');
$text = Renderer::textHtml($plainContact);
contactRoleAssert(str_contains($text,'Name &amp; Partner<br><br>Second line') && str_contains($text,'font-size:10.00pt'),'Signature text lost escaping, line breaks or normal PDF font size.');
orderingAssertSame("Mit freundlichen Grüßen\nAuthor signature",Renderer::plain(1),'Combined plain signature changed delimiters or contact selection.');
orderingAssertSame('Sales signature',Renderer::plainForRole(1,'sales',false,104),'Explicit hidden sales signature is empty.');
orderingAssertSame("Mit freundlichen Grüßen\nSales signature",Renderer::plainForRole(1,'sales',true,104),'Role greeting flag ignored.');
orderingAssertSame('',Renderer::plainForRole(1,'dispatcher',true,104),'Unsupported role rendered text.');
orderingAssertSame('',Renderer::htmlForRole(1,'dispatcher',true,104),'Unsupported role rendered HTML.');
orderingAssertSame('',Renderer::textHtml(null),'Missing contact produced a text wrapper.');

foreach ([[[],8.0],[['signature_height_mm'=>1],4.0],[['signature_height_mm'=>99],50.0],[['signature_height_px'=>96],96*0.264583]] as [$row,$height]) {
    orderingAssertSame($height,Renderer::graphicHeightMm($row),'Graphic height clamp or legacy pixel fallback changed.');
}
orderingAssertSame(0.0,Renderer::graphicOffsetMm(['signature_offset_y_mm'=>-2]),'Negative offset accepted.');
orderingAssertSame(30.0,Renderer::graphicOffsetMm(['signature_offset_y_mm'=>40]),'Offset maximum lost.');
orderingAssertSame(30,Renderer::graphicHeightPx([]),'Browser preview conversion changed.');
orderingAssertSame('&nbsp;',Renderer::graphicHtml(null,25),'Missing graphic did not preserve the empty table cell.');
$left = signatureTestContact(1);
$right = signatureTestContact(2);
$graphic = Renderer::graphicHtml($left,25);
contactRoleAssert(str_contains($graphic,'height:15.00mm') && str_contains($graphic,'height:8.00mm') && str_contains($graphic,'height:2.00mm'),'Graphic layout lost top spacer, exact image height or bottom offset.');
contactRoleAssert(str_contains($graphic,'left &amp; signature.svg') && !str_contains($graphic,'position:'),'Graphic path escaping or mPDF offset strategy changed.');
$missing = array_replace($left,['signature_svg_path'=>$signatureFixtureRelative.'/missing.svg']);
orderingAssertSame('&nbsp;',Renderer::graphicHtml($missing,25),'Missing image file rendered an image tag.');
$single = Renderer::html(1);
contactRoleAssert(str_contains($single,'offer-signature-single') && !str_contains($single,'offer-signature-grid') && str_contains($single,'Author signature'),'Single signature layout changed.');
$role = Renderer::htmlForRole(1,'sales',true,104);
contactRoleAssert(str_contains($role,'Sales signature') && str_contains($role,'height:25.00mm') && substr_count($role,'Mit freundlichen Grüßen') === 1,'Role signature lost hidden contact, reserved height or single greeting.');

$pdo->exec("UPDATE offer_contact_assignments SET show_on_pdf=1,show_on_offer=1 WHERE offer_id=1 AND assignment_role='sales'");
$combined = Renderer::html(1);
$dom = new DOMDocument();
contactRoleAssert($dom->loadHTML('<?xml encoding="UTF-8">'.$combined,LIBXML_NOERROR|LIBXML_NOWARNING),'Combined signature HTML is not parseable.');
$xpath = new DOMXPath($dom);
orderingAssertSame(2,$xpath->query('//tr[@class="offer-signature-graphic-row"]/td')->length,'Combined signature lacks two graphic columns.');
orderingAssertSame(2,$xpath->query('//tr[@class="offer-signature-text-row"]/td')->length,'Combined signature lacks independent text columns.');
foreach ($xpath->query('//tr[@class="offer-signature-graphic-row"]/td') as $cell) {
    contactRoleAssert(str_contains($cell->getAttribute('style'),'height:25.00mm'),'Different images do not reserve the same row height.');
}
contactRoleAssert(str_contains($combined,'height:8.00mm') && str_contains($combined,'height:20.00mm') && substr_count($combined,'font-size:10.00pt') === 2,'Image scaling changed text size or original image heights.');
orderingAssertSame("Mit freundlichen Grüßen\nAuthor signature\n\nSales signature",Renderer::plain(1),'Combined plain signatures lost the separating empty line.');
$pdo->exec("UPDATE offer_contact_assignments SET contact_id=1 WHERE offer_id=1 AND assignment_role='sales'");
contactRoleAssert(!str_contains(Renderer::html(1),'offer-signature-grid'),'Same person rendered twice for different roles.');

$compact = Renderer::contactHtml($left,'Contact <Label>',false,25);
contactRoleAssert(str_contains($compact,'Contact &lt;Label&gt;') && str_contains($compact,'Processor') && !str_contains($compact,'Author signature') && !str_contains($compact,'<img'),'Compact contact block leaked a custom signature or ignored its image flag.');
contactRoleAssert(str_contains(Renderer::contactHtml($missing,'',true,25),'height:28.00mm'),'Contact layout lost reserved space when its image is missing.');

$oldErrors = libxml_use_internal_errors(false);
[$intro,$detached] = Renderer::detachHtml('<p>Intro &amp; details</p>'.$combined.'<p>After</p>');
contactRoleAssert(str_contains($intro,'Intro &amp; details') && str_contains($intro,'After') && !str_contains($intro,'offer-signature'),'Detaching a signature lost intro content or left a signature behind.');
contactRoleAssert(str_contains($detached,'Author signature') && str_contains($detached,'Sales signature') && libxml_use_internal_errors() === false,'Detaching lost signature content or changed libxml error mode.');
libxml_use_internal_errors($oldErrors);
orderingAssertSame(['<p>Plain</p>',''],Renderer::detachHtml('<p>Plain</p>'),'No-signature content was rewritten.');
$nested = '<div class="offer-signature">Outer<div class="offer-signature">Inner</div></div>';
orderingAssertSame(['',$nested],Renderer::detachHtml($nested),'Nested signature was extracted more than once.');
$pdo->exec('DELETE FROM offer_contact_assignments');
$pdo->exec('UPDATE wenzel_contacts SET is_active=0');
orderingAssertSame('<p>Mit freundlichen Grüßen</p>',Renderer::html(999),'No-contact HTML fallback changed.');
orderingAssertSame('Mit freundlichen Grüßen',Renderer::plain(999),'No-contact plain fallback changed.');
echo "offer signature renderer test passed\n";
