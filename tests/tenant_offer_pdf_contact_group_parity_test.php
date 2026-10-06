<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_settings_parity_test.php';
use App\Services\OfferContactAssignmentService as Assignments;
use App\Services\OfferContactPresentationService as Presentation;
use App\Services\OfferBlockOrderingService as Ordering;
use App\Tenancy\TenantOfferPdfContactPresentation as Capture;
use App\Tenancy\TenantOfferPdfContactOutput as Output;
$contactCase=$argv[2]??'complete';
contactRoleAssert(in_array($contactCase,['complete','missing_children','suppressed','roles','standalone','flow','custom_order','long','warehouse','hidden_lead','offer_roles','multiple','disabled_child'],true),'Unknown contact case');
$contactPdo->query('ALTER TABLE offers ADD COLUMN tenant_id INTEGER');
$contactPdo->exec('UPDATE offers SET tenant_id=7 WHERE id=10');
$contactPdo->exec('CREATE TABLE tenant_internal_contacts(tenant_id INTEGER,contact_id INTEGER)');
$contactPdo->exec('INSERT INTO tenant_internal_contacts SELECT 7,id FROM wenzel_contacts WHERE is_active=1');
$contactPdo->exec('DELETE FROM offer_contact_assignments WHERE offer_id=10');
$contactPdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_pdf,show_on_offer) VALUES(10,1,'processor',1,1),(10,3,'dispatcher',0,0)");
$contactPdo->exec('UPDATE wenzel_contact_departments SET order_mail_contact_id=6 WHERE id=10');
App\Services\OfferContactSchemaService::ensureAreaRoles($contactPdo);
$company=App\Services\OfferContactDataService::companyData(['id'=>10]);
$test=$stand;unset($test['sha256']);
$test['content']['offer_contact_assignments']=$contactPdo->query('SELECT * FROM offer_contact_assignments WHERE offer_id=10')->fetchAll();
$test['parties']['internal_contacts']=[];
foreach($contactPdo->query('SELECT wc.*,ca.name area_name,ca.sort_order area_sort,cd.name department_name,cd.sort_order department_sort FROM wenzel_contacts wc LEFT JOIN wenzel_contact_areas ca ON ca.id=wc.area_id LEFT JOIN wenzel_contact_departments cd ON cd.id=wc.department_id WHERE wc.is_active=1') as $person)$test['parties']['internal_contacts'][(int)$person['id']]=$person;
$test['company_contact']=['tenant_id'=>7]+$company;
$test['warehouse_catalog']=['tenant_id'=>7,'definitions'=>App\Services\OfferWarehouseCatalogService::moduleDefinitions(),'locations'=>[],'storage_types'=>[],'services'=>[]];
$group=pdfDocumentTestBlock('wenzel.contact_group','Kontakt','contact_group',[],['id'=>101,'offer_id'=>10,'display_number'=>'1','sort_order'=>10]);
$children=[];
foreach(['wenzel.contact_placeholder','wenzel.contact_persons_placeholder','wenzel.booking_contact_placeholder'] as $i=>$code){
 $children[]=pdfDocumentTestBlock($code,['Unternehmen','Ansprechpartner','Auftragskontakt'][$i],'contact_placeholder',[],['id'=>102+$i,'offer_id'=>10,'structure_parent_id'=>101,'display_number'=>'1.'.($i+1),'sort_order'=>20+$i]);
}
if($contactCase==='flow')$group['data_json']=json_encode(['page_break_mode'=>'before_after']);
if($contactCase==='roles')$children[1]['data_json']=json_encode(['contact_output_roles'=>['processor'=>0,'sales'=>0,'dispatcher'=>1,'area_lead'=>0]]);
if($contactCase==='long'){
 $contactPdo->exec("UPDATE wenzel_contacts SET name='Ausführlicher synthetischer Ansprechpartner für internationale Transportkoordination',function_title='Koordination von internationalen Transporten und mehrsprachiger Kundenbetreuung',phone='+43 316 000000',mobile='+43 664 000000' WHERE id=1");
 $children[2]['data_json']=json_encode(['booking_intro_text'=>str_repeat('Synthetischer Hinweis zur Beauftragung. ',40),'booking_footer_text'=>'<p><strong>Hinweis</strong>: Kontakt vor Abholung.</p>']);
}
if($contactCase==='offer_roles'){
 if(!App\Core\DatabaseSchema::hasColumn($contactPdo,'offers','contact_pdf_roles_json'))$contactPdo->query('ALTER TABLE offers ADD COLUMN contact_pdf_roles_json TEXT');
 $contactPdo->exec("UPDATE offers SET contact_pdf_roles_json='{\"processor\":0,\"dispatcher\":1,\"area_lead\":0}' WHERE id=10");
}
if($contactCase==='hidden_lead')$contactPdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_pdf,show_on_offer) VALUES(10,4,'area_lead',0,0)");
$rows=['blocks'=>array_merge([$group],$children),'freight'=>[]];
if(in_array($contactCase,['missing_children','suppressed','disabled_child'],true))$rows['blocks']=[$group];
if($contactCase==='suppressed'){
 $group['data_json']=json_encode(['contact_child_suppressed_sources'=>['contact_persons','booking_contact']]);$rows['blocks']=[$group];
}
if($contactCase==='multiple'){
 foreach($rows['blocks'] as $b){$b['id']+=100;if(isset($b['structure_parent_id']))$b['structure_parent_id']+=100;$b['sort_order']+=100;$rows['blocks'][]=$b;}
}
if($contactCase==='standalone'){
 $rows['blocks']=$children;foreach($rows['blocks'] as $i=>&$block){unset($block['structure_parent_id']);$block['display_number']=(string)($i+1);}unset($block);
}
if(in_array($contactCase,['custom_order','standalone'],true)){
 foreach($test['structure_rules'] as &$rule){
  if($contactCase==='custom_order'&&$rule['area_key']==='contact_booking')$rule['sort_order']=1;
  if($contactCase==='standalone'&&str_starts_with($rule['area_key'],'contact_'))$rule['parent_key']='';
 }unset($rule);
 $q=$contactPdo->prepare('UPDATE offer_structure_rules SET parent_key=?,sort_order=? WHERE area_key=?');
 foreach($test['structure_rules'] as $rule)$q->execute([$rule['parent_key'],$rule['sort_order'],$rule['area_key']]);
 $test['structure_rules']=array_values(App\Services\OfferStructureService::rules(true));

}
$contactPdo->exec('DELETE FROM offer_block_instances WHERE offer_id=10');
$q=$contactPdo->prepare('INSERT INTO offer_block_instances(id,offer_id,block_code,data_json,is_enabled,sort_order) VALUES(?,?,?,?,1,?)');
foreach($rows['blocks'] as $b)$q->execute([$b['id'],10,$b['block_code'],$b['data_json'],$b['sort_order']]);
if($contactCase==='disabled_child')$contactPdo->exec("INSERT INTO offer_block_instances(id,offer_id,block_code,is_enabled,sort_order) VALUES(110,10,'wenzel.contact_persons_placeholder',0,30)");
if($contactCase==='warehouse')$q->execute([109,10,'warehouse.logistics',json_encode(['warehouse_order_email'=>'warehouse@example.test','warehouse_location'=>'Graz']),99]);
$test['content']['offer_block_instances']=$rows['blocks'];
foreach($test['content']['offer_block_instances'] as &$b)$b['config_json']=json_encode($b['config_json']);unset($b);
foreach($contactPdo->query('SELECT wc.*,ca.name area_name,ca.sort_order area_sort,cd.name department_name,cd.sort_order department_sort FROM wenzel_contacts wc LEFT JOIN wenzel_contact_areas ca ON ca.id=wc.area_id LEFT JOIN wenzel_contact_departments cd ON cd.id=wc.department_id WHERE wc.is_active=1') as $person)$test['parties']['internal_contacts'][(int)$person['id']]=$person;
if($contactCase==='standalone'){
 try{(new App\Tenancy\TenantOfferPdfStructure())->build($test);throw new RuntimeException('Unparented contact children silently discarded');}catch(DomainException){}
 echo 'PASS: unparented contact children remain explicitly unsupported; not silently discarded.'.PHP_EOL;return;
}
$test['structure']=(new App\Tenancy\TenantOfferPdfStructure())->build($test);
$capture=static function(array $input)use($contactPdo):array{
 $contactPdo->beginTransaction();try{return(new Capture())->capture($contactPdo,$input);}finally{$contactPdo->rollBack();}
};
$beforeChanges=(int)$contactPdo->query('SELECT total_changes()')->fetchColumn();
$test['contact_presentation']=$capture($test);
contactRoleAssert((int)$contactPdo->query('SELECT total_changes()')->fetchColumn()===$beforeChanges,'Contact capture wrote or repaired data');
$rows['blocks']=Ordering::prepareInstances($rows['blocks']);
$rows=Presentation::prepareRows($contactPdo,$rows,10);
$expected=App\Views\OfferContentRenderer::normalizePageBreakHtml(App\Views\OfferPdfDocumentRenderer::bodyHtml($offer,$rows,$settings,null));
$expected=preg_replace('~(?:\s*<!--WENZEL_PDF_PAGEBREAK-->\s*)+$~','',$expected);
$before=$contactPdo->queryCount;$actual=(new App\Tenancy\TenantOfferPdfDocument())->compose($test)['body_html'];
contactRoleAssert($before===$contactPdo->queryCount,'Captured contact rendering read live data');
if($actual!==$expected){file_put_contents(sys_get_temp_dir().'/contact-expected.html',$expected);file_put_contents(sys_get_temp_dir().'/contact-actual.html',$actual);}
contactRoleAssert($actual===$expected,'Contact group/full document differs: '.$contactCase);
if($output){
 $test['sha256']=hash('sha256',json_encode($test,JSON_THROW_ON_ERROR));
 $reference=App\Services\OfferPdfGenerationService::render($contactPdo,$offer,$rows,$settings,null,null);
 $before=$contactPdo->queryCount;$candidate=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-contact-group-parity'))->render($test);
 contactRoleAssert($before===$contactPdo->queryCount,'Captured contact PDF read live data');
 foreach(['legacy'=>$reference,'tenant'=>$candidate] as $name=>$bytes)file_put_contents($output.'/contact-'.$contactCase.'-'.$name.'.pdf',$bytes);
 unset($test['sha256']);
}
$initial=$test['contact_presentation'];$contactPdo->exec("UPDATE wenzel_contacts SET email='changed@example.test' WHERE id=6");
contactRoleAssert($capture($test)!==$initial,'Department mail drift not captured');
contactRoleAssert((new App\Tenancy\TenantOfferPdfDocument())->compose($test)['body_html']===$actual,'Frozen document changed after live contact update');
$contactPdo->exec('DELETE FROM tenant_internal_contacts WHERE contact_id=6');
try{$capture($test);throw new RuntimeException('Foreign department mailbox accepted');}catch(DomainException){}
$bad=$test;$bad['contact_presentation']['tenant_id']=9;
try{(new Output())->prepare($bad,$test['structure']['blocks']);throw new RuntimeException('Foreign captured contacts accepted');}catch(DomainException){}
echo 'PASS contact group '.$contactCase.': full HTML parity, read-only capture, captured rendering and department mailbox boundary.'.PHP_EOL;
