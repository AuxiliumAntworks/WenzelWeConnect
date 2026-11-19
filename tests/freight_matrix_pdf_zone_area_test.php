<?php
declare(strict_types=1);
// Nutzerauftrag 12.11.2026 (Anlass Angebot 686): Kopfzeile „Zone <Nummer>“, Gebiets-Freitext
// in der zweiten Zeile im PLZ-Stil („Gebiet“, „PLZ“, „Gebiet / PLZ“), alle PDF-Vorlagen inkl. Notfall-PDF.
namespace App\Services {
    final class OfferPdfDataService { public static function rows(...$args): array { return $GLOBALS['zoneAreaNativeRows']; } }
}
namespace {
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';
use App\Pdf\SimplePdf;
use App\Views\FreightMatrixPdfHeaders as Headers;

// 1. Gemeinsame Darstellungsregel.
$zone = static fn(int $no, string $label, string $plz = ''): array => ['zone_number'=>$no,'label'=>$label,'plz'=>$plz];
orderingAssertSame('Graz', Headers::zoneArea($zone(1,'Graz'),'PAL'), 'Freitext nicht erkannt.');
orderingAssertSame('Zone 1', Headers::zoneHeading($zone(1,'Graz'),'PAL'), 'Kopf nicht „Zone <Nummer>“.');
orderingAssertSame('Zone 2', Headers::zoneHeading($zone(2,'Steiermark, Rest'),'FP'), 'Kopf mit Komma-Freitext falsch.');
orderingAssertSame('', Headers::zoneArea($zone(3,'Zone 3'),'PAL'), '„Zone 3“ ist kein Freitext.');
orderingAssertSame('Zone 3', Headers::zoneHeading($zone(3,'Zone 3'),'PAL'), '„Zone 3“ verändert.');
orderingAssertSame('Zone 1 Nord', Headers::zoneHeading($zone(1,'Zone 1 Nord'),'PAL'), 'Name mit „Zone“ verändert.');
orderingAssertSame('Zone 4', Headers::zoneHeading($zone(4,'4'),'PAL'), 'Reine Zahl verändert.');
orderingAssertSame('', Headers::zoneArea($zone(4,'4'),'PAL'), 'Reine Zahl als Freitext gewertet.');
orderingAssertSame('Zone Graz', Headers::zoneHeading($zone(0,'Graz'),'PAL'), 'Ohne Zonennummer muss die bisherige Ausgabe bleiben.');
foreach (['PARCEL_COUNTRIES','IBC_DESTINATIONS',App\Services\FreightMatrixPalletToll::BASIS] as $basis) {
    orderingAssertSame('Deutschland', Headers::zoneHeading($zone(1,'Deutschland'),$basis), 'Sonderform verändert: '.$basis);
    orderingAssertSame('', Headers::zoneArea($zone(1,'Deutschland'),$basis), 'Sonderform mit Gebiet: '.$basis);
}
orderingAssertSame(null, Headers::areaRow([$zone(1,'Zone 1'),$zone(2,'Zone 2')],'PAL',false), 'Leere zweite Zeile erzeugt.');
orderingAssertSame(['label'=>'PLZ','cells'=>[['80-85'],[]]], Headers::areaRow([$zone(1,'Zone 1','80-85'),$zone(2,'Zone 2')],'PAL',false), 'Reine PLZ-Zeile verändert.');
orderingAssertSame(['label'=>'Gebiet','cells'=>[['Graz'],['Kärnten','Burgenland','Wien']]], Headers::areaRow([$zone(1,'Graz'),$zone(2,'Kärnten, Burgenland, Wien')],'PAL',false), 'Gebietszeile falsch.');
orderingAssertSame(['label'=>'Gebiet / PLZ','cells'=>[['Graz','80-85'],[]]], Headers::areaRow([$zone(1,'Graz','80-85'),$zone(2,'Zone 2')],'PAL',false), 'Gebiet und PLZ nicht in derselben Zelle.');
orderingAssertSame(['label'=>'PLZ','cells'=>[['80-85']]], Headers::areaRow([$zone(1,'bis 50 kg','80-85')],'PAL',true), 'Gewichtsspalten dürfen kein Gebiet erhalten.');
orderingAssertSame(null, Headers::areaRow([$zone(1,'bis 50 kg')],'PAL',true), 'Gewichtsspalten ohne PLZ erzeugen eine Zeile.');

// 2. Matrix wie Angebot 686 (5 Freitext-Zonen, keine PLZ, 10 Zeilen) durch die echte Datenaufbereitung.
$areas = ['Graz','Steiermark, Rest','Kärnten, Burgenland, Wien','NÖ, OÖ, SBG','Tirol, Vorarlberg'];
$lines = [];
for ($r=1; $r<=10; $r++) foreach ($areas as $i=>$area) {
    $lines[] = freightPdfLine(['zone_id'=>0,'zone_number'=>$i+1,'zone_name'=>$area,'zone_sort_order'=>$i+1,
        'price_row_id'=>7100+$r,'row_sort_order'=>$r,'pallet_count'=>$r,'customer_matrix_row_label'=>$r.' EUP','net_price'=>40+$r*10+$i]);
}
$prepared = App\Services\OfferFreightPdfDataService::prepare($lines,120);
$html = App\Views\OfferFreightPdfRenderer::html($prepared);
$dom = new DOMDocument(); $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR|LIBXML_NOWARNING); $xpath = new DOMXPath($dom);
$headRows = $xpath->query('//thead/tr[th]');
orderingAssertSame(['EU','Zone 1','Zone 2','Zone 3','Zone 4','Zone 5'], array_map(static fn($n)=>trim($n->textContent), iterator_to_array($xpath->query('th',$headRows->item(0)))), 'Zonenkopf falsch.');
$areaCells = iterator_to_array($xpath->query('th',$headRows->item(1)));
orderingAssertSame('Gebiet', trim($areaCells[0]->textContent), 'Zeilentitel „Gebiet“ fehlt.');
orderingAssertSame('Graz', trim($areaCells[1]->textContent), 'Freitext nicht in zweiter Zeile.');
contactRoleAssert(str_contains($html,'>Steiermark<br>Rest<'), 'Freitext „Steiermark, Rest“ nicht wie PLZ umbrochen.');
contactRoleAssert(str_contains($html,'>Kärnten<br>Burgenland<br>Wien<'), 'Freitext nicht wie PLZ umbrochen.');
contactRoleAssert(str_contains($areaCells[1]->getAttribute('style'),'color:#555;font-size:8.5pt'), 'Freitext nicht im PLZ-Stil.');
contactRoleAssert(!str_contains($html,'Zone Graz'), 'Freitext noch im Zonenkopf.');

