<?php
declare(strict_types=1);
require __DIR__.'/support/customer_transport_prices_fixture.php';
use App\Services\{TransportDocumentParser,TransportOrderDateBackfill,CustomerTransportPrices};
foreach([
 ['Belegnummer/Datum: DEMO / 22.10.2026\nLiefertermin: 27.10.2026','2026-10-22'],
 ['Auftragsdatum: 23.10.2026','2026-10-23'],
 ['Liefertermin: 27.10.2026',null],['Belegnummer/Datum: X / 31.02.2026',null],
 ["Auftragsdatum: 22.10.2026\nAuftragsdatum: 23.10.2026",null],
 ['22.10.2026',null]
] as [$input,$expected])transportCheck(TransportDocumentParser::orderDate($input)===$expected,'Ambiguous or unrelated date used');
transportCheck(TransportDocumentParser::parse('Auftragsdatum: 23.10.2026')['order_date']==='2026-10-23','New upload extraction loses date');
$p=transportPdo();$db='wc_transport_dates_'.bin2hex(random_bytes(5));$p->exec('CREATE DATABASE `'.$db.'`');
$root=sys_get_temp_dir().'/weconnect-cmr-date-'.bin2hex(random_bytes(5));mkdir($root.'/storage/lead_documents',0700,true);$path=$root.'/storage/lead_documents/test.pdf';
try {
 $p->exec('USE `'.$db.'`');priceSchema($p);$_SESSION=['user_id'=>1];$_ENV['TENANT_LEAD_WORKFLOWS']='0';
 transportPdf($path);$hash=hash_file('sha256',$path);
 $snapshot=['documents'=>['order'=>['sha256'=>$hash]],'extracted'=>['fields'=>['reference'=>'TEST-1'],'warnings'=>['Originalhinweis']]];
 $before=json_encode($snapshot);$q=$p->prepare('UPDATE public_transport_order_parts SET extracted_json=?');$q->execute([$before]);
 $q=$p->prepare("UPDATE lead_documents SET storage_path='test.pdf',file_size=? WHERE id IN(10,20)");$q->execute([filesize($path)]);
 $download=App\Services\LeadDocumentService::download($p,51,10,$root);transportCheck($download['absolute_path']===realpath($path),'Document link source wrong');
 try{App\Services\LeadDocumentService::download($p,55,10,$root);throw new LogicException('Foreign lead document accepted');}catch(RuntimeException){}
 $service=new TransportOrderDateBackfill($p,$root);
 $preview=$service->run(1);transportCheck($preview['count']===2 && $preview['rows'][0]['order_date']==='2026-10-22','PDF date missing');
 transportCheck($p->query('SELECT extracted_json FROM public_transport_order_parts WHERE id=1')->fetchColumn()===$before,'Preview wrote data');
 $p->exec("CREATE TRIGGER reject_date_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test audit failure'");
 $failed=$service->run(1,0,1,true);transportCheck($failed['rows'][0]['status']==='error' && $p->query('SELECT extracted_json FROM public_transport_order_parts WHERE id=1')->fetchColumn()===$before,'Audit failure not atomic');$p->exec('DROP TRIGGER reject_date_audit');
 $applied=$service->run(1,0,1,true);transportCheck($applied['rows'][0]['status']==='saved','Apply failed');
 $stored=json_decode($p->query('SELECT extracted_json FROM public_transport_order_parts WHERE id=1')->fetchColumn(),true);transportCheck($stored['extracted']['order_date']==='2026-10-22','Stored date missing');unset($stored['extracted']['order_date']);transportCheck($stored===$snapshot,'Original snapshot changed');
 transportCheck($service->run(1)['count']===1,'Idempotence failed');
 file_put_contents($path,'tampered',FILE_APPEND);$broken=$service->run(1,1,1,true);transportCheck($broken['rows'][0]['status']==='error','Changed document trusted');
 $pdf=new \Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir()]);$pdf->WriteHTML('<p>Liefertermin: 27.10.2026</p>');$pdf->Output($path,'F');clearstatcache(true,$path);
 $snapshot['documents']['order']['sha256']=hash_file('sha256',$path);$p->prepare('UPDATE public_transport_order_parts SET extracted_json=? WHERE id=2')->execute([json_encode($snapshot)]);$p->prepare('UPDATE lead_documents SET file_size=? WHERE id=20')->execute([filesize($path)]);
 $unknown=$service->run(1,1,1,true);transportCheck($unknown['rows'][0]['status']==='saved' && $unknown['rows'][0]['order_date']===null && $service->run(1)['count']===0,'Unknown date not safely recorded as empty');
 foreach([2,3] as $actor){try{$service->run($actor);throw new LogicException('Non-sysadmin accepted');}catch(RuntimeException $e){transportCheck($e->getCode()===403,'Wrong denial');}}
 $p->exec("UPDATE users SET status='blocked' WHERE id=1");try{$service->run(1);throw new LogicException('Blocked account accepted');}catch(RuntimeException $e){transportCheck($e->getCode()===403,'Wrong denial');}
 $p->exec("UPDATE users SET status='active' WHERE id=1;DELETE FROM user_roles WHERE user_id=1");try{$service->run(1);throw new LogicException('Revoked role accepted');}catch(RuntimeException $e){transportCheck($e->getCode()===403,'Wrong denial');}
 echo "PASS: labelled CMR date only; ambiguous/invalid dates empty; upload extraction; historical PDF preview/apply/repeat; original snapshot preserved; hash rejection; audit rollback; active sysadmin/reader/block/revoke.\n";
}finally{$p->exec('DROP DATABASE `'.$db.'`');@unlink($path);@rmdir(dirname($path));@rmdir($root.'/storage');@rmdir($root);}
