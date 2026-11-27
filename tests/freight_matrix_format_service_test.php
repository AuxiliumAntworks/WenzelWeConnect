<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';

use App\Services\FreightMatrixFormatService as Format;
use App\Services\FreightMatrixParser as Parser;
use App\Views\OfferFreightPdfRenderer as Renderer;

foreach ([[null,''],['',''],[0,''],[-1,''],['180','180 cm'],['180,25','180,25 cm'],['180.004','180 cm'],[' nach Absprache ','nach Absprache']] as [$input,$expected]) {
    orderingAssertSame($expected,Format::palletHeightLabel($input),'Height display or legacy free-text handling changed.');
}
foreach ([[120,80,'120 × 80 cm'],['120,5','80.25','120,50 × 80,25 cm'],[null,80,'Breite 80 cm'],[120,'','Länge 120 cm'],[-1,'x',''],['120 cm',80,'Breite 80 cm']] as [$length,$width,$expected]) {
    orderingAssertSame($expected,Format::palletDimensionsLabel($length,$width),'Dimension normalization, rounding or partial dimensions changed.');
}
foreach (['1','YES',' ja ','true','Y'] as $value) { orderingAssertSame('ja',Format::stackableLabel($value),'Positive stackability alias changed.'); }
foreach (['0','NO',' nein ','false','N'] as $value) { orderingAssertSame('nein',Format::stackableLabel($value),'Negative stackability alias changed.'); }
orderingAssertSame('auf Anfrage',Format::stackableLabel(' auf Anfrage '),'Unknown stackability label was discarded.');
foreach ([['','',''],['','800','0–800 kg'],['100','','100– kg'],['0,5','800.25','0,50–800,25 kg'],['ca. 10','20','ca. 10–20 kg']] as [$from,$to,$expected]) {
    orderingAssertSame($expected,Format::basisWeightLabel(['freight_matrix_basis_weight_from'=>$from,'freight_matrix_basis_weight_to'=>$to]),'Weight range formatting changed.');
}
$group = ['pallet'=>'Global pallet','weight'=>'999 kg','pallet_height'=>'999 cm','dimensions'=>'999 × 999 cm'];
orderingAssertSame(['Lademittel: Global pallet'],Format::basisMeta([],$group),'Missing offer measures were filled from group metadata.');
orderingAssertSame([],Format::basisMeta([],$group,false),'Disabled pallet fallback was ignored.');
$basis = ['freight_matrix_basis_pallet_type_name'=>'Europalette Angebot','freight_matrix_basis_pallet_length_cm'=>'120',
    'freight_matrix_basis_pallet_width_cm'=>'80','freight_matrix_basis_pallet_height_cm'=>'180',
    'freight_matrix_basis_weight_to'=>'800','freight_matrix_basis_stackable'=>'ja'];
orderingAssertSame(['Lademittel: Europalette Angebot','Gewicht: 0–800 kg','Abmessungen: 120 × 80 cm','Palettenhöhe: 180 cm','Stapelbar: Ja'],Format::basisMeta($basis,$group),'Matrix metadata precedence or order changed.');

// Nutzerauftrag 25.11.2026: Zusatz zur Palettenhöhe.
$noteKey = Format::PALLET_HEIGHT_NOTE_KEY;
orderingAssertSame('(maximal)',Format::palletHeightNoteFormValue([]),'Missing note is not prefilled.');
orderingAssertSame('(maximal)',Format::palletHeightNoteFormValue([$noteKey=>null]),'Reset note is not prefilled.');
orderingAssertSame('',Format::palletHeightNoteFormValue([$noteKey=>'']),'Deliberately empty note was prefilled.');
orderingAssertSame('bis 2 m',Format::palletHeightNoteFormValue([$noteKey=>" bis\n 2  m "]),'Note not normalized to one line.');
orderingAssertSame('',Format::palletHeightNote(['x']),'Non-scalar note accepted.');
orderingAssertSame(100,mb_strlen(Format::palletHeightNote(str_repeat('ä',150))),'Note length not limited by characters.');
orderingAssertSame('180 cm',Format::basisPalletHeightLabel($basis),'Missing note changed existing height output.');
orderingAssertSame('180 cm (maximal)',Format::basisPalletHeightLabel($basis+[$noteKey=>'(maximal)']),'Note not appended behind height.');
orderingAssertSame('',Format::basisPalletHeightLabel([$noteKey=>'(maximal)']),'Note printed without height.');
orderingAssertSame(['Lademittel: Europalette Angebot','Gewicht: 0–800 kg','Abmessungen: 120 × 80 cm','Palettenhöhe: 180 cm (maximal)','Stapelbar: Ja'],Format::basisMeta($basis+[$noteKey=>'(maximal)'],$group),'basisMeta lost the height note.');

orderingAssertSame([''],Renderer::plzLines(' '),'Empty PLZ text changed.');
orderingAssertSame(['0010-0019, 0020','0030-0039'],Renderer::plzLines('0010-0019, 0020, 0030-0039'),'PLZ wrapping split ranges or removed leading zeros.');
orderingAssertSame(['Österreich','Grüße'],Renderer::plzLines('Österreich, Grüße',10),'PLZ wrapping counts UTF-8 bytes instead of characters.');
orderingAssertSame(['0001','0002','0003'],Renderer::plzLines("0001\r\n\r0002<br />0003"),'Historical line-break forms changed.');
orderingAssertSame(['00001-99999'],Renderer::plzLines('00001-99999',3),'An indivisible range was split.');
orderingAssertSame("0001\n0002",Renderer::plzText('0001, 0002',5),'Native PDF PLZ line separator changed.');
orderingAssertSame('Grüße &amp; Süd<br>&lt;b&gt;0001&lt;/b&gt;',Renderer::plzHtml('Grüße & Süd<br><b>0001</b>'),'PLZ HTML escaping or break conversion changed.');

foreach ([[null,null],['',null],['  ',null],['0',0.0],['125,5',125.5],['-2.25',-2.25],['historisch',0.0]] as [$input,$expected]) {
    orderingAssertSame($expected,Parser::decimalOrNull($input),'Legacy matrix decimal conversion changed.');
}
orderingAssertSame('Absenderbereich → Empfängerbereich',Format::generatedZoneModelName('',''),'Default zone-model name changed.');
orderingAssertSame('Graz → Österreich & Süd · 3 Zonen',Format::generatedZoneModelName(' Graz ','Österreich & Süd',3),'Generated zone-model name lost Unicode or zone count.');
orderingAssertSame('Absender → Empfänger',Format::generatedMatrixName([]),'Empty matrix name fallback changed.');
orderingAssertSame('AT → Süd · 2 Zonen · Europalette · 0–800 kg · Höhe 180,25 cm · nicht stapelbar',Format::generatedMatrixName(
    ['country_code'=>'at','country_scope'=>'Süd','pallet_type_name'=>'Europalette','max_weight_to_kg'=>'800','pallet_height_cm'=>'180,25','stackable'=>'no'],[],2
),'Generated matrix name precedence or legacy number text changed.');
orderingAssertSame('Graz → Wien · Kiste · 100–offen kg · stapelbar',Format::generatedMatrixName(
    ['country_code'=>'DE','pallet_type_name'=>'Global pallet'],['origin_label'=>'Graz','destination_label'=>'Wien','load_unit_name'=>'Kiste','weight_from'=>'100','stackable'=>'ja']
),'Offer basis name values did not override catalog defaults.');
echo "freight matrix format service test passed\n";
