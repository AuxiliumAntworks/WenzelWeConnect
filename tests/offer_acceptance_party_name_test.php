<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';
require __DIR__.'/support/offer_acceptance_contact_fixture.php';

use App\Views\OfferAcceptanceSignatureRenderer as Signature;

$out=getenv('WECONNECT_ACCEPTANCE_OUTPUT') ?: sys_get_temp_dir().'/weconnect-acceptance-test';
if(!is_dir($out))mkdir($out,0700,true);
$pdfText=static function(string $pdf) use ($out): string {
    $file=$out.'/party-text-'.bin2hex(random_bytes(4)).'.pdf';file_put_contents($file,$pdf);
    $text=(string)shell_exec('pdftotext -layout '.escapeshellarg($file).' - 2>/dev/null');unlink($file);
    contactRoleAssert($text!=='','pdftotext unavailable or PDF unreadable.');
    return $text;
};

// Renderer: name instead of the generic label, escaped, generic label only without a name.
$html=Signature::html('Muster Logistik GmbH');
contactRoleAssert(substr_count($html,'>Muster Logistik GmbH<')===1 && !str_contains($html,'>Mandant<'),'Company name did not replace the generic label.');
contactRoleAssert(substr_count($html,'>Kunde<')===1 && substr_count($html,'>Unterschrift<')===2,'Customer column or writing fields changed.');
contactRoleAssert(str_contains(Signature::html('A & <b>B</b>'),'>A &amp; &lt;b&gt;B&lt;/b&gt;<'),'Company name not escaped.');
contactRoleAssert(Signature::html('')===Signature::html() && str_contains(Signature::html(" \n "),'>Mandant<'),'Missing name must keep the previous label.');
contactRoleAssert(Signature::plain('Muster Logistik GmbH')==="Kunde: Unterschrift, Ort, Datum\nMuster Logistik GmbH: Unterschrift, Ort, Datum",'Plain output lost the company name.');

// Native fallback renderer: long names wrap within the column and stay on one page.
foreach(['short'=>'Muster Logistik GmbH','long'=>str_repeat('Internationale Spedition und Kontraktlogistik ',4).'GmbH'] as $case=>$name){
    $native=new App\Pdf\SimplePdf();
    Signature::native($native,15,15,$name);
    $bytes=$native->output();
    $reader=new Mpdf\Mpdf(['tempDir'=>$out.'/reader']);
    contactRoleAssert($reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($bytes))===1,'Native signature split: '.$case);
    $text=$pdfText($bytes);
    contactRoleAssert(str_contains($text,'Kunde') && !preg_match('/\bMandant\b/',$text),'Native output kept generic label: '.$case);
    contactRoleAssert(str_contains($text,$case==='short'?'Muster Logistik GmbH':'Internationale Spedition'),'Native output lost company name: '.$case);
    file_put_contents($out.'/party-native-'.$case.'.pdf',$bytes);
}

// Legacy path: the offering company is resolved once while preparing rows, never while rendering.
$pdo=$contactPdo;$offer=pdfGenerationTestOffer();$id=10;
$pdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_layout_key TEXT,pdf_cover_intro_mode TEXT,pdf_cover_layout_json TEXT,pdf_intro_layout_json TEXT)');
$pdo->exec("INSERT INTO offer_templates VALUES(101,'annual','separate',NULL,NULL),(102,'daily','combined',NULL,NULL)");
$pdo->query('ALTER TABLE offers ADD COLUMN offer_company_id INTEGER'); // Fixture exec() ignores ALTER TABLE.
$pdo->exec("CREATE TABLE offer_companies(id INTEGER PRIMARY KEY,name TEXT NOT NULL,number_prefix TEXT NOT NULL DEFAULT '',is_active INTEGER NOT NULL DEFAULT 1)");
$pdo->exec("INSERT INTO offer_companies(id,name) VALUES(5,'Muster Logistik GmbH')");
$pdo->exec('UPDATE offers SET offer_company_id=5 WHERE id=10');
// OfferCompanyService::ensureSchema() emits MySQL DDL outside transactions; inside one it only checks the table (SQLite fixture).
$pdo->beginTransaction();

