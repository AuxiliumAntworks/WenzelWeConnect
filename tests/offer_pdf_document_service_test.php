<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_document_bootstrap.php';

use App\Services\OfferPdfDocumentService as Document;
use App\Services\OfferPaymentTermsService;

$offer = pdfDocumentTestOffer();
$beforeContacts = customerTermsContactRows($contactPdo);
orderingAssertSame(['Müller & Söhne','Niederlassung Süd','Dr. Ada Alpha','Ben Beta','Alex Gamma'], Document::coverCustomerLines($offer), 'Cover lost company additions, primary priority, contact order or customer boundaries.');
orderingAssertSame($beforeContacts, customerTermsContactRows($contactPdo), 'Cover changed existing contact assignments.');
$contactPdo->exec("UPDATE customer_contacts SET first_name='Jan',last_name='Dąbek' WHERE id=302");
$contactPdo->exec("INSERT INTO customer_contacts VALUES (305,10,'','','Jan','Dąbek','duplicate@example.test'),(306,10,'','','','','empty@example.test')");
$contactPdo->exec('INSERT INTO offer_customer_contacts (offer_id,customer_contact_id,is_primary,sort_order) VALUES (10,305,0,25),(10,306,0,26)');
orderingAssertSame(['Müller & Söhne','Niederlassung Süd','Dr. Ada Alpha','Jan Dąbek','Jan Dąbek','Alex Gamma'], Document::coverCustomerLines($offer), 'Names were damaged or distinct people with identical names were deduplicated.');
orderingAssertSame(['Müller & Söhne','Niederlassung Süd','Dr. Ada Alpha'], Document::coverCustomerLines(pdfDocumentTestOffer(['id'=>0])), 'Unsaved offer attempted contact expansion.');
orderingAssertSame([], Document::coverCustomerLines([]), 'Empty offer produced cover lines.');
orderingAssertSame(['Müller & Söhne','Niederlassung Süd','Dr. Ada Alpha','Jan Dąbek','Jan Dąbek','Alex Gamma'], Document::coverCustomerLines(['offer_id'=>10]+array_diff_key($offer,['id'=>true])), 'Legacy offer_id was ignored.');

orderingAssertSame('Österreich', Document::coverCountryName('AT'), 'Country suffix was not removed.');
orderingAssertSame('Åland', Document::coverCountryName('AX'), 'Country label lost Unicode.');
orderingAssertSame('ZZ', Document::coverCountryName('ZZ'), 'Unknown country fallback changed.');
orderingAssertSame('', Document::coverCountryName(null), 'Empty country produced a label.');
orderingAssertSame([], Document::coverContactLines(null), 'Missing internal contact produced lines.');
orderingAssertSame(['Åsa Müller, Disposition','asa@example.test, +43 123'], Document::coverContactLines(['name'=>'Åsa Müller','role_title'=>'Disposition','email'=>'asa@example.test','mobile'=>'+43 123']), 'Internal cover contact lost role/mobile fallback.');
orderingAssertSame(['Jan','+43 456'], Document::coverContactLines(['name'=>'Jan','function_title'=>'','role_title'=>'Hidden fallback','phone'=>'+43 456','mobile'=>'+43 999']), 'Explicit empty function or phone priority changed.');

foreach ([['block_code'=>'intro.signature'],['group_code'=>'intro'],['block_type'=>'intro_text']] as $intro) {
    orderingAssertSame(true, Document::isIntroBlock($intro), 'Intro alias not recognized.');
    orderingAssertSame(false, Document::showBlockTitle($intro), 'Intro heading became visible.');
}
orderingAssertSame(false, Document::isIntroBlock(['block_code'=>'custom.text']), 'Normal text became an intro.');
orderingAssertSame(true, Document::showBlockTitle([]), 'Normal block heading was suppressed.');
orderingAssertSame('1.2 Übermaße', Document::blockTitle(['display_number'=>' 1.2 ','title'=>' Übermaße ']), 'Block title lost its number or accents.');
orderingAssertSame('Bibliothek', Document::blockTitle(['title'=>'','library_name'=>'Bibliothek','block_code'=>'code']), 'Library title fallback changed.');
orderingAssertSame('code', Document::blockTitle(['title'=>null,'block_code'=>'code']), 'Block code fallback changed.');

$blocks = [
    pdfDocumentTestBlock('cover.customer','Deckblatt'),
    pdfDocumentTestBlock('intro.signature','Einleitung'),
    pdfDocumentTestBlock('legacy.intro','Alte Einleitung','free_text',[],['group_code'=>'intro']),
    pdfDocumentTestBlock(OfferPaymentTermsService::blockCode(),'Zahlung'),
    pdfDocumentTestBlock('custom.text','Übermaße','free_text',[],['display_number'=>'1']),
    pdfDocumentTestBlock('custom.copy','ÜBERMASSE','free_text',[],['display_number'=>'2']),
    pdfDocumentTestBlock('custom.duplicate','übermaße','free_text',[],['display_number'=>'1']),
    pdfDocumentTestBlock('custom.empty','Leere Tabelle','table'),
    pdfDocumentTestBlock('custom.table','Konditionen','table',['table_headers'=>['Leistung'],'table_rows'=>[['Transport']]]),
    pdfDocumentTestBlock('freight.table','Fracht','table'),
    pdfDocumentTestBlock('','', 'free_text',[],['block_name'=>'Historischer Titel']),
    pdfDocumentTestBlock('',''),
];
orderingAssertSame(['1 Übermaße','2 ÜBERMASSE','Konditionen','Fracht','Historischer Titel'], Document::tocEntries($blocks), 'TOC changed exclusion, visibility, numbering, deduplication or legacy title fallback.');
orderingAssertSame([], Document::tocEntries([]), 'Empty document produced TOC entries.');

contactTestSettings(['pdf_footer_left_template'=>'{{angebotsnummer}} / {kunde} / {{datum}} / {unknown}']);
orderingAssertSame('W-2026-123 / Müller & Söhne / 05.09.2026 / {unknown}', Document::footerLeftText($offer), 'Footer aliases, date, Unicode or unknown variables changed.');
contactTestSettings(['pdf_footer_left_template'=>'  ']);
orderingAssertSame('W-2026-123 / Müller & Söhne / 05.09.2026', Document::footerLeftText($offer), 'Empty footer template did not fall back to default.');
contactTestSettings(['pdf_footer_left_template'=>'{offer_date}']);
orderingAssertSame('not-a-date', Document::footerLeftText(['offer_date'=>'not-a-date']), 'Invalid footer date was replaced.');
orderingAssertSame(date('d.m.Y'), Document::footerLeftText([]), 'Missing footer date did not use today.');

// Older schemas must still render the offer's own company/main-contact data.
$contactPdo->exec('DROP TABLE customer_contacts');
orderingAssertSame(['Müller & Söhne','Niederlassung Süd','Dr. Ada Alpha'], Document::coverCustomerLines($offer), 'Missing contact schema removed the cover fallback.');
echo "offer PDF document service test passed\n";
