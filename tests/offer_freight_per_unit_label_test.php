<?php
declare(strict_types=1);
/*
 * Checkbox „je Lademittel“ im Matrix-Editor (Nutzerentscheidungen 10.11.2026, _manual/frachtmatrix-je-lademittel.md):
 * nur Darstellung in der Zeilenbezeichnung („ab 11 EUP je EUP“), sichtbar bei Sendungspreis-Matrizen (Importbasis VP)
 * oder bereits markierten Zeilen; Import mit Sendungspreisen markiert „ab N“ automatisch. Preise, Mengen, Staffeln
 * und andere Bausteine bleiben unverändert. Synthetische Daten (SQLite-Bootstrap wie offer_freight_row_label_test.php).
 */
namespace App\Services { function redirect(string $url): never { throw new \PerUnitRedirect($url); } }
namespace {
require __DIR__.'/support/offer_freight_matrix_bootstrap.php';
final class PerUnitRedirect extends RuntimeException {}
use App\Services\FreightMatrixImportSelection as Import;
use App\Services\FreightMatrixShipmentTierService as Tier;
use App\Services\OfferFreightLoadingUnits as Units;
use App\Services\OfferFreightMatrixService as Matrix;
use App\Services\OfferFreightPdfDataService as Pdf;
use App\Services\OfferFreightRowLabelService as Label;
use App\Services\OfferFreightSaveService as Save;
use App\Views\OfferFreightPdfRenderer as Renderer;

// Hilfsfunktionen: Zusatz nur bei Mengenzeilen mit Lademittel, nie bei Gewicht, Lademeter, Komplett oder WP.
foreach ([['ab 11 Pal.',true,'ab 11 Pal. je Pal.'],['ab 11 Pal. je Pal.',true,'ab 11 Pal. je Pal.'],['ab 11 Pal. je Pal.',false,'ab 11 Pal.'],['bis 3 IBC',true,'bis 3 IBC je IBC'],
          ['1 EUP',true,'1 EUP je EUP'],['ab 11',true,'ab 11 je Lademittel'],['bis 50 kg',true,'bis 50 kg'],['0,5 LDM',true,'0,5 LDM'],['Komplett',true,'Komplett'],['WP',true,'WP']] as [$label,$on,$expected]) {
    orderingAssertSame($expected, Label::withPerUnit($label, $on), 'withPerUnit '.$label);
}
orderingAssertSame('ab 17 EUP je EUP', Label::display('17 EUP', 'ab 11 EUP je EUP'), 'Katalogänderung verliert Zusatz');
orderingAssertSame('ab 17 EUP', Label::display('17 EUP je EUP', 'ab 11 EUP'), 'Abgewählter Zusatz kehrt zurück');
orderingAssertSame('bis 3 Pal. je Pal.', Label::withPrefix('ab 3 Pal. je Pal.', 'bis'), 'Ab/Bis verliert Zusatz');
orderingAssertSame('ab 11 IBC je IBC', Units::rowLabel('ab 11 Pal. je Pal.', [['short_label'=>'IBC']], 'PAL'), 'Lademittel nicht wie definiert eingesetzt');
orderingAssertSame('ab 11 Pal. je Pal.', Units::rowLabel('ab 11 Pal. je Pal.', [], 'PAL'), 'Ohne Lademittelauswahl verändert');
// Nur Darstellung: Staffelauswertung unverändert.
foreach (['bis 3 Pal.','1 Pal.','ab 11 Pal.','Komplett'] as $label) {
    orderingAssertSame(Tier::definition($label), Tier::definition(Label::withPerUnit($label, true)), 'Staffel geändert: '.$label);
    orderingAssertSame(Tier::isBound($label), Tier::isBound(Label::withPerUnit($label, true)), 'Bindung geändert: '.$label);
}

// Import: Sendungspreise mit „ab 11 Pal.“ werden übernommen und markiert; Preis unverändert. Palettenpreise unverändert.
$table = "AT\tZone 1\tZone 2\nPLZ\t10\t20\n1 Pal.\t72,00\t80,00\n2 Pal.\t130,00\t150,00\nbis 10 Pal.\t500,00\t560,00\nab 11 Pal.\t45,00\t52,00";
$vp = Import::validate($table, 'VP');
contactRoleAssert(!empty($vp['ok']), 'VP-Import mit „ab“ abgelehnt: '.implode(' ', $vp['errors'] ?? []));
$last = end($vp['rows']);
orderingAssertSame(['ab 11 Pal. je Pal.', [1=>45.0, 2=>52.0], 'Preis je Lademittel ab der angegebenen Menge'], [$last['label'], $last['prices'], $last['info']], 'VP-„ab“-Zeile');
orderingAssertSame([[1=>72.0, 2=>80.0], [1=>130.0, 2=>150.0], [1=>500.0, 2=>560.0]], array_map(static fn(array $row): array => $row['prices'], array_slice($vp['rows'], 0, 3)), 'Übrige VP-Zeilen verändert');
$fp = Import::validate($table, 'FP');
orderingAssertSame('ab 11 Pal.', end($fp['rows'])['label'], 'FP-Import verändert');
contactRoleAssert(empty(Import::validate($table, 'PP')['ok']), 'PP mit „ab“ zugelassen');
$layout = (new App\Services\FreightMatrixLayoutImport(new App\Services\FreightMatrixAiGrid("\tZone 1\n\t10\n1 IBC\t70,00\nab 2 IBC\t40,00")))
    ->validate(['zones'=>[['header'=>'R1C2','cells'=>['R2C2']]],'rows'=>[['label'=>['R3C1'],'hint'=>null],['label'=>['R4C1'],'hint'=>null]],'prices'=>[['R3C2'],['R4C2']]], 'VP', 'postal');
contactRoleAssert(!empty($layout['ok']) && end($layout['rows'])['label'] === 'ab 2 IBC je IBC' && end($layout['rows'])['prices'] === [1=>40.0], 'Gemeinsame Prüfung: VP-„ab“ '.json_encode([$layout['errors'] ?? [], $layout['rows'] ?? []], JSON_UNESCAPED_UNICODE));

// Matrix-Editor: Speichern, Abwählen, ältere Formulare, ungültige Werte, PDF.
matrixStorageSeed(); $p=$contactPdo;
$p->query('ALTER TABLE freight_tariff_price_rows ADD COLUMN updated_at TEXT');
foreach ([[10,120],[10,220],[11,320],[10,0]] as [$offer,$block]) { Matrix::materialize($p,$offer,50,$block,77); }
$master=$p->query('SELECT * FROM freight_tariff_price_rows ORDER BY id')->fetchAll();
$others=$p->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id IS NULL OR block_instance_id<>120 ORDER BY id')->fetchAll();
$prices=$p->query('SELECT id,pallet_count,net_price,quantity,net_total FROM offer_freight_tariff_lines ORDER BY id')->fetchAll();
$readLabel=fn()=> $p->query('SELECT from_text FROM offer_freight_tariff_lines WHERE block_instance_id=120 AND price_row_id=701 LIMIT 1')->fetchColumn();
$post=static fn(array $extra): array => ['action'=>'save_offer_matrix','tariff_set_id'=>50,'offer_row_from'=>[701=>'1',702=>'0'],'offer_row_until'=>[701=>'0',702=>'0']]+$extra;
foreach ([[['offer_row_per_unit'=>[701=>'1',702=>'0']],'ab 1 EUP je EUP'],[[],'ab 1 EUP je EUP'],[['offer_row_per_unit'=>[701=>'bad']],'ab 1 EUP je EUP'],[['offer_row_per_unit'=>[701=>'0']],'ab 1 EUP'],[['offer_row_per_unit'=>[701=>'1']],'ab 1 EUP je EUP']] as [$extra,$expected]) {
    $_POST=$post($extra);
    try {(new Save())->handle($p,10,120,0);} catch(PerUnitRedirect $e) {}
    orderingAssertSame($expected,$readLabel(),'Gespeicherte Bezeichnung '.json_encode($extra));
}
$html=Renderer::html(Pdf::prepare(Pdf::customerMatrixRows($p,10,120,50),120));
// PDF (Nutzerentscheidung 10.11.2026): Bezeichnung fett, Zusatz klein/normal/grau ohne Umbruch.
contactRoleAssert(str_contains($html,'<strong>ab 1 EUP</strong>&nbsp;<span style="font-size:0.84em;font-weight:normal;color:#555;">je&nbsp;EUP</span>'),'PDF ohne „je EUP“');
contactRoleAssert(str_contains($html,'2 EUP') && !str_contains($html,'2 EUP je'),'Nicht markierte Zeile verändert');
Label::save($p,10,120,50,[701=>'0'],77,[701=>'1'],[701=>'1']);
orderingAssertSame('bis 1 EUP je EUP',$readLabel(),'Bis mit „je Lademittel“');
orderingAssertSame($prices,$p->query('SELECT id,pallet_count,net_price,quantity,net_total FROM offer_freight_tariff_lines ORDER BY id')->fetchAll(),'Mengen oder Preise verändert');
orderingAssertSame($master,$p->query('SELECT * FROM freight_tariff_price_rows ORDER BY id')->fetchAll(),'Zentraler Katalog verändert');
orderingAssertSame($others,$p->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id IS NULL OR block_instance_id<>120 ORDER BY id')->fetchAll(),'Anderer Baustein/Angebot verändert');
$_POST=['action'=>'renumber_offer_matrix_rows','tariff_set_id'=>50,'matrix_renumber_start'=>11];
try {(new Save())->handle($p,10,120,0);} catch(PerUnitRedirect $e) {}
contactRoleAssert(Label::isPerUnit((string)$readLabel()),'Umnummerieren verliert „je Lademittel“');

// Sichtbarkeit der Checkbox (Nutzerentscheidung 10.11.2026): immer wie Ab/Bis bei Mengenzeilen; nie bei Gewicht/Komplett.
$render=static function(string $label, string $basis): DOMXPath {
    $rowIdForEdit=701; $r=['row_label'=>$label]; $selectedSet=['tariff_basis'=>'PAL','import_price_basis'=>$basis];
    ob_start(); require __DIR__.'/../app/Views/offers/freight-row-label.php'; $html=ob_get_clean();
    $dom=new DOMDocument(); $dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING); return new DOMXPath($dom);
};
orderingAssertSame(1,$render('ab 11 Pal.','VP')->query('//input[@type="checkbox"][@data-per-unit]')->length,'VP ohne Checkbox');
orderingAssertSame(1,$render('ab 11 Pal.','FP')->query('//input[@data-per-unit]')->length,'FP ohne Checkbox');
orderingAssertSame(1,$render('ab 11 Pal.','')->query('//input[@data-per-unit]')->length,'Ohne Importbasis (z. B. Angebot 658) ohne Checkbox');
orderingAssertSame(1,$render('1 Pal.','')->query('//input[@data-per-unit][not(@checked)]')->length,'Mengenzeile ohne Checkbox');
$x=$render('ab 11 Pal. je Pal.','FP');
orderingAssertSame(1,$x->query('//input[@data-per-unit][@checked]')->length,'Markierte Zeile ohne abwählbare Checkbox');
orderingAssertSame('11 Pal.',$x->query('//input[@data-base-label]')->item(0)->getAttribute('data-base-label'),'Grundbezeichnung enthält Zusatz');
orderingAssertSame(' je Pal.',$x->query('//input[@data-base-label]')->item(0)->getAttribute('data-per-unit-suffix'),'Zusatz für Vorschau falsch');
orderingAssertSame(1,$x->query('//input[@type="hidden"][@name="offer_row_per_unit[701]"][@value="0"]')->length,'Abwahlwert fehlt');
orderingAssertSame(0,$render('bis 50 kg','VP')->query('//input[@data-per-unit]')->length,'Gewichtszeile mit Checkbox');
orderingAssertSame(0,$render('Komplett','VP')->query('//input[@type="checkbox"]')->length,'Komplettladung mit Checkbox');

echo "offer freight per-unit label test passed (Import VP „ab“, Editor speichern/abwählen/alte Formulare, PDF, Staffeln/Preise unverändert, Sichtbarkeit)\n";
}
