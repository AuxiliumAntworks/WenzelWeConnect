<?php
declare(strict_types=1);
require __DIR__.'/support/transport_order_fixture.php';
use App\Services\{TransportOrderAccess,TransportOrderDraft,TransportOrderSubmission,TransportOrderFields,TransportOrderService};
$pdo=transportPdo();$db='wc_transport_test_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');$session=[];$saved=[];
try {
    $pdo->exec('USE `'.$db.'`');transportSchema($pdo);
    if (!empty($testBookingLinks)) {
        $sql=file_get_contents(__DIR__.'/../_database/migrations/465_customer_time_slot_booking_links.sql');$pdo->exec($sql);$pdo->exec($sql);
        $sql=file_get_contents(__DIR__.'/../_database/migrations/466_customer_document_order_form_settings.sql');$pdo->exec($sql);$pdo->exec($sql);
        $links=App\Services\CustomerTimeSlotBookingLinks::normalize([['label'=>'Lager <Graz>','url'=>'https://example.test/graz?a=1&b=2'],['label'=>'Lager Wien','url'=>'https://example.test/wien']]);
        $pdo->prepare('UPDATE customers SET time_slot_booking_links_json=? WHERE id=1')->execute([json_encode($links)]);
        $pdo->prepare('UPDATE customers SET document_order_booking_link_id=? WHERE id=1')->execute([$links[0]['id']]);
        $pdo->exec("UPDATE customers SET document_order_internal_to='docs@example.test' WHERE id=1");
        transportCheck(App\Services\CustomerTimeSlotBookingLinks::forCustomer($pdo,1)===$links,'Migration or catalog read failed');
        transportCheck(App\Services\CustomerTimeSlotBookingLinks::forCustomer($pdo,2)===[],'Foreign catalog exposed');
        foreach ([$links[0]['id'],'https://example.test/graz',[],null] as $foreign) {
            try{App\Services\CustomerTimeSlotBookingLinks::selection($pdo,2,$foreign);throw new LogicException('Foreign choice accepted');}catch(InvalidArgumentException){}
        }
    }
    $access=TransportOrderAccess::resolve($pdo,'WZL-AAAA-BBBB-CCCC-DDDD');transportCheck($access!==null,'Access missing');
    foreach (["UPDATE customers SET status='blocked' WHERE id=1","UPDATE customer_request_access_tokens SET is_active=0 WHERE id=1","UPDATE customer_request_access_tokens SET expires_at='2000-01-01' WHERE id=1","UPDATE customer_request_access_tokens SET access_type='request' WHERE id=1"] as $sql) {
        $pdo->beginTransaction();$pdo->exec($sql);transportCheck(TransportOrderAccess::resolve($pdo,$access['code'])===null,'Invalid access accepted');$pdo->rollBack();
    }
    $form=TransportOrderDraft::create($session,$access);$draft=&TransportOrderDraft::get($session,$form);$input=['parts'=>[],'notes'=>''];
    for($i=0;$i<3;$i++) {
        $id=bin2hex(random_bytes(16));$path=TransportOrderDraft::path($form,$id,'order');mkdir(dirname($path),0700,true);transportPdf($path);copy($path,dirname($path).'/delivery.pdf');
        $draft['parts'][$id]=['documents'=>['order'=>TransportOrderDraft::validatePdf($path,'Auftrag.pdf'),'delivery'=>TransportOrderDraft::validatePdf($path,'Lieferschein.pdf')],'extracted'=>App\Services\TransportDocumentParser::parse('Belegnummer/Datum: TEST-1 / 22.10.2026')];$input['parts'][]=transportInput($id);
    }
    if (!empty($testBookingLinks)) $input['booking_link']=str_repeat('f',64); // Old or forged client choice is ignored.
    $countries=['AT'=>'Österreich','DE'=>'Deutschland'];$validated=TransportOrderFields::validate($input,$draft,$countries);transportCheck(!$validated['errors'],'Validation failed');
    $bad=$input;$bad['parts'][0]['delivery_city']='';$bad['parts'][1]['id']=$bad['parts'][0]['id'];$bad['parts'][2]['reviewed']=false;$errors=TransportOrderFields::validate($bad,$draft,$countries)['errors'];transportCheck(isset($errors['parts.0.delivery_city'],$errors['parts.1.documents'],$errors['parts.2.reviewed']),'Field errors missing');
    $foreign=$access;$foreign['customer_id']=2;try{TransportOrderDraft::assertAccess($draft,$foreign);throw new LogicException('Foreign customer accepted');}catch(DomainException){}
    if (!empty($testBookingLinks)) {
        $validated['booking_link']=App\Services\CustomerDocumentOrderFormSettings::bookingLink($pdo,1);
        $changed=new TransportOrderSubmission($form,$draft,$access,$validated);
        $pdo->beginTransaction();$pdo->exec('UPDATE customers SET time_slot_booking_links_json=NULL WHERE id=1');
        try{$changed->authorize($pdo);throw new LogicException('Removed selection accepted during transaction');}catch(InvalidArgumentException){}$pdo->rollBack();
        transportCheck($validated['booking_link']===$links[0],'Configured link missing');
    }
    $submission=new TransportOrderSubmission($form,$draft,$access,$validated);$submission->prepare();
    $pdo->beginTransaction();$pdo->exec('UPDATE customer_request_access_tokens SET is_active=0 WHERE id=1');
    try{$submission->authorize($pdo);throw new LogicException('Revoked during write accepted');}catch(RuntimeException){}$pdo->rollBack();$submission->rollback();
    $pdo->exec("CREATE TRIGGER fail_part BEFORE INSERT ON public_transport_order_parts FOR EACH ROW BEGIN IF NEW.position_no=2 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic failure'; END IF; END");
    $service=new TransportOrderService();
    try{$service->submit($pdo,$form,$draft,$input,$countries);throw new LogicException('Partial order accepted');}catch(PDOException){}
    foreach(['leads','public_lead_requests','public_transport_orders','public_transport_order_parts','lead_documents'] as $table) transportCheck((int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn()===0,'Rollback incomplete: '.$table);
    transportCheck(is_file(TransportOrderDraft::path($form,$input['parts'][0]['id'],'order')),'Draft lost after rollback');
    $pdo->exec('DROP TRIGGER fail_part');
    $start=microtime(true);$result=$service->submit($pdo,$form,$draft,$input,$countries);$elapsed=(microtime(true)-$start)*1000;
    transportCheck($result['ok'],'Submission failed');transportCheck((int)$pdo->query('SELECT COUNT(*) FROM public_transport_order_parts')->fetchColumn()===3,'Grouping lost');transportCheck((int)$pdo->query('SELECT COUNT(*) FROM lead_documents')->fetchColumn()===6,'Document pair lost');
    transportCheck($pdo->query("SELECT JSON_UNQUOTE(JSON_EXTRACT(extracted_json,'$.extracted.order_date')) FROM public_transport_order_parts LIMIT 1")->fetchColumn()==='2026-10-22','CMR date not stored on submission');
    if (!empty($testBookingLinks)) {
        $sent=App\Services\PublicRequestMailService::$sent;
        transportCheck(count($sent)===2 && $sent[0][2]==='internal' && $sent[0][3]==='docs@example.test','Internal recipient missing from actual notification path');
        transportCheck($sent[1][2]==='customer' && !isset($sent[1][8]),'Customer mail received document attachments');
        $attachments=$sent[0][8]??[];
        transportCheck(count($attachments)===6,'Internal mail did not receive every PDF');
        foreach ($attachments as $i=>$attachment) {
            $partNo=intdiv($i,2)+1;$kind=$i%2===0?'CMR-Auftrag':'Lieferschein';
            $expected=App\Services\UploadFilename::normalize('Teilauftrag '.$partNo.' - '.$kind.' - '.($i%2===0?'Auftrag.pdf':'Lieferschein.pdf'),'Dokument.pdf',250);
            transportCheck($attachment['name']===$expected,'Wrong attachment name/order');
            transportCheck($attachment['mime']==='application/pdf' && str_starts_with($attachment['content'],'%PDF-'),'Invalid attached PDF bytes');
        }
    } else {
        $sent=App\Services\PublicRequestMailService::$sent;
        transportCheck(count($sent)===2 && $sent[0][2]==='internal' && count($sent[0][8]??[])===6,'Default internal recipient fallback lost PDF attachments');
        transportCheck($sent[1][2]==='customer' && !isset($sent[1][8]),'Default customer mail received PDF attachments');
    }
    if (!empty($testBookingLinks)) {
        $snapshot=json_decode($pdo->query('SELECT booking_link_json FROM public_transport_orders')->fetchColumn(),true);
        transportCheck($snapshot===$links[0],'Selected snapshot not stored');
        transportCheck(str_contains($pdo->query('SELECT notes FROM public_lead_requests')->fetchColumn(),$links[0]['url']),'Plain request summary lost URL');
        $html=App\Services\TransportOrderDetailRenderer::render($pdo,(int)$pdo->query('SELECT id FROM leads')->fetchColumn());
        transportCheck(str_contains($html,'Lager &lt;Graz&gt;') && str_contains($html,'graz?a=1&amp;b=2'),'Detail link escaping');
        $pdo->exec('UPDATE customers SET time_slot_booking_links_json=NULL WHERE id=1');
        transportCheck($snapshot===json_decode($pdo->query('SELECT booking_link_json FROM public_transport_orders')->fetchColumn(),true),'Historical snapshot changed');
        $pdo->prepare('UPDATE customers SET time_slot_booking_links_json=? WHERE id=1')->execute([json_encode($links)]);
    }
    $saved=$pdo->query('SELECT storage_path FROM lead_documents ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    foreach($saved as $i=>$path) {
        $stored=App\Services\LeadDocumentStorageService::root().'/'.$path;
        transportCheck(is_file($stored),'Stored original missing');
        if (!empty($testBookingLinks)) transportCheck(hash_file('sha256',$stored)===hash('sha256',$attachments[$i]['content']),'Mail attachment differs from the committed PDF');
    }
    $again=$service->submit($pdo,$form,$draft,$input,$countries);transportCheck($again===$result && (int)$pdo->query('SELECT COUNT(*) FROM leads')->fetchColumn()===1,'Duplicate order');
    $draft['receipt']=null;$again=$service->submit($pdo,$form,$draft,$input,$countries);transportCheck($again['receipt']===$result['receipt'],'DB idempotency failed');
    $part=$pdo->query('SELECT fields_json,notes_json FROM public_transport_order_parts ORDER BY position_no LIMIT 1')->fetch();transportCheck(json_decode($part['fields_json'],true)['delivery_city']==='Hamburg','Reload lost fields');transportCheck(str_contains($part['notes_json'],'{order.reference}'),'Editor content lost');
    echo 'Transport order: 3 parts / 6 original PDFs, atomic rollback, retries, code revocation, customer binding, reload passed; '.round($elapsed,1).' ms, peak '.round(memory_get_peak_usage(true)/1048576,1)." MiB.\n";
} finally {
    foreach($session['transport_orders']??[] as $id=>$unused)TransportOrderDraft::removeFiles($id);
    foreach($saved as $path){$full=App\Services\LeadDocumentStorageService::root().'/'.$path;@unlink($full);@rmdir(dirname($full));}
    $pdo->exec('DROP DATABASE `'.$db.'`');
}
