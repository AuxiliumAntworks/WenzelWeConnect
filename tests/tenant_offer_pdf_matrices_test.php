<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
function matrixAssert(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$stand=['tenant_id'=>1,'offer_id'=>7,'design'=>['tenant_id'=>1,'values'=>App\Tenancy\TenantDesignCatalog::defaults()],
 'parties'=>['recipient'=>['id'=>9,'name'=>'Synthetic customer']],
 'content'=>['offer'=>['id'=>7,'tenant_id'=>1,'customer_id'=>9],
 'offer_block_instances'=>[['id'=>2,'offer_id'=>7,'is_enabled'=>1]],
 'offer_freight_matrices'=>[['id'=>3,'offer_id'=>7,'block_instance_id'=>2,'name'=>'Fracht <Test>','price_basis'=>'PAL','load_unit_code'=>'EUP','load_unit_name'=>'Europalette','currency'=>'EUR']],
 'offer_freight_matrix_rows'=>[['id'=>11,'offer_matrix_id'=>3,'row_label'=>'1 EUP','sort_order'=>1],['id'=>12,'offer_matrix_id'=>3,'row_label'=>'2 EUP','sort_order'=>2]],
 'offer_freight_matrix_cells'=>[
 ['offer_matrix_id'=>3,'offer_matrix_row_id'=>11,'zone_no'=>1,'zone_label'=>'Nord','price'=>'1457.65','currency'=>'EUR'],
 ['offer_matrix_id'=>3,'offer_matrix_row_id'=>11,'zone_no'=>2,'zone_label'=>'Süd','price'=>'0.00','currency'=>'EUR'],
 ['offer_matrix_id'=>3,'offer_matrix_row_id'=>12,'zone_no'=>1,'zone_label'=>'Nord','price'=>'-10.25','currency'=>'EUR']]]];
// Any accidental global read must fail this test, including caught attempts.
$guard=new class extends PDO {public int $calls=0; public function __construct(){}
 public function prepare(string $query,array $options=[]):PDOStatement|false{$this->calls++;throw new LogicException('Live database read');}
 public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$this->calls++;throw new LogicException('Live database read');}};
