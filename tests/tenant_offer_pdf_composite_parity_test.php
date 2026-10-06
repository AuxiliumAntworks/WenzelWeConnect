<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_settings_parity_test.php';
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';

// Two independent saved offer matrices, a service table, customer terms and contact group.
// All data is synthetic. Compare the actual legacy and captured full-document paths.
$variant=$argv[2]??'standard';
contactRoleAssert(in_array($variant,['standard','long','breaks'],true),'Unknown composite fixture');
$test=$stand;unset($test['sha256']);
$contactPdo->query('ALTER TABLE offers ADD COLUMN tenant_id INTEGER');
$contactPdo->exec('UPDATE offers SET tenant_id=7 WHERE id=10');
$contactPdo->exec('CREATE TABLE tenant_internal_contacts(tenant_id INTEGER,contact_id INTEGER)');
$contactPdo->exec('INSERT INTO tenant_internal_contacts SELECT 7,id FROM wenzel_contacts WHERE is_active=1');
App\Services\OfferContactSchemaService::ensureAreaRoles($contactPdo);
$blocks=[pdfGenerationTestRows()['blocks'][0],
 pdfDocumentTestBlock('logistics.services','Logistik','logistics_group',[],['id'=>100,'offer_id'=>10,'sort_order'=>10]),
];
foreach([120,220] as $i=>$id){
 $data=['freight_matrix_basis_pallet_length_cm'=>'120','freight_matrix_basis_pallet_width_cm'=>'80','post_content'=>'Ende Matrix '.($i+1).'.'];
 $blocks[]=pdfDocumentTestBlock('freight.table','Frachtkosten '.($i+1),'freight_table',$data,['id'=>$id,'offer_id'=>10,'sort_order'=>20+$i,'structure_parent_id'=>100,'content'=>'Preise Matrix '.($i+1).'.']);
 freightPdfMatrix($i+1,10,$id,0,['zone_model_id'=>null,'name'=>'Gespeicherte Matrix '.($i+1)]);
 for($r=1;$r<=($variant==='long'?50:11);$r++){
  $rowId=($i+1)*1000+$r;
  freightPdfInsert('offer_freight_matrix_rows',['id'=>$rowId,'offer_matrix_id'=>$i+1,'row_label'=>$r.' EUP','pallet_count'=>$r,'sort_order'=>$r]);
  for($z=1;$z<=5;$z++)freightPdfCell($i+1,$rowId,$z,($i+1)*100+$r*2+$z/100,0,'Zone '.$z);
 }
}
$blocks[]=pdfDocumentTestBlock('custom.table','Zusatzleistungen','table',['table_headers'=>['Leistung','Preis'],'table_rows'=>[['Aviso','EUR 12,50'],['Wartezeit','EUR 45,00']]],['id'=>300,'offer_id'=>10,'sort_order'=>30]);
$blocks[]=pdfDocumentTestBlock('terms.conditions','Offertbedingungen','free_text',[],['id'=>400,'offer_id'=>10,'sort_order'=>40,'content'=>pdfGenerationTestText('Dieses synthetische Angebot gilt bis zum vereinbarten Datum.')]);
$blocks[]=pdfDocumentTestBlock('wenzel.contact_group','Kontakt','contact_group',['page_break_mode'=>$variant==='breaks'?'before_after':'none'],['id'=>500,'offer_id'=>10,'sort_order'=>50]);
foreach(['wenzel.contact_placeholder','wenzel.contact_persons_placeholder','wenzel.booking_contact_placeholder'] as $i=>$code)$blocks[]=pdfDocumentTestBlock($code,['Unternehmen','Ansprechpartner','Auftragskontakt'][$i],'contact_placeholder',[],['id'=>501+$i,'offer_id'=>10,'sort_order'=>51+$i,'structure_parent_id'=>500]);
$contactPdo->exec('DELETE FROM offer_block_instances WHERE offer_id=10');
$q=$contactPdo->prepare('INSERT INTO offer_block_instances(id,offer_id,block_code,title,content,data_json,is_enabled,sort_order) VALUES(?,10,?,?,?,?,1,?)');
foreach($blocks as $b)$q->execute([$b['id'],$b['block_code'],$b['title'],$b['content']??'',$b['data_json'],$b['sort_order']??1]);
$test['content']['offer_block_instances']=$blocks;
foreach($test['content']['offer_block_instances'] as &$b)$b['config_json']=json_encode($b['config_json']);unset($b);
foreach(['offer_freight_matrices','offer_freight_matrix_rows','offer_freight_matrix_cells','offer_contact_assignments'] as $table)$test['content'][$table]=$contactPdo->query('SELECT * FROM '.$table.($table==='offer_contact_assignments'?' WHERE offer_id=10':''))->fetchAll();
$test['structure']=(new App\Tenancy\TenantOfferPdfStructure())->build($test);
$test['company_contact']=['tenant_id'=>7]+App\Services\OfferContactDataService::companyData(['id'=>10]);
$test['warehouse_catalog']=['tenant_id'=>7,'definitions'=>App\Services\OfferWarehouseCatalogService::moduleDefinitions(),'locations'=>[],'storage_types'=>[],'services'=>[]];
$test['payment_terms']=['tenant_id'=>7,'offer_id'=>10,'customer_id'=>10,'values'=>App\Services\OfferPaymentTermsService::snapshot($contactPdo,10)];
$contactPdo->beginTransaction();
try{$test['matrix_labels']=(new App\Tenancy\TenantOfferPdfMatrixLabels())->capture($contactPdo,$test);$test['contact_presentation']=(new App\Tenancy\TenantOfferPdfContactPresentation())->capture($contactPdo,$test);}finally{$contactPdo->rollBack();}
$rows=['blocks'=>App\Services\OfferBlockOrderingService::prepareInstances($blocks),'freight'=>[]];
$rows=App\Services\OfferContactPresentationService::prepareRows($contactPdo,$rows,10);
$legacy=App\Views\OfferContentRenderer::normalizePageBreakHtml(App\Views\OfferPdfDocumentRenderer::bodyHtml($offer,$rows,$settings,null));
$legacy=preg_replace('~(?:\s*<!--WENZEL_PDF_PAGEBREAK-->\s*)+$~','',$legacy);
$before=$contactPdo->queryCount;
$actual=(new App\Tenancy\TenantOfferPdfDocument())->compose($test)['body_html'];
contactRoleAssert($contactPdo->queryCount===$before,'Composite rendering queried live data');
if($output){
 foreach(['legacy'=>$legacy,'tenant'=>$actual] as $kind=>$html)file_put_contents($output.'/composite-'.$variant.'-'.$kind.'.html',$html);
 $reference=App\Services\OfferPdfGenerationService::render($contactPdo,$offer,$rows,$settings,null,null);
 $test['sha256']=hash('sha256',json_encode($test,JSON_THROW_ON_ERROR));
 $before=$contactPdo->queryCount;
 $candidate=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-composite-parity'))->render($test);
 contactRoleAssert($contactPdo->queryCount===$before,'Composite PDF queried live data');
 foreach(['legacy'=>$reference,'tenant'=>$candidate] as $kind=>$bytes)file_put_contents($output.'/composite-'.$variant.'-'.$kind.'.pdf',$bytes);
}
contactRoleAssert($legacy===$actual,'Full composite document differs: '.$variant);
foreach(['Preise Matrix 1.','Ende Matrix 1.','Preise Matrix 2.','Ende Matrix 2.','102,01','202,01','Aviso','Kundenspezifische Zahlungsbedingungen:'] as $needle)contactRoleAssert(substr_count($actual,$needle)===1,'Missing or duplicated content: '.$needle);
echo 'PASS composite '.$variant.': full document HTML parity and no live render reads.'.PHP_EOL;
