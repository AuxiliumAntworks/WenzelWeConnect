<?php
declare(strict_types=1);
namespace App\Services { function redirect(string $url): never { throw new \RowLabelRedirect($url); } }
namespace {
require __DIR__.'/support/offer_freight_matrix_bootstrap.php';
final class RowLabelRedirect extends RuntimeException {}
use App\Services\OfferFreightRowLabelService as Label;
use App\Services\OfferFreightMatrixService as Matrix;
use App\Services\OfferFreightPdfDataService as Pdf;
use App\Services\OfferFreightSaveService as Save;
use App\Views\OfferFreightPdfRenderer as Renderer;
matrixStorageSeed(); $p=$contactPdo;
$p->query('ALTER TABLE freight_tariff_price_rows ADD COLUMN updated_at TEXT');
foreach ([[10,120],[10,220],[11,320],[10,0]] as [$offer,$block]) { Matrix::materialize($p,$offer,50,$block,77); }
$master=$p->query('SELECT * FROM freight_tariff_price_rows ORDER BY id')->fetchAll();
$others=$p->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id IS NULL OR block_instance_id<>120 ORDER BY id')->fetchAll();
$prices=$p->query('SELECT id,pallet_count,net_price,quantity,net_total FROM offer_freight_tariff_lines ORDER BY id')->fetchAll();
foreach (['save_offer_matrix','save_offer_matrix_and_close'] as $action) {
 $_POST=['action'=>$action,'tariff_set_id'=>50,'offer_row_from'=>[701=>'1',702=>'0',711=>'1']];
 try {(new Save())->handle($p,10,120,0);} catch(RowLabelRedirect $e) {}
 orderingAssertSame(['ab 1 EUP'], $p->query('SELECT DISTINCT from_text FROM offer_freight_tariff_lines WHERE block_instance_id=120 AND price_row_id=701')->fetchAll(PDO::FETCH_COLUMN),'Saved prefix missing or doubled');
 $rows=Pdf::customerMatrixRows($p,10,120,50);
 $html=Renderer::html(Pdf::prepare($rows,120));
 contactRoleAssert(str_contains($html,'ab 1 EUP'),'PDF/catalog overlay lost prefix');
 contactRoleAssert(str_contains($html,'2 EUP'),'Unselected label changed');
 contactRoleAssert(strpos($html,'ab 1 EUP') < strpos($html,'2 EUP'),'Quantity prefix changed PDF row order');
}
orderingAssertSame($prices,$p->query('SELECT id,pallet_count,net_price,quantity,net_total FROM offer_freight_tariff_lines ORDER BY id')->fetchAll(),'Label changed quantities or prices');
orderingAssertSame($master,$p->query('SELECT * FROM freight_tariff_price_rows ORDER BY id')->fetchAll(),'Central catalog changed');
orderingAssertSame($others,$p->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id IS NULL OR block_instance_id<>120 ORDER BY id')->fetchAll(),'Another block/offer/unlinked row changed');
$_POST=['action'=>'save_offer_matrix','tariff_set_id'=>50];
try {(new Save())->handle($p,10,120,0);} catch(RowLabelRedirect $e) {}
orderingAssertSame('ab 1 EUP',$p->query('SELECT from_text FROM offer_freight_tariff_lines WHERE block_instance_id=120 AND price_row_id=701 LIMIT 1')->fetchColumn(),'Old open form reset prefix');
Label::save($p,10,120,50,[701=>['invalid'],702=>'yes'],77);
orderingAssertSame('ab 1 EUP',$p->query('SELECT from_text FROM offer_freight_tariff_lines WHERE block_instance_id=120 AND price_row_id=701 LIMIT 1')->fetchColumn(),'Malformed field changed prefix');
$_POST=['action'=>'save_offer_matrix','tariff_set_id'=>50,'offer_row_from'=>[701=>'0']];
try {(new Save())->handle($p,10,120,0);} catch(RowLabelRedirect $e) {}
contactRoleAssert(!str_contains(Renderer::html(Pdf::prepare(Pdf::customerMatrixRows($p,10,120,50),120)),'ab 1 EUP'),'Unchecked prefix persisted');
foreach ([['11 EUP',true,'ab 11 EUP'],['ab 11 EUP',false,'11 EUP'],['Ab 1,5 LDM',true,'ab 1,5 LDM'],['ab ab 11 EUP',true,'ab 11 EUP'],['',true,'']] as [$label,$flag,$expected]) { orderingAssertSame($expected,Label::withFrom($label,$flag),'Prefix normalization'); }
orderingAssertSame('ab 17 EUP',Label::display('17 EUP','ab 11 EUP'),'Catalog rename lost prefix');
orderingAssertSame('17 EUP',Label::display('17 EUP','11 EUP'),'Unmarked label changed');
$p->beginTransaction(); Label::save($p,10,120,50,[701=>'1'],77);$p->rollBack();
orderingAssertSame('1 EUP',$p->query('SELECT from_text FROM offer_freight_tariff_lines WHERE block_instance_id=120 AND price_row_id=701 LIMIT 1')->fetchColumn(),'Caller rollback failed');
// Empty legacy labels fall back to the linked row, without changing its quantity.
$p->exec("UPDATE offer_freight_tariff_lines SET from_text='' WHERE block_instance_id=120 AND price_row_id=701");
Label::save($p,10,120,50,[701=>'1'],77);
orderingAssertSame('ab 1 EUP',$p->query('SELECT from_text FROM offer_freight_tariff_lines WHERE block_instance_id=120 AND price_row_id=701 LIMIT 1')->fetchColumn(),'Empty legacy label fallback failed');
// Explicit upper-bound flag follows the same persisted offer-label workflow.
$readLabel=fn()=> $p->query('SELECT from_text FROM offer_freight_tariff_lines WHERE block_instance_id=120 AND price_row_id=701 LIMIT 1')->fetchColumn();
$p->exec("UPDATE offer_freight_tariff_lines SET from_text='1 EUP' WHERE block_instance_id=120 AND price_row_id=701");
foreach ([['0','1','bis 1 EUP'],['1','0','ab 1 EUP'],['0','0','1 EUP'],['0','1','bis 1 EUP']] as [$from,$until,$expected]) {
 $_POST=['action'=>'save_offer_matrix','tariff_set_id'=>50,'offer_row_from'=>[701=>$from],'offer_row_until'=>[701=>$until]];
 try {(new Save())->handle($p,10,120,0);} catch(RowLabelRedirect $e) {}
 orderingAssertSame($expected,$readLabel(),'Saved upper/from/unset state');
 $pdfRows=Pdf::customerMatrixRows($p,10,120,50);
 $html=Renderer::html(Pdf::prepare($pdfRows,120));
 contactRoleAssert(str_contains($html,$expected),'PDF lost explicit upper prefix');
 contactRoleAssert(strpos($html,$expected)<strpos($html,'2 EUP'),'bis prefix changed numerical sort');
}
foreach ([[[701=>'1'],[701=>'1']],[[701=>'0'],[701=>['bad']]],[[701=>'0'],'bad'],[[701=>'0'],null],[[701=>'1'],null],[null,[701=>'1']]] as [$from,$until]) {
 Label::save($p,10,120,50,$from,77,$until);
 orderingAssertSame('bis 1 EUP',$readLabel(),'Invalid or older form changed upper prefix');
}
$p->beginTransaction();Label::save($p,10,120,50,[701=>'0'],77,[701=>'0']);$p->rollBack();
orderingAssertSame('bis 1 EUP',$readLabel(),'Upper prefix rollback failed');
orderingAssertSame('bis 17 EUP',Label::display('17 EUP','bis 1 EUP'),'Catalog rename lost bis prefix');
orderingAssertSame('3 Pal.',Label::display('bis 3 Pal.','3 Pal.'),'Explicitly unchecked imported prefix reappeared');
orderingAssertSame('bis 3 Pal.',Label::display('bis 3 Pal.',''),'Unmaterialized imported prefix disappeared');
foreach (['Komplettladung','Komplett','WP'] as $label) {
 $p->prepare('UPDATE freight_tariff_price_rows SET row_label=? WHERE id=701')->execute([$label]);
 Label::save($p,10,120,50,[701=>'0'],77,[701=>'0']);
 orderingAssertSame('bis 1 EUP',$readLabel(),'Full load or WP row accepted quantity prefix');
 $r=['row_label'=>$label];ob_start();require __DIR__.'/../app/Views/offers/freight-row-label.php';$control=ob_get_clean();
 contactRoleAssert(!str_contains($control,'type="checkbox"'),'Full load/WP has quantity controls');
}
$p->exec("UPDATE freight_tariff_price_rows SET row_label='bis 3 Pal.' WHERE id=701");
$p->exec("UPDATE offer_freight_tariff_lines SET from_text='bis 3 Pal.' WHERE block_instance_id=120 AND price_row_id=701");
Label::save($p,10,120,50,[701=>'0'],77,[701=>'0']);orderingAssertSame('3 Pal.',$readLabel(),'Imported prefix cannot be unchecked');
Label::save($p,10,120,50,[701=>'0'],77,[701=>'1']);orderingAssertSame('bis 3 Pal.',$readLabel(),'Imported prefix cannot be restored');
orderingAssertSame($prices,$p->query('SELECT id,pallet_count,net_price,quantity,net_total FROM offer_freight_tariff_lines ORDER BY id')->fetchAll(),'Upper prefix changed quantities/prices');
orderingAssertSame($others,$p->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id IS NULL OR block_instance_id<>120 ORDER BY id')->fetchAll(),'Upper prefix affected another scope');

$p->exec("UPDATE freight_tariff_price_rows SET row_label='1 EUP' WHERE id=701");
Label::save($p,10,120,50,[701=>'1'],77,[701=>'0']);
$_POST=['action'=>'renumber_offer_matrix_rows','tariff_set_id'=>50,'matrix_renumber_start'=>11];
try {(new Save())->handle($p,10,120,0);} catch(RowLabelRedirect $e) {}
$renumbered=$p->query('SELECT from_text FROM offer_freight_tariff_lines WHERE block_instance_id=120 AND price_row_id=701 LIMIT 1')->fetchColumn();
contactRoleAssert(Label::isFrom($renumbered),'Renumbering lost prefix');
$rowIdForEdit=701;$r=['row_label'=>'ab 11 EUP "<script>'];
ob_start();require __DIR__.'/../app/Views/offers/freight-row-label.php';$control=ob_get_clean();
$dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$control,LIBXML_NOERROR|LIBXML_NOWARNING);$xpath=new DOMXPath($dom);
orderingAssertSame(0,$xpath->query('//script')->length,'Row label markup escaped incorrectly');
orderingAssertSame(1,$xpath->query('//input[@type="checkbox"][@checked]')->length,'Saved prefix was not checked');
// Ab, Bis und „je Lademittel“ (Nutzerentscheidung 10.11.2026: immer wie Ab/Bis) senden je einen Abwahlwert.
orderingAssertSame(3,$xpath->query('//input[@type="hidden"][@value="0"]')->length,'Unchecked value missing');

echo "offer freight row label test passed (ab/bis, persistence, PDF, scope, malformed/legacy forms, rollback)\n";
}
