<?php
declare(strict_types=1);
ob_start();require dirname(__DIR__,2).'/tools/local-test/prepare-tenant-operations.php';ob_end_clean();
$action=$argv[1]??'';$key=$argv[2]??'';
if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new RuntimeException('Synthetic key required');
$name='LOCAL-OFFER-CUSTOMER-'.$key;
if($action==='setup'){
 $pdo->beginTransaction();
 $pdo->prepare("INSERT INTO customers(name,main_customer_number,status,created_at,updated_at) VALUES(?,?,'active',NOW(),NOW())")->execute([$name,'TEST-'.$key]);$customer=(int)$pdo->lastInsertId();
 // Shared test customer intentionally has no tenant-specific commercial profile.
 $pdo->prepare("INSERT INTO customer_contacts(customer_id,first_name,last_name,email,created_at,updated_at) VALUES(?,'Synthetic','Offer Contact','offer-test@example.invalid',NOW(),NOW())")->execute([$customer]);$contact=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO wenzel_contacts(name,email,is_active,is_processor,created_at,updated_at) VALUES(?, 'processor@example.invalid',1,1,NOW(),NOW())")->execute(['LOCAL-PROCESSOR-'.$key]);$processor=(int)$pdo->lastInsertId();
 $pdo->prepare('INSERT INTO tenant_internal_contacts VALUES(1,?)')->execute([$processor]);
 $pdo->prepare("INSERT INTO offer_companies(name,number_prefix,service_scope,is_active,created_at,updated_at) VALUES(?,?,'all',1,NOW(),NOW())")->execute(['LOCAL-OFFER-COMPANY-'.$key,'T'.substr($key,0,12)]);$company=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) VALUES('company',?,1)")->execute([$company]);
 $pdo->commit();echo json_encode(compact('customer','contact','processor','company'));
 }elseif($action==='prepare_pdf'){
 spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$file=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require_once $file;}});
 $s=$pdo->prepare('SELECT o.id FROM offers o JOIN customers c ON c.id=o.customer_id WHERE c.name=? ORDER BY o.id LIMIT 1');$s->execute([$name]);$id=(int)$s->fetchColumn();
 $snapshot=new App\Tenancy\TenantOfferContentSnapshot($pdo);$before=$snapshot->fingerprint(1,$id);
 $prepared=(new App\Tenancy\TenantOfferPdfPreparation($pdo))->capture(1,1,$id);
 if($before!==$snapshot->fingerprint(1,$id)||$pdo->inTransaction())throw new RuntimeException('PDF preparation modified content or leaked transaction');
 if(count($prepared['content']['offer_freight_matrix_cells'])!==1||$prepared['tenant_id']!==1)throw new RuntimeException('Incomplete PDF preparation');
 $denied=static function(callable $fn):void{try{$fn();}catch(DomainException){return;}throw new RuntimeException('Unsafe PDF input accepted');};
 $prepare=fn()=>(new App\Tenancy\TenantOfferPdfPreparation($pdo))->capture(1,1,$id);
 $denied(fn()=>(new App\Tenancy\TenantOfferPdfPreparation($pdo))->capture(1,2,$id));
 $q=$pdo->prepare('SELECT contact_id FROM offer_contact_assignments WHERE offer_id=? LIMIT 1');$q->execute([$id]);$internal=(int)$q->fetchColumn();
 if(!$internal)throw new RuntimeException('Missing assigned contact');
 foreach(['area_name','area_sort','department_name','department_sort'] as $field)if(!array_key_exists($field,$prepared['parties']['internal_contacts'][$internal]))throw new RuntimeException('Contact grouping not captured');
 $pdo->prepare('DELETE FROM tenant_internal_contacts WHERE tenant_id=1 AND contact_id=?')->execute([$internal]);
 try{$denied($prepare);}finally{$pdo->prepare('INSERT INTO tenant_internal_contacts VALUES(1,?)')->execute([$internal]);}
 // Signature values must be frozen alongside contact identity and change the fingerprint.
 $originalSignature=$prepared['parties']['internal_contacts'][$internal]['signature_text'];
 $originalHeight=$prepared['parties']['internal_contacts'][$internal]['signature_height_mm'];
 try{
  $pdo->prepare('UPDATE wenzel_contacts SET signature_text=?,signature_height_mm=? WHERE id=?')->execute(['SYNTHETIC PDF SIGNATURE',12,$internal]);
  $signatureStand=$prepare();
  if($signatureStand['sha256']===$prepared['sha256']||$signatureStand['parties']['internal_contacts'][$internal]['signature_text']!=='SYNTHETIC PDF SIGNATURE'||(float)$signatureStand['parties']['internal_contacts'][$internal]['signature_height_mm']!==12.0)throw new RuntimeException('Signature not captured in PDF stand');
  if($prepared['parties']['internal_contacts'][$internal]['signature_text']!==$originalSignature)throw new RuntimeException('Earlier signature stand mutated');
 }finally{$pdo->prepare('UPDATE wenzel_contacts SET signature_text=?,signature_height_mm=? WHERE id=?')->execute([$originalSignature,$originalHeight,$internal]);}
 // Resolved values, not just IDs, belong to the captured PDF fingerprint.
 if(isset($prepared['parties']['customer']['internal_note'])||isset($prepared['parties']['company']['letterhead_path']))throw new RuntimeException('Private fields or file paths exposed in display projection');
 $savedEmail=$prepared['parties']['internal_contacts'][$internal]['email'];
 try{
  $pdo->prepare('UPDATE wenzel_contacts SET email=? WHERE id=?')->execute(['changed-pdf@example.invalid',$internal]);
  $changed=$prepare();
  if($changed['sha256']===$prepared['sha256']||$changed['parties']['internal_contacts'][$internal]['email']!=='changed-pdf@example.invalid')throw new RuntimeException('Contact change missing from PDF snapshot');
  if($prepared['parties']['internal_contacts'][$internal]['email']!==$savedEmail)throw new RuntimeException('Captured contact mutated');
 }finally{$pdo->prepare('UPDATE wenzel_contacts SET email=? WHERE id=?')->execute([$savedEmail,$internal]);}
 $pdo->prepare("INSERT INTO wenzel_contacts(name,email,is_active,created_at,updated_at) VALUES(?,'unassigned@example.invalid',1,NOW(),NOW())")->execute(['LOCAL-UNASSIGNED-PDF-'.$key]);$unassigned=(int)$pdo->lastInsertId();
 try{
  $pdo->prepare('INSERT INTO tenant_internal_contacts VALUES(1,?)')->execute([$unassigned]);
  if(isset($prepare()['parties']['internal_contacts'][$unassigned]))throw new RuntimeException('Unassigned internal contact was included');
 }finally{
  $pdo->prepare('DELETE FROM tenant_internal_contacts WHERE contact_id=?')->execute([$unassigned]);
  $pdo->prepare('DELETE FROM wenzel_contacts WHERE id=?')->execute([$unassigned]);
 }
 $originalAddress=$prepared['content']['offer']['customer_address_id']??null;
 $pdo->prepare("INSERT INTO customer_addresses(customer_id,address_type,label,name,street,zip,city,country_code,created_at,updated_at) VALUES(?,'branch','Synthetic PDF branch','Branch recipient','Teststrasse 1','1010','Wien','AT',NOW(),NOW())")->execute([(int)$prepared['content']['offer']['customer_id']]);$branch=(int)$pdo->lastInsertId();
 try{
  $pdo->prepare('UPDATE offers SET customer_address_id=? WHERE id=?')->execute([$branch,$id]);
  $branchPdf=$prepare();
  if($branchPdf['parties']['recipient']['name']!=='Branch recipient'||$branchPdf['parties']['recipient']['street']!=='Teststrasse 1'||$branchPdf['parties']['customer']['id']!==$prepared['parties']['customer']['id'])throw new RuntimeException('Branch recipient resolution failed');
  $pdo->prepare("UPDATE customer_addresses SET address_type='billing' WHERE id=?")->execute([$branch]);
  $denied($prepare);
 }finally{
  $pdo->prepare('UPDATE offers SET customer_address_id=? WHERE id=?')->execute([$originalAddress,$id]);
  $pdo->prepare('DELETE FROM customer_addresses WHERE id=?')->execute([$branch]);
 }
 $originalContact=$prepared['content']['offer']['customer_contact_id'];
 $foreignCustomer=(int)$pdo->query('SELECT id FROM customers WHERE id<>'.(int)$prepared['content']['offer']['customer_id'].' ORDER BY id LIMIT 1')->fetchColumn();
 if(!$foreignCustomer)throw new RuntimeException('Missing foreign synthetic customer');
 $pdo->prepare("INSERT INTO customer_contacts(customer_id,first_name,last_name,email,created_at,updated_at) VALUES(?,'Synthetic','Foreign PDF Contact','foreign-pdf@example.invalid',NOW(),NOW())")->execute([$foreignCustomer]);$foreignContact=(int)$pdo->lastInsertId();
 try{
  $pdo->prepare('UPDATE offers SET customer_contact_id=? WHERE id=?')->execute([$foreignContact,$id]);
  $denied($prepare);
 }finally{
  $pdo->prepare('UPDATE offers SET customer_contact_id=? WHERE id=?')->execute([$originalContact,$id]);
  $pdo->prepare('DELETE FROM customer_contacts WHERE id=?')->execute([$foreignContact]);
 }
 echo 'Scoped read-only PDF input, contact revocation and foreign customer contact checked';
}elseif($action==='seed_calculation'){
 $s=$pdo->prepare('SELECT o.id FROM offers o JOIN customers c ON c.id=o.customer_id WHERE c.name=? ORDER BY o.id LIMIT 1');$s->execute([$name]);$id=(int)$s->fetchColumn();if(!$id)throw new RuntimeException('Missing source');
 $pdo->prepare("INSERT INTO offer_block_instances(offer_id,block_code,title,data_json,is_enabled,created_at,updated_at) VALUES(?,'test.snapshot','Synthetic block','{}',1,NOW(),NOW())")->execute([$id]);$block=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO offer_sections(offer_id,title,created_at,updated_at) VALUES(?,'Synthetic section',NOW(),NOW())")->execute([$id]);$section=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO offer_items(offer_id,section_id,title,unit_price,created_at,updated_at) VALUES(?,?,'Synthetic item',123.45,NOW(),NOW())")->execute([$id,$section]);
 $pdo->prepare("INSERT INTO offer_freight_tariff_lines(offer_id,block_instance_id,net_price,created_at,updated_at) VALUES(?,?,123.45,NOW(),NOW())")->execute([$id,$block]);$line=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO offer_freight_matrices(tenant_id,offer_id,block_instance_id,name) VALUES(1,?,?,'Synthetic matrix')")->execute([$id,$block]);$matrix=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO offer_freight_matrix_rows(offer_matrix_id,row_label) VALUES(?,'Synthetic row')")->execute([$matrix]);$row=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO offer_freight_matrix_cells(offer_matrix_id,offer_matrix_row_id,source_offer_line_id,zone_no,price) VALUES(?,?,?,1,123.45)")->execute([$matrix,$row,$line]);
 }elseif(in_array($action,['change_calculation','restore_calculation'],true)){
 $s=$pdo->prepare('SELECT o.id FROM offers o JOIN customers c ON c.id=o.customer_id WHERE c.name=? ORDER BY o.id LIMIT 1');$s->execute([$name]);$id=(int)$s->fetchColumn();if(!$id)throw new RuntimeException('Missing source');
 $pdo->prepare('UPDATE offer_freight_matrix_cells cell JOIN offer_freight_matrices m ON m.id=cell.offer_matrix_id SET cell.price=? WHERE m.offer_id=?')->execute([$action==='change_calculation'?124.45:123.45,$id]);
}elseif($action==='verify_copies'){
 $s=$pdo->prepare('SELECT o.id,o.tenant_id,o.status FROM offers o JOIN customers c ON c.id=o.customer_id WHERE c.name=? ORDER BY o.id');$s->execute([$name]);$rows=$s->fetchAll();if(count($rows)!==3)throw new RuntimeException('Expected source, duplicate and version');
 foreach($rows as $offer){$id=(int)$offer['id'];if((int)$offer['tenant_id']!==1||$offer['status']!=='draft')throw new RuntimeException('Clone tenant/status mismatch');
  $s=$pdo->prepare('SELECT COUNT(*) FROM offer_freight_matrix_cells cell JOIN offer_freight_matrices m ON m.id=cell.offer_matrix_id JOIN offer_freight_matrix_rows r ON r.id=cell.offer_matrix_row_id AND r.offer_matrix_id=m.id JOIN offer_freight_tariff_lines line ON line.id=cell.source_offer_line_id AND line.offer_id=m.offer_id JOIN offer_block_instances b ON b.id=m.block_instance_id AND b.offer_id=m.offer_id WHERE m.offer_id=? AND cell.price=123.45');$s->execute([$id]);if((int)$s->fetchColumn()!==1)throw new RuntimeException('Matrix foreign keys not copied independently');
  $s=$pdo->prepare('SELECT COUNT(*) FROM offer_items i JOIN offer_sections s ON s.id=i.section_id AND s.offer_id=i.offer_id WHERE i.offer_id=?');$s->execute([$id]);if((int)$s->fetchColumn()!==1)throw new RuntimeException('Section/items copy failed');
 }
}elseif($action==='fail_audit'){
 $trigger='offer_audit_test_'.$key;
 $pdo->exec("CREATE TRIGGER $trigger BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW BEGIN IF EXISTS(SELECT 1 FROM offers WHERE id=NEW.offer_id AND title='LOCAL-OFFER-$key') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'; END IF; END");
}elseif($action==='verify_rollback'){
 $pdo->exec('DROP TRIGGER IF EXISTS offer_audit_test_'.$key);
 $s=$pdo->prepare('SELECT COUNT(*) FROM offers WHERE title=?');$s->execute(['LOCAL-OFFER-'.$key]);if((int)$s->fetchColumn()!==0)throw new RuntimeException('Audit failure committed partial offer');
}elseif($action==='operation_setup'){
 $marker='/private/tmp/weconnect-web-'.posix_geteuid().'/offer-operation-'.$key.'.json';
 if(is_file($marker))throw new RuntimeException('Operation fixture already exists');
 $old=$pdo->query('SELECT wenzel_contact_id FROM users WHERE id=1')->fetchColumn();
 $q=$pdo->prepare("SELECT access_level FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='offers.delivery.reconcile'");$q->execute();$oldGrant=$q->fetchColumn();
 file_put_contents($marker,json_encode(['contact'=>$old,'reconcile_grant'=>$oldGrant===false?null:(int)$oldGrant]));chmod($marker,0600);
 $pdo->prepare("INSERT INTO tenant_user_permission_overrides(user_id,tenant_id,scope_code,access_level) VALUES(1,1,'offers.delivery.reconcile',3) ON DUPLICATE KEY UPDATE access_level=VALUES(access_level)")->execute();
 App\Services\OfferStructureService::rulesSchemaEnsure($pdo);
 $pdo->exec("INSERT IGNORE INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) SELECT 'structure_rule',id,1 FROM offer_structure_rules");
 $q=$pdo->prepare('SELECT id FROM wenzel_contacts WHERE name=?');$q->execute(['LOCAL-PROCESSOR-'.$key]);$contact=(int)$q->fetchColumn();
 if(!$contact)throw new RuntimeException('Synthetic processor missing');
 $pdo->prepare('UPDATE users SET wenzel_contact_id=? WHERE id=1')->execute([$contact]);
	}elseif($action==='operation_seed_uncertain'){
 $s=$pdo->prepare('SELECT id FROM offers WHERE title=? AND tenant_id=1');$s->execute(['LOCAL-OFFER-'.$key]);$offer=(int)$s->fetchColumn();if(!$offer)throw new RuntimeException('Synthetic offer missing');
 $s=$pdo->prepare('SELECT document_id FROM tenant_offer_approval_documents WHERE tenant_id=1 AND offer_id=?');$s->execute([$offer]);$document=(int)$s->fetchColumn();if(!$document)throw new RuntimeException('Approved document missing');
 $s=$pdo->prepare('SELECT COUNT(*) FROM tenant_offer_deliveries WHERE tenant_id=1 AND offer_id=?');$s->execute([$offer]);$sequence=(int)$s->fetchColumn()+1;
 $request=substr(hash('sha256',$key.':uncertain:'.$sequence),0,32);$payload=hash('sha256',$key.':payload:'.$sequence);
	 $pdo->prepare("INSERT INTO tenant_offer_deliveries(tenant_id,offer_id,actor_id,request_key,payload_hash,document_id,status,recipient,subject,created_at) VALUES(1,?,1,?,?,?,'uncertain','customer@example.invalid','Synthetic uncertain delivery',NOW(6))")->execute([$offer,$request,$payload,$document]);
	 echo (string)$pdo->lastInsertId();
	}elseif($action==='operation_seed_link_uncertain'){
	 $s=$pdo->prepare('SELECT id FROM offers WHERE title=? AND tenant_id=1');$s->execute(['LOCAL-OFFER-'.$key]);$offer=(int)$s->fetchColumn();if(!$offer)throw new RuntimeException('Synthetic offer missing');
	 $s=$pdo->prepare('SELECT id,document_id,document_sha256,recipient_email FROM tenant_offer_customer_links WHERE tenant_id=1 AND offer_id=? AND revoked_at IS NULL ORDER BY id DESC LIMIT 1');$s->execute([$offer]);$link=$s->fetch(PDO::FETCH_ASSOC);if(!$link)throw new RuntimeException('Synthetic customer link missing');
	 $request=substr(hash('sha256',$key.':link-uncertain'),0,32);$payload=hash('sha256',$key.':link-payload');
	 $pdo->prepare("INSERT INTO tenant_offer_customer_link_deliveries(tenant_id,offer_id,link_id,actor_id,request_key,payload_hash,document_id,document_sha256,status,recipient,subject,created_at) VALUES(1,?,?,1,?,?,?,?, 'uncertain',?,'Synthetic uncertain link delivery',NOW(6))")->execute([$offer,$link['id'],$request,$payload,$link['document_id'],$link['document_sha256'],$link['recipient_email']]);
	 echo (string)$pdo->lastInsertId();
	}elseif($action==='operation_seed_internal_uncertain'){
	 $s=$pdo->prepare('SELECT id FROM offers WHERE title=? AND tenant_id=1');$s->execute(['LOCAL-OFFER-'.$key]);$offer=(int)$s->fetchColumn();if(!$offer)throw new RuntimeException('Synthetic offer missing');$user=$pdo->query('SELECT email FROM users WHERE id=1')->fetchColumn();if(!filter_var($user,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Synthetic recipient missing');
	 $request=substr(hash('sha256',$key.':internal-uncertain'),0,32);$payload=hash('sha256',$key.':internal-payload');$content=hash('sha256',$key.':internal-content');$document=hash('sha256',$key.':internal-document');
	 $pdo->prepare("INSERT INTO tenant_offer_internal_deliveries(tenant_id,offer_id,actor_id,recipient_user_id,request_key,payload_hash,content_hash,document_sha256,status,recipient,subject,created_at) VALUES(1,?,1,1,?,?,?,?,'uncertain',?,'Synthetic uncertain internal delivery',NOW(6))")->execute([$offer,$request,$payload,$content,$document,$user]);echo (string)$pdo->lastInsertId();
	}elseif($action==='cleanup'){
 $pdo->exec('DROP TRIGGER IF EXISTS offer_audit_test_'.$key);
 $marker='/private/tmp/weconnect-web-'.posix_geteuid().'/offer-operation-'.$key.'.json';
 if(is_file($marker)){$old=json_decode(file_get_contents($marker),true);$pdo->prepare('UPDATE users SET wenzel_contact_id=? WHERE id=1')->execute([$old['contact']]);$pdo->prepare("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='offers.delivery.reconcile'")->execute();if($old['reconcile_grant']!==null)$pdo->prepare("INSERT INTO tenant_user_permission_overrides(user_id,tenant_id,scope_code,access_level) VALUES(1,1,'offers.delivery.reconcile',?)")->execute([(int)$old['reconcile_grant']]);unlink($marker);}
 $s=$pdo->prepare('SELECT id FROM customers WHERE name=?');$s->execute([$name]);
 foreach($s->fetchAll(PDO::FETCH_COLUMN) as $customer){
  $pdo->beginTransaction();$q=$pdo->prepare('SELECT id FROM offers WHERE customer_id=?');$q->execute([$customer]);
  foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id){
   $paths=$pdo->prepare('SELECT file_path FROM offer_documents WHERE offer_id=? AND is_immutable=1');$paths->execute([$id]);
   foreach($paths->fetchAll(PDO::FETCH_COLUMN) as $path){if(preg_match('~^storage/offer_pdf_archive/[0-9]{4}/[0-9]{2}/'.(int)$id.'/[a-z0-9_-]+\.pdf$~D',$path))@unlink('/private/tmp/weconnect-web-'.posix_geteuid().'/site/'.$path);}
	   if(App\Core\DatabaseSchema::tableExists($pdo,'tenant_offer_customer_links')){$links=$pdo->prepare('SELECT id,storage_path FROM tenant_offer_customer_links WHERE offer_id=?');$links->execute([$id]);foreach($links->fetchAll() as $link){if(App\Core\DatabaseSchema::tableExists($pdo,'tenant_offer_customer_link_deliveries'))$pdo->prepare('DELETE FROM tenant_offer_customer_link_deliveries WHERE link_id=?')->execute([$link['id']]);$pdo->prepare('DELETE FROM tenant_offer_customer_link_accesses WHERE link_id=?')->execute([$link['id']]);if(preg_match('~^[0-9]{4}/[0-9]{2}/'.(int)$id.'/[a-f0-9]{48}\.pdf$~D',$link['storage_path']))@unlink('/private/tmp/weconnect-web-'.posix_geteuid().'/site/storage/offer_public_documents/'.$link['storage_path']);}$pdo->prepare('DELETE FROM tenant_offer_customer_links WHERE offer_id=?')->execute([$id]);}
	   foreach(['tenant_offer_approval_notifications','tenant_offer_sent_notifications','tenant_offer_internal_deliveries'] as $table)if(App\Core\DatabaseSchema::tableExists($pdo,$table))$pdo->prepare("DELETE FROM $table WHERE offer_id=?")->execute([$id]);
	   if(App\Core\DatabaseSchema::tableExists($pdo,'leads')&&App\Core\DatabaseSchema::hasColumn($pdo,'leads','source'))$pdo->prepare("DELETE FROM leads WHERE offer_id=? AND source='tenant_offer_delivery'")->execute([$id]);
	   foreach(['tenant_offer_deliveries','tenant_offer_approval_documents','offer_approvals','offer_documents'] as $table)if(App\Core\DatabaseSchema::tableExists($pdo,$table))$pdo->prepare("DELETE FROM $table WHERE offer_id=?")->execute([$id]);
   foreach(['offer_freight_matrix_cells','offer_freight_matrix_rows'] as $table)$pdo->prepare("DELETE FROM $table WHERE offer_matrix_id IN (SELECT id FROM offer_freight_matrices WHERE offer_id=?)")->execute([$id]);
   $pdo->prepare('DELETE FROM offer_freight_matrices WHERE offer_id=?')->execute([$id]);
   foreach(['tenant_offer_workflow_audit','tenant_offer_creators','tenant_offer_assignments','offer_contact_assignments','offer_customer_contacts'] as $table)$pdo->prepare("DELETE FROM $table WHERE ".($table==='tenant_offer_creators'||str_starts_with($table,'tenant_')?'offer_id':'offer_id')."=?")->execute([$id]);
   $pdo->prepare('DELETE FROM offers WHERE id=?')->execute([$id]);
  }
  $pdo->prepare('DELETE FROM customer_contacts WHERE customer_id=?')->execute([$customer]);$pdo->prepare('DELETE FROM customer_tenant_relations WHERE customer_id=?')->execute([$customer]);$pdo->prepare('DELETE FROM customers WHERE id=?')->execute([$customer]);$pdo->commit();
 }
 $s=$pdo->prepare('SELECT id FROM wenzel_contacts WHERE name=?');$s->execute(['LOCAL-PROCESSOR-'.$key]);foreach($s->fetchAll(PDO::FETCH_COLUMN) as $id){$pdo->prepare('DELETE FROM tenant_internal_contacts WHERE contact_id=?')->execute([$id]);$pdo->prepare('DELETE FROM wenzel_contacts WHERE id=?')->execute([$id]);}
 $q=$pdo->prepare('SELECT id FROM offer_companies WHERE name=?');$q->execute(['LOCAL-OFFER-COMPANY-'.$key]);
 foreach($q->fetchAll(PDO::FETCH_COLUMN) as $company){
  $pdo->prepare("DELETE FROM tenant_offer_resources WHERE resource_kind='company' AND resource_id=?")->execute([$company]);
  $pdo->prepare('DELETE FROM offer_companies WHERE id=?')->execute([$company]);
 }

}else throw new RuntimeException('Unknown fixture action');
