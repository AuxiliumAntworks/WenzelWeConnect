<?php
declare(strict_types=1);
use App\Tenancy\TenantCustomerDocumentOutput;
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.documents.download',1)");
$output=new TenantCustomerDocumentOutput($pdo);
$project=dirname(__DIR__,2);repairAssert(str_starts_with(realpath($project),'/private/tmp/'),'Output fixture requires isolated project');
$directory=$project.'/storage/customer_documents/1';if (!is_dir($directory)) mkdir($directory,0770,true);
$file=$directory.'/synthetic-output.txt';$binary="Synthetic private document\n";file_put_contents($file,$binary);
$pdo->prepare('UPDATE customer_documents SET stored_name="synthetic-output.txt",storage_path="1/synthetic-output.txt",file_size=?,mime_type="text/plain",public_token=REPEAT("b",64),public_enabled=1,status="released" WHERE id=22')->execute([strlen($binary)]);
try {
 $result=$output->internal(1,$w,22);$check($result[1]===$binary&&$result[2]==='text/plain','private file exact bytes');
 $token=str_repeat('b',64);$result=$output->publicDownload($token,'127.0.0.1:8088',['REMOTE_ADDR'=>'192.0.2.12','HTTP_REFERER'=>'https://example.invalid/path?private=secret']);
 $check($result[1]===$binary,'public file exact bytes through tenant token');
 $log=$pdo->query('SELECT * FROM customer_document_access_log WHERE document_id=22 ORDER BY id DESC LIMIT 1')->fetch();$check($log['referrer']==='https://example.invalid/path'&&$log['client_ip']==='192.0.2.12','public audit strips referrer query');
 $deny('foreign public domain',fn()=>$output->publicDownload($token,'weconnect.global-mind.at',[]));
 $deny('foreign internal tenant',fn()=>$output->internal(1,$g,22));
 $pdo->exec('UPDATE customer_documents SET public_enabled=0 WHERE id=22');$deny('revoked public token',fn()=>$output->publicDownload($token,'127.0.0.1:8088',[]));$pdo->exec('UPDATE customer_documents SET public_enabled=1 WHERE id=22');
 $pdo->exec("UPDATE customer_documents SET storage_path='../synthetic-output.txt' WHERE id=22");$deny('path escape',fn()=>$output->internal(1,$w,22));$pdo->exec("UPDATE customer_documents SET storage_path='1/synthetic-output.txt' WHERE id=22");
 $pdo->exec("UPDATE customer_documents SET tenant_id=$g WHERE id=22");$deny('offer/document tenant mismatch public',fn()=>$output->portal($token,'127.0.0.1:8088'));$pdo->exec("UPDATE customer_documents SET tenant_id=$w WHERE id=22");
 $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.documents.download',0)");$deny('download own right',fn()=>$output->internal(1,$w,22));$check($output->internal(3,$w,22)[1]===$binary,'Sysadmin download without grants');$pdo->exec('DELETE FROM tenant_user_action_overrides');
 $pdo->exec('UPDATE customer_documents SET offer_id=NULL WHERE id=22');$check($output->internal(1,$w,22)[1]===$binary,'unbound download uses document data and existing download grant');
 $pdo->exec('UPDATE customer_documents SET offer_id=1 WHERE id=22');
} finally {unlink($file);}
$input=['customer_id'=>'1','customer_contact_id'=>'','offer_id'=>'','offer_company_id'=>'1','title'=>'Neues Anschreiben','subject'=>'Neuer Betreff','body_html'=>'<p>Neuer Brieftext</p>','document_date'=>'2026-10-16','responsible_user_id'=>'','responsible_user_original'=>''];
$request=bin2hex(random_bytes(16));$created=$mutation->create(1,$w,$request,$input);$doc=(int)$created['document_id'];$row=$access->document(1,$w,$doc);
$check($row['offer_id']===null&&(int)$row['tenant_id']===$w&&str_starts_with($row['document_number'],'BR'),'new letter tenant and existing number format');
$before=$state();$check($mutation->create(1,$w,$request,$input)['already_applied']&&$before===$state(),'creation replay no duplicate number/document');
$deny('creation wrong tenant company',fn()=>$mutation->create(3,$g,bin2hex(random_bytes(16)),$input));
$pdo->exec('UPDATE customer_documents SET status="approved" WHERE id='.$doc);
$expected=$actions->state(1,$w,0,$doc,'release_and_send')['expected'];$request=bin2hex(random_bytes(16));
$fields=App\Tenancy\TenantOfferCustomerDocumentForm::sign(1,$w,0,$doc,'release_and_send','workspace',$expected,str_repeat('z',64));
$submit=new App\Tenancy\TenantOfferCustomerDocumentSubmission($pdo,$transport);$post=$fields+['id'=>(string)$doc,'document_action'=>'release_and_send','recipient_email'=>'new@example.invalid','mail_message'=>'Ihr Dokument steht bereit.'];
$transport->messages=[];$result=$submit->submit(1,$w,0,$doc,'workspace',str_repeat('z',64),$post);$check($access->document(1,$w,$doc)['status']==='released'&&count($transport->messages)===1,'combined release then send');
$before=$state();$submit->submit(1,$w,0,$doc,'workspace',str_repeat('z',64),$post);$check(count($transport->messages)===1&&$before===$state(),'combined release/send replay no duplicate');
$pdo->exec('UPDATE customer_documents SET status="approved",public_enabled=0 WHERE id='.$doc);$expected=$actions->state(1,$w,0,$doc,'release_and_send')['expected'];$fields=App\Tenancy\TenantOfferCustomerDocumentForm::sign(1,$w,0,$doc,'release_and_send','workspace',$expected,str_repeat('z',64));
$post=array_replace($post,$fields,['recipient_email'=>'invalid']);$result=$submit->submit(1,$w,0,$doc,'workspace',str_repeat('z',64),$post);$check($access->document(1,$w,$doc)['status']==='released'&&isset($result['delivery_error']),'combined invalid mail preserves successful release as deployed');
