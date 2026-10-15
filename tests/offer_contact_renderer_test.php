<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_bootstrap.php';

use App\Views\OfferContactRenderer as Renderer;

contactTestSettings([
    'wenzel_company_contact_central_json'=>json_encode(['company_name'=>'Company & Partner','street'=>'Road <One>','zip'=>'00100','city'=>'Graz','country'=>'AT','legal_notes'=>"First\nSecond",'certifications'=>'ISO'],JSON_THROW_ON_ERROR),
    'wenzel_company_contact_branches_json'=>json_encode([['name'=>'Branch <East>','city'=>'Wien','country'=>'AT'],['name'=>'Branch West','phone'=>'123']],JSON_THROW_ON_ERROR),
    'wenzel_booking_contacts_json'=>json_encode([['title'=>'Booking & Orders','email'=>'orders@example.test','phone'=>'123','note'=>"First\nSecond",'is_active'=>1]],JSON_THROW_ON_ERROR),
]);
$assert = static function(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$company = Renderer::companyPdfHtml(App\Services\OfferContactPresentationService::company());
$assert(str_contains($company,'Company &amp; Partner') && str_contains($company,'Road &lt;One&gt;') && str_contains($company,'Branch &lt;East&gt;'),'Company/branch output lost escaping.');
$assert(str_contains($company,'00100 Graz, Österreich') && str_contains($company,'First<br />'),'Postal code or multiline text changed.');
$assert(str_contains($company,'Wien, Österreich') && !str_contains($company,', AT'), 'All company addresses use country names.');
$assert(strpos($company,'Branch &lt;East&gt;') < strpos($company,'Branch West'),'Branch order changed.');
$persons = Renderer::personsPdfHtml(App\Services\OfferContactPresentationService::persons(App\Core\Database::pdo(), 1));
$assert(str_contains($persons,'wenzel-contact-persons') && str_contains($persons,'Processor') && str_contains($persons,'Lead Four'),'Person or derived lead missing from output.');
$assert(!str_contains($persons,'Sales Two') && !str_contains($persons,'Dispatcher Three') && !str_contains($persons,'Inactive') && !str_contains($persons,'Other Offer'),'Hidden, inactive or foreign contacts leaked into PDF.');
orderingAssertSame('',Renderer::personsPdfHtml(App\Services\OfferContactPresentationService::persons(App\Core\Database::pdo(), 1,['contact_output_roles'=>[]])),'Explicit empty output roles produced markup.');
orderingAssertSame(['Name','Engineer','a@example.test','123'],Renderer::displayLines(['name'=>'Name','function_title'=>'Engineer','role_title'=>'Engineer','email'=>'a@example.test','phone'=>'123','mobile'=>'123','signature_text'=>'Private signature']),'Display lines leaked signature or duplicate contact values.');
orderingAssertSame('Name· Team',Renderer::normalizeDisplayLine(' Innendienst | Name · Kundenbetreuer · Team '),'Contact display-line cleanup changed.');
orderingAssertSame('Name· Team',Renderer::normalizeDisplayLine(' Innendienst | Name · Außendienst · Team '),'Contact display-line cleanup changed.');

$booking = Renderer::bookingPdfHtml(App\Services\OfferContactPresentationService::booking(null),['booking_headline'=>'Orders <Now>','booking_intro_text'=>"Line & one\nLine two",'booking_footer_text'=>'<b>Footer</b>']);
$assert(str_contains($booking,'Orders &lt;Now&gt;') && str_contains($booking,'Line &amp; one<br />') && str_contains($booking,'<b>Footer</b>'),'Booking text/markup compatibility changed.');
$assert(str_contains($booking,'orders@example.test') && str_contains($booking,'data:image/svg+xml;base64,'),'Booking address or email QR code is missing.');
orderingAssertSame('mailto:orders@example.test',Renderer::bookingQrValue(['email'=>' orders@example.test ','qr_value'=>'https://ignored.example.test']),'Booking QR no longer uses the actual email.');
orderingAssertSame('',Renderer::bookingQrValue(['phone'=>'123','qr_value'=>'arbitrary']),'Phone-only contact acquired an unrelated QR.');
$editor = '{"blocks":[{"type":"paragraph","data":{"text":"Hello <b>World</b>"}}]}';
$assert(str_contains(Renderer::bookingTextHtml($editor),'Hello') && Renderer::bookingTextPlain($editor) === 'Hello World','Editor.js booking text compatibility changed.');

$legacyGroup = Renderer::groupPdfHtml([],['id'=>1],['_contactPresentation'=>App\Services\OfferContactPresentationService::context(App\Core\Database::pdo(), 1)],['display_number'=>'4']);
$assert(str_contains($legacyGroup,'4.1 Unternehmen') && str_contains($legacyGroup,'4.2 Ansprechpartner') && str_contains($legacyGroup,'4.3 Auftragskontakt'),'Missing legacy placeholders lost contact fallback or contiguous headings.');
// Global structure must also order the PDF's legacy contact fallback.
$contactPdo->exec("UPDATE offer_structure_rules SET sort_order=1 WHERE area_key='contact_booking'");
App\Services\OfferStructureService::rules(true);
$reordered = Renderer::groupPdfHtml([],['id'=>1],['_contactPresentation'=>App\Services\OfferContactPresentationService::context($contactPdo, 1)],['display_number'=>'4']);
$assert(strpos($reordered,'4.1 Auftragskontakt') !== false && strpos($reordered,'4.1 Auftragskontakt') < strpos($reordered,'4.2 Unternehmen') && strpos($reordered,'4.2 Unternehmen') < strpos($reordered,'4.3 Ansprechpartner'),'Contact PDF ignored configured structure order.');
$contactPdo->exec("UPDATE offer_structure_rules SET sort_order=99999 WHERE area_key='contact_booking'");
App\Services\OfferStructureService::rules(true);
logisticsTestBlock(100,'wenzel.contact_group',['contact_child_suppressed_sources'=>['company_contact','contact_persons','booking_contact']],0,1);
$suppressed = Renderer::groupPdfHtml([],['id'=>1],['_contactPresentation'=>App\Services\OfferContactPresentationService::context(App\Core\Database::pdo(), 1)],['display_number'=>'4']);
$assert(str_contains($suppressed,'Noch keine Kontakt-Bausteine') && !str_contains($suppressed,'Company &amp; Partner') && !str_contains($suppressed,'Processor') && !str_contains($suppressed,'Beauftragung'),'Explicitly removed contact sections were regenerated by PDF fallback.');
logisticsTestData(100,['contact_child_suppressed_sources'=>['company_contact']]);
$partial = Renderer::groupPdfHtml([],['id'=>1],['_contactPresentation'=>App\Services\OfferContactPresentationService::context(App\Core\Database::pdo(), 1)],['display_number'=>'4']);
$assert(!str_contains($partial,'4.1 Unternehmen') && str_contains($partial,'4.1 Ansprechpartner') && str_contains($partial,'4.2 Auftragskontakt'),'Suppression left a gap or restored the company section.');
orderingAssertSame('',Renderer::childPdfHtml(['block_code'=>'terms.a'],[],['id'=>1],[]),'Unrelated child was rendered as a contact.');

$prepared=App\Services\OfferContactPresentationService::context($contactPdo,1);
$beforeQueries=$contactPdo->queryCount;
Renderer::companyPdfHtml($prepared['company']);
Renderer::personsPdfHtml($prepared['persons']);
Renderer::bookingPdfHtml($prepared['booking']);
orderingAssertSame($beforeQueries,$contactPdo->queryCount,'Prepared contact renderers must not query the database.');

$dom = new DOMDocument();
$assert($dom->loadHTML('<?xml encoding="UTF-8">'.$company.$persons.$booking,LIBXML_NOERROR|LIBXML_NOWARNING),'Contact views did not render valid parseable HTML.');
echo "offer contact renderer test passed\n";