$rows=acceptanceContactRows();
$plainRows=['blocks'=>array_values(array_filter($rows['blocks'],static fn(array $b):bool=>App\Services\OfferBlockEditorRegistry::kind($b)!=='acceptance_signature'))];
App\Services\OfferPdfPresentationService::prepareRows($pdo,$rows,10); // Warm unrelated presentation caches.
$before=$pdo->queryCount;App\Services\OfferPdfPresentationService::prepareRows($pdo,$plainRows,10);$withoutAcceptance=$pdo->queryCount-$before;
$before=$pdo->queryCount;$prepared=App\Services\OfferPdfPresentationService::prepareRows($pdo,$rows,10);$withAcceptance=$pdo->queryCount-$before;
$before=$pdo->queryCount;App\Services\OfferPdfPresentationService::acceptanceParty($pdo,10);$lookup=$pdo->queryCount-$before;
contactRoleAssert($withAcceptance-$withoutAcceptance<=$lookup,'Name lookup ran more than once per preparation.');
$acceptance=array_values(array_filter($prepared['blocks'],static fn(array $b):bool=>App\Services\OfferBlockEditorRegistry::kind($b)==='acceptance_signature'));
contactRoleAssert(count($acceptance)===1 && $acceptance[0][Signature::PARTY_KEY]==='Muster Logistik GmbH','Legacy rows lack the offering company name.');
$before=$pdo->queryCount;App\Services\OfferPdfPresentationService::prepareRows($pdo,$prepared,10);$repeated=$pdo->queryCount-$before;
$before=$pdo->queryCount;$structured=App\Views\OfferBlockRenderer::structuredHtml($acceptance[0],[]);$plain=App\Views\OfferBlockRenderer::structuredPlain($acceptance[0],[]);
contactRoleAssert($pdo->queryCount===$before,'Rendering made database queries.');
contactRoleAssert(str_contains($structured,'>Muster Logistik GmbH<') && str_contains($plain,'Muster Logistik GmbH:'),'Legacy renderers ignored the prepared name.');

foreach([101=>'annual',102=>'daily'] as $template=>$name){
    $offer['template_id']=$template;$offer['offer_company_id']=5;
    $settings=['margin_left'=>15,'margin_right'=>15,'margin_top'=>20,'margin_bottom'=>20,'font_family'=>'Helvetica','font_size_base'=>10,'font_size_heading'=>16];
    $pdf=App\Services\OfferPdfGenerationService::render($pdo,$offer,acceptanceContactRows(),$settings,null,104);
    contactRoleAssert(str_starts_with($pdf,'%PDF-'),'Actual mPDF output failed: '.$name);
    $text=$pdfText($pdf);
    contactRoleAssert(preg_match('/Kunde\s+Muster Logistik GmbH/',$text)===1,'mPDF signature lacks company name: '.$name);
    contactRoleAssert(preg_match('/Kunde\s+Mandant\b/',$text)===0,'mPDF signature kept generic label: '.$name);
    file_put_contents($out.'/party-offer-'.$name.'.pdf',$pdf);
}

// Without an offering company the existing signature company name applies.
$pdo->exec('UPDATE offers SET offer_company_id=NULL WHERE id=10');
$GLOBALS['blockDataTestSettings']['signature_company_name']='Signatur Firma GmbH'; // Fixture SettingsReader stub.
contactRoleAssert(App\Services\OfferPdfPresentationService::acceptanceParty($pdo,10)==='Signatur Firma GmbH','Fallback company name not used.');
$pdo->rollBack();

echo "PASS: company name in HTML/plain/native/mPDF (annual+daily), escaping, fallback, long names; queries prepare-time only (lookup {$lookup}; preparation +".($withAcceptance-$withoutAcceptance)." with signature block, +{$repeated} on repeated preparation, 0 while rendering).\n";