// 3. Echte PDFs: mPDF (alle Vorlagen nutzen matrix-pdf.php) und Notfall-PDF.
$out = getenv('ZONE_AREA_PDF_DIR') ?: sys_get_temp_dir().'/zone-area-pdf'; if (!is_dir($out)) mkdir($out,0700,true);
require_once dirname(__DIR__).'/vendor/autoload.php';
$mpdf = new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','margin_left'=>15,'margin_right'=>15,'margin_top'=>20,'margin_bottom'=>20,'default_font'=>'dejavusans','default_font_size'=>10]);
$css = App\Views\OfferPdfDocumentRenderer::styles(['font_family'=>'dejavusans','font_size_base'=>10,'font_size_heading'=>16]);
$mpdf->WriteHTML('<style>'.$css.'</style>'.$html);
$mpdf->Output($out.'/mpdf.pdf','F');

$pdo=$contactPdo;$offer=pdfGenerationTestOffer();$id=10;
$marginLeft=$marginRight=15;$marginTop=$marginBottom=20;
$pdfFontFamily='Helvetica';$pdfFontSizeBase=10;$pdfFontSizeHeading=16;
$GLOBALS['zoneAreaNativeRows']=['blocks'=>[freightPdfBlock()],'freight'=>$lines];
$source=file_get_contents(__DIR__.'/../app/Services/OfferPdfService.php');
$start=strpos($source,'$renderNativePdf = static function()');$end=strpos($source,'        // Wichtig: Die ursprüngliche Angebotsformatierung',$start);
eval('namespace App\\Services; use App\\Pdf\\SimplePdf; '.substr($source,$start,$end-$start));
file_put_contents($out.'/native.pdf',$renderNativePdf());

$words = static function(string $file): array {
    $output=[]; exec('pdftotext -bbox '.escapeshellarg($file).' -', $output, $status);
    contactRoleAssert($status===0,'PDF nicht lesbar: '.$file);
    $xml=new DOMDocument(); $xml->loadXML(implode("\n",$output)); $result=[];
    foreach($xml->getElementsByTagName('word') as $w) $result[]=['text'=>$w->textContent,'x'=>(float)$w->getAttribute('xMin'),'y'=>(float)$w->getAttribute('yMin')];
    return $result;
};
foreach (['mpdf','native'] as $kind) {
    $ws = $words($out.'/'.$kind.'.pdf');
    $find = static function(string $text) use ($ws): array { foreach ($ws as $w) if ($w['text']===$text) return $w; throw new RuntimeException('Wort fehlt: '.$text); };
    $zoneYs = array_map(static fn($w)=>round($w['y'],1), array_values(array_filter($ws, static fn($w)=>$w['text']==='Zone')));
    contactRoleAssert(count($zoneYs)===5 && count(array_unique($zoneYs))===1, $kind.': fünf Zonenköpfe in einer Zeile erwartet.');
    $gebiet = $find('Gebiet'); $graz = $find('Graz');
    contactRoleAssert(abs($gebiet['x']-15*72/25.4) < 0.3, $kind.': „Gebiet“ nicht am linken Rand.');
    contactRoleAssert(abs($graz['y']-$gebiet['y']) < 1.0 && $graz['y'] > $zoneYs[0], $kind.': Gebiet nicht in der zweiten Zeile.');
    contactRoleAssert($find('50,00')['y'] > $graz['y'], $kind.': Preise nicht unter der Gebietszeile.');
}
echo "Matrix-Zonengebiet: Regel, Sonderformen, Gewichtsspalten, Gebiet/PLZ, mPDF und Notfall-PDF passed\n";
}
