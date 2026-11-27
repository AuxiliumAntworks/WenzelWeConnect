<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';

use App\Services\OfferFreightPdfDataService as Data;
use App\Views\OfferFreightPdfRenderer as Renderer;
use App\Services\OfferPdfGenerationService as Generation;

$lines = [
    freightPdfLine(['row_label'=>'WP · FP','pallet_count'=>0,'price_row_id'=>702,'row_sort_order'=>2,'net_price'=>0]),
    freightPdfLine(['zone_id'=>802,'zone_number'=>2,'zone_sort_order'=>2,'zone_name'=>'Süd <B>','net_price'=>-10.25]),
    freightPdfLine(['net_price'=>1457.65]),
];
freightPdfInsert('freight_tariff_zone_plz_ranges',['zone_id'=>801,'country_code'=>'AT','plz_from'=>'80','plz_to'=>'85','label'=>'PLZ 80-85, 90-99, 100-199','sort_order'=>1]);
$basis = ['freight_matrix_basis_pallet_type_code'=>'EUP','freight_matrix_basis_pallet_type_name'=>'Europalette & Sonderformat',
    'freight_matrix_basis_pallet_length_cm'=>'120','freight_matrix_basis_pallet_width_cm'=>'80',
    'freight_matrix_basis_pallet_height_cm'=>'180','freight_matrix_basis_weight_from'=>'0','freight_matrix_basis_weight_to'=>'800',
    'freight_matrix_basis_stackable'=>'ja','freight_matrix_basis_description'=>'Grüße <script> & Åland'];
$prepared = Data::prepare($lines,120,$basis);
$originalPrepared = $prepared;
$html = Renderer::html($prepared);
foreach (['Europalette &amp; Sonderformat','Abmessungen: 120 × 80 cm','Palettenhöhe: 180 cm','Gewicht: 0–800 kg','Stapelbar: Ja',
    'Grüße &lt;script&gt; &amp; Åland','Zone 2','>Gebiet / PLZ<','>Süd &lt;B&gt;<','1.457,65','-10,25','0,00','80-85, 90-99<br>100-199'] as $text) {
    contactRoleAssert(str_contains($html,$text),'Matrix output lost expected content: '.$text);
}
contactRoleAssert(!str_contains($html,'WP = weitere Paletten'),'Retired automatic legend returned.');
// Nutzerauftrag 12.11.2026: Gebiets-Freitext steht nicht mehr im Zonenkopf.
contactRoleAssert(!str_contains($html,'Zone Süd'),'Free-text area still prefixed with Zone in the header.');
$dom = new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);$xpath = new DOMXPath($dom);
orderingAssertSame(0,$xpath->query('//script')->length,'Matrix description was not escaped.');
orderingAssertSame(['1','1.457,65','-10,25','WP','0,00','—'],array_map(static fn($node)=>trim($node->textContent),iterator_to_array($xpath->query('//tbody/tr[td/strong]/td'))),'Rows, prices, zero and missing-cell output changed.');
orderingAssertSame($originalPrepared,$prepared,'Renderer mutated prepared data.');
// Nutzerauftrag 25.11.2026: Zusatz hinter der Palettenhöhe, maskiert.
$notePrepared = $prepared;
$notePrepared['block_data'][\App\Services\FreightMatrixFormatService::PALLET_HEIGHT_NOTE_KEY] = '(maximal) <i>';
$noteHtml = Renderer::html($notePrepared);
contactRoleAssert(str_contains($noteHtml,'Palettenhöhe: 180 cm (maximal) &lt;i&gt;'),'Height note missing or unescaped in matrix PDF.');
foreach ([null, ''] as $emptyNote) {
    $notePrepared['block_data'][\App\Services\FreightMatrixFormatService::PALLET_HEIGHT_NOTE_KEY] = $emptyNote;
    orderingAssertSame($html,Renderer::html($notePrepared),'Empty height note changed the matrix PDF.');
}

// Descriptions copied from the tariff editor can contain Editor.js instead of plain text.
$editorPrepared = $prepared;
$editorPrepared['block_data']['freight_matrix_basis_description'] = json_encode([
    'time'=>1779796028545,'version'=>'2.31.6',
    'blocks'=>[['id'=>'empty','type'=>'paragraph','data'=>['text'=>'<br>']]],
], JSON_THROW_ON_ERROR);
$emptyDescription = $prepared;
$emptyDescription['block_data']['freight_matrix_basis_description'] = '';
orderingAssertSame(Renderer::html($emptyDescription),Renderer::html($editorPrepared),'Empty editor description leaked JSON or added empty output.');
$editorPrepared['block_data']['freight_matrix_basis_description'] = json_encode(['blocks'=>[
    ['type'=>'paragraph','data'=>['text'=>'<b>Nur Österreich</b><br>Termin &amp; Aviso']],
    ['type'=>'paragraph','data'=>['text'=>'Fracht &lt; 3 &amp; Åland']],
]], JSON_THROW_ON_ERROR);
$editorOriginal = $editorPrepared;
$editorHtml = Renderer::html($editorPrepared);
contactRoleAssert(str_contains($editorHtml,"Nur Österreich<br />\nTermin &amp; Aviso"),'Editor text or line breaks were lost.');
contactRoleAssert(str_contains($editorHtml,'Fracht &lt; 3 &amp; Åland'),'Editor text was not escaped.');
contactRoleAssert(!str_contains($editorHtml,'"blocks"') && !str_contains($editorHtml,'<script>'),'Editor metadata or executable markup leaked.');
orderingAssertSame($editorOriginal,$editorPrepared,'Description rendering mutated the saved content.');
orderingAssertSame('<p class="muted">Keine Frachtkosten-Matrix vorhanden.</p>',Renderer::html(Data::prepare([])),'Empty matrix placeholder changed.');
orderingAssertSame(['AT','EUP, Gewicht: 800 kg','Abmessungen: 120 × 80 cm'],Renderer::metaLines(['Zonenmodell: hidden','AT','Lademittel: EUP','Gewicht: 800 kg','Abmessungen: 120 × 80 cm']),'Native metadata line order changed.');

// A renderer must remain usable with no database connection or catalog reads.
$guard = new class extends PDO {
    public int $calls = 0;
    public function __construct() { parent::__construct('sqlite::memory:'); }
    public function prepare(string $query, array $options = []): PDOStatement|false { $this->calls++; throw new LogicException('Renderer queried the database.'); }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false { $this->calls++; throw new LogicException('Renderer queried the database.'); }
};
$property = new ReflectionProperty(App\Core\Database::class,'pdo');$property->setValue(null,$guard);
try {
    orderingAssertSame($html,Renderer::html($prepared),'Rendering changed after disconnecting the database.');
    orderingAssertSame(0,$guard->calls,'Renderer attempted a hidden database read.');
} finally { $property->setValue(null,$contactPdo); }

// Compile the real offer pipeline with a broad multi-page matrix.
$grid = freightPdfGrid(10,120);
$block = freightPdfBlock(120,10,$basis);
$pdf = Generation::render($contactPdo,pdfGenerationTestOffer(),['blocks'=>[$block],'freight'=>$grid],['font_family'=>'dejavusans'],null,104);
contactRoleAssert(str_starts_with($pdf,'%PDF-'),'Wide matrix did not compile to PDF.');
$reader = new Mpdf\Mpdf();
$pages = $reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($pdf));
contactRoleAssert($pages>=3,'Large matrix stopped spanning multiple pages.');
echo "offer freight PDF renderer test passed\n";