$property=new ReflectionProperty(App\Core\Database::class,'pdo');$property->setValue(null,$guard);
$renderer=new App\Tenancy\TenantOfferPdfMatrices();$result=$renderer->render($stand);$html=$result[3]['html'];
foreach(['1.457,65','0,00','-10,25','—','1 EUP','2 EUP'] as $text)matrixAssert(str_contains($html,$text),'Missing matrix content: '.$text);
matrixAssert(!str_contains($html,'<h3>')&&!str_contains($html,'Währung:'),'Matrix adds a heading or currency line absent from the existing PDF');
matrixAssert($guard->calls===0,'Renderer accessed database');
$mutated=$stand;$mutated['catalogs']['tariff_children']=[999=>['prices'=>[['price'=>999999]]]];
matrixAssert($renderer->render($mutated)===$result,'Catalog price changed offer matrix');
$basis=$stand;$basis['content']['offer_block_instances'][0]['data_json']=json_encode(['freight_matrix_basis_weight_to'=>'800','freight_matrix_assistant_length_cm'=>'120','freight_matrix_assistant_width_cm'=>'80']);
$basisHtml=$renderer->render($basis)[3]['html'];
matrixAssert(str_contains($basisHtml,'800 kg')&&str_contains($basisHtml,'120 × 80 cm'),'Saved block basis ignored');
// Nutzerauftrag 25.11.2026: Zusatz zur Palettenhöhe auch im Mandanten-PDF.
$note=$stand;$note['content']['offer_block_instances'][0]['data_json']=json_encode(['freight_matrix_basis_pallet_height_cm'=>'200','freight_matrix_basis_pallet_height_note'=>'(maximal)']);
matrixAssert(str_contains($renderer->render($note)[3]['html'],'Palettenhöhe: 200 cm (maximal)'),'Tenant PDF lost the height note');
$note['content']['offer_block_instances'][0]['data_json']=json_encode(['freight_matrix_basis_pallet_height_cm'=>'200']);
$noNoteHtml=$renderer->render($note)[3]['html'];
matrixAssert(str_contains($noNoteHtml,'Palettenhöhe: 200 cm')&&!str_contains($noNoteHtml,'(maximal)'),'Tenant PDF printed a note that was never saved');
$description=$stand;
$description['content']['offer_freight_matrices'][0]['description']=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<br>']]]]);
matrixAssert($renderer->render($description)===$result,'Empty stored editor description leaked into tenant PDF');
$description['content']['offer_freight_matrices'][0]['description']=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Nur Österreich<br>Mit Aviso']]]]);
$descriptionHtml=$renderer->render($description)[3]['html'];
matrixAssert(str_contains($descriptionHtml,"Nur Österreich<br />\nMit Aviso"),'Stored editor description lost text or line breaks');
matrixAssert($guard->calls===0,'Editor description accessed live database');
$disabled=$stand;$disabled['content']['offer_block_instances'][0]['is_enabled']=0;
matrixAssert($renderer->render($disabled)===[],'Disabled block rendered');
foreach(['foreign','row','duplicate','missing_price','currency','label','schema','tenant','json'] as $case){
 $bad=$stand;
 if($case==='foreign')$bad['content']['offer_freight_matrices'][0]['offer_id']=99;
 if($case==='row')$bad['content']['offer_freight_matrix_cells'][0]['offer_matrix_row_id']=99;
 if($case==='duplicate')$bad['content']['offer_freight_matrix_cells'][]=$bad['content']['offer_freight_matrix_cells'][0];
 if($case==='missing_price')$bad['content']['offer_freight_matrix_cells'][0]['price']=null;
 if($case==='currency')$bad['content']['offer_freight_matrix_cells'][0]['currency']='USD';
 if($case==='label')$bad['content']['offer_freight_matrix_cells'][2]['zone_label']='Other';
 if($case==='tenant')$bad['content']['offer_freight_matrices'][0]['tenant_id']=2;
 if($case==='json')$bad['content']['offer_block_instances'][0]['data_json']='broken';
 if($case==='schema')unset($bad['content']['offer_freight_matrix_rows']);
 try{$renderer->render($bad);throw new RuntimeException('Invalid matrix accepted: '.$case);}catch(DomainException){}
}
// Selection must use the newest direct saved matrix, not a newer unassigned tariff copy.
$versions=$stand;
$versions['content']['offer_freight_matrices'][0]['updated_at']='2026-09-20 10:00:00';
$new=$versions['content']['offer_freight_matrices'][0];$new['id']=4;$new['updated_at']='2026-09-21 10:00:00';
$versions['content']['offer_freight_matrices'][]=$new;
foreach($stand['content']['offer_freight_matrix_rows'] as $row){$row['id']+=100;$row['offer_matrix_id']=4;$versions['content']['offer_freight_matrix_rows'][]=$row;}
foreach($stand['content']['offer_freight_matrix_cells'] as $cell){$cell['offer_matrix_id']=4;$cell['offer_matrix_row_id']+=100;$cell['price']='2345.67';$versions['content']['offer_freight_matrix_cells'][]=$cell;}
$unlinked=$new;$unlinked['id']=5;$unlinked['block_instance_id']=null;$unlinked['source_tariff_set_id']=99;$unlinked['updated_at']='2026-09-22 10:00:00';
$versions['content']['offer_freight_matrices'][]=$unlinked;
$versions['content']['offer_block_instances'][0]['data_json']='{"tariff_set_id":99}';
$original=$versions;$chosen=$renderer->renderForBlocks($versions,[2]);
matrixAssert(array_keys($chosen)===[4]&&str_contains($chosen[4]['html'],'2.345,67'),'Latest direct matrix not selected');
matrixAssert($versions===$original,'Selection mutated captured stand');
$versions['content']['offer_freight_matrices'][0]['updated_at']=$new['updated_at'];
matrixAssert(array_keys($renderer->renderForBlocks($versions,[2]))===[4],'Equal-time ID tie break changed');
$fallback=$stand;$fallback['content']['offer_freight_matrices'][0]['block_instance_id']=null;$fallback['content']['offer_freight_matrices'][0]['source_tariff_set_id']=99;
$fallback['content']['offer_block_instances'][0]['data_json']='{"tariff_set_id":99}';
matrixAssert($renderer->renderForBlocks($fallback,[2])[3]['block_instance_id']===2,'Legacy saved matrix not associated');
$ambiguous=$fallback;$ambiguous['content']['offer_block_instances'][]=['id'=>8,'offer_id'=>7,'is_enabled'=>1,'data_json'=>'{"tariff_set_id":99}'];
$other=$stand;$other['content']['offer_block_instances'][]=['id'=>8,'offer_id'=>7,'is_enabled'=>1];
$matrix=$stand['content']['offer_freight_matrices'][0];$matrix['id']=6;$matrix['block_instance_id']=8;$other['content']['offer_freight_matrices'][]=$matrix;
foreach($stand['content']['offer_freight_matrix_rows'] as $row){$row['id']+=200;$row['offer_matrix_id']=6;$other['content']['offer_freight_matrix_rows'][]=$row;}
foreach($stand['content']['offer_freight_matrix_cells'] as $cell){$cell['offer_matrix_id']=6;$cell['offer_matrix_row_id']+=200;$other['content']['offer_freight_matrix_cells'][]=$cell;}
matrixAssert(array_keys($renderer->renderForBlocks($other,[8,2]))===[6,3],'Caller document order lost');
foreach([[$ambiguous,[2,8]],[$stand,[2,2]],[$stand,[999]]] as [$bad,$order]){
 try{$renderer->renderForBlocks($bad,$order);throw new RuntimeException('Invalid selection accepted');}catch(DomainException){}
}
$brokenLatest=$versions;$brokenLatest['content']['offer_freight_matrix_cells'][3]['price']=null;
try{$renderer->renderForBlocks($brokenLatest,[2]);throw new RuntimeException('Invalid newest matrix fell back to older prices');}catch(DomainException){}
$disabled=$stand;$disabled['content']['offer_block_instances'][0]['is_enabled']=0;
matrixAssert($renderer->renderForBlocks($disabled,[2])===[],'Disabled selection rendered');
matrixAssert($guard->calls===0,'Selection accessed live database');
echo "Matrix selection: direct/latest/ID priority, explicit order, legacy association, ambiguity, disabled blocks and no old-price fallback passed.\n";
$structured=$stand;
$structured['structure_rules']=App\Services\OfferStructureService::defaultRules();
$structured['content']['offer_block_instances'][0]['block_code']='freight.matrix';
$structured['content']['offer_block_instances'][]=['id'=>1,'offer_id'=>7,'block_code'=>'logistics.services','is_enabled'=>1,'sort_order'=>1];
$structured['content']['offer_block_instances'][0]['structure_parent_id']=1;
matrixAssert(array_keys($renderer->renderForStructure($structured))===[3],'Canonical structure not connected to matrices');
matrixAssert($guard->calls===0,'Structure/matrix pipeline queried database');
if($path=getenv('TENANT_MATRIX_TEST_PDF')){
 $layout=(new App\Tenancy\TenantOfferPdfLayout())->build($stand);
 $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-matrix-mpdf']);
 $pdf->WriteHTML($layout['css'],Mpdf\HTMLParserMode::HEADER_CSS);$pdf->WriteHTML($html);$pdf->Output($path,'F');
}
echo "Tenant saved matrices: own prices, zero/missing cells, negative values, references, currencies, disabled blocks and zero database reads passed.\n";
