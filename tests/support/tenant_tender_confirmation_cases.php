<?php
// Fälle für tests/tenant_tender_submission_confirmation_mariadb_test.php (synthetische Daten, temporärer Ablage-Root).
use App\Tenancy\TenantTenderSubmissionConfirmation;
$denied=static function(callable $call,string $message):void{try{$call();}catch(DomainException|InvalidArgumentException){return;}throw new RuntimeException($message);};
$pdfText=static function(string $bytes):?string{
    $bin=trim((string)shell_exec('command -v pdftotext'));if($bin==='')return null;
    $file=tempnam(sys_get_temp_dir(),'confirm-');file_put_contents($file,$bytes);
    $text=(string)shell_exec(escapeshellarg($bin).' -layout '.escapeshellarg($file).' -');unlink($file);return preg_replace("/\\s+/u"," ",$text);
};
$root=sys_get_temp_dir().'/weconnect-confirmation-'.bin2hex(random_bytes(6));
mkdir($root.'/storage/tender_public_packages/2026/11/1',0700,true);
try{
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES($w,'tenders.documents',1)");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'tenders.documents',2)");
    $pdo->exec("CREATE TABLE tenant_tender_approvals(id INT PRIMARY KEY,tenant_id INT,tender_id INT,mode VARCHAR(10),status VARCHAR(20),document_manifest LONGTEXT,created_at DATETIME)");
    $pdo->exec("CREATE TABLE tenant_tender_submissions(id INT PRIMARY KEY,tenant_id INT,tender_id INT,approval_id INT,channel VARCHAR(20),destination TEXT,external_reference TEXT,note TEXT,submitted_at DATETIME,recorded_at DATETIME,submitted_by INT,package_sha256 CHAR(64))");
    $pdo->exec("CREATE TABLE tenant_tender_deliveries(id INT PRIMARY KEY,tenant_id INT,tender_id INT,approval_id INT,actor_id INT,request_key CHAR(32),payload_hash CHAR(64),package_sha256 CHAR(64),status VARCHAR(10),recipient_contact_id INT,recipient VARCHAR(254),subject VARCHAR(255),submission_id INT,reconciliation VARCHAR(16),created_at DATETIME(6),completed_at DATETIME(6))");
    $pdo->exec("CREATE TABLE tenant_tender_public_links(id INT PRIMARY KEY,tenant_id INT,tender_id INT,request_key CHAR(32),storage_path VARCHAR(255),expires_at DATETIME(6),revoked_at DATETIME(6))");
    $pdo->exec("CREATE TABLE tenant_tender_document_writes(document_id INT,tenant_id INT,tender_id INT,sha256 CHAR(64))");
    $pdo->exec("CREATE TABLE tenant_design_profiles(scope_id INT PRIMARY KEY,tenant_id INT,values_json LONGTEXT)");
    $pdo->prepare('INSERT INTO tenant_design_profiles VALUES(0,NULL,?),(?,?,?),(?,?,?)')->execute([json_encode(App\Tenancy\TenantDesignCatalog::defaults()),$w,$w,'{}',$g,$g,'{}']);
    $pdo->exec("ALTER TABLE app_tenants ADD entry_domain VARCHAR(255)");
    $pdo->exec("UPDATE app_tenants SET entry_domain='example.invalid'");
    foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/571_tender_submission_confirmations.sql')) as $sql)$pdo->exec($sql);
    foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/571_tender_submission_confirmations.sql')) as $sql)$pdo->exec($sql); // wiederholbar

    // Archiviertes Kundenpaket: ein bekanntes Dokument und ein Ergebnistext.
    $relative='2026/11/1/'.str_repeat('ab',24).'.zip';
    $zip=new ZipArchive();$zip->open($root.'/storage/tender_public_packages/'.$relative,ZipArchive::CREATE);
    $zip->addFromString('final/visible-v1.txt','VISIBLE-BYTES');$zip->addFromString('Ergebnistext.txt','Ergebnis');$zip->close();
    $pdo->prepare('INSERT INTO tenant_tender_document_writes VALUES(1,?,1,?)')->execute([$w,hash('sha256','VISIBLE-BYTES')]);
    $requestSent=str_repeat('1',32);$requestPlain=str_repeat('2',32);$requestOpen=str_repeat('3',32);
    $pdo->prepare("INSERT INTO tenant_tender_deliveries VALUES(1,?,1,1,1,?,'',?, 'sent',2,'right@example.invalid','Ausschreibung: Visible tender',1,NULL,'2026-11-30 08:18:06','2026-11-30 08:18:07'),(2,?,1,1,1,?,'',?,'sent',2,'right@example.invalid','Nur Nachricht',1,'confirmed_sent','2026-11-30 09:00:00','2026-11-30 09:05:00'),(3,?,1,1,1,?,'',?,'uncertain',2,'right@example.invalid','Offen',NULL,NULL,NOW(6),NULL)")
        ->execute([$w,$requestSent,hash('sha256','pkg'),$w,$requestPlain,hash('sha256','pkg'),$w,$requestOpen,hash('sha256','pkg')]);
    $pdo->prepare("INSERT INTO tenant_tender_public_links VALUES(1,?,1,?,?,'2026-12-14 08:18:07',NULL)")->execute([$w,App\Tenancy\TenantTenderPublicLink::deliveryKey($requestSent),$relative]);
    $pdo->prepare("INSERT INTO tenant_tender_approvals VALUES(1,?,1,'none','prepared',?,NOW()),(2,?,1,'none','prepared',?,NOW())")
        ->execute([$w,json_encode([['document_id'=>1,'sha256'=>hash('sha256','VISIBLE-BYTES'),'name'=>'visible.txt','version'=>1]]),$w,'[]']);
    // Abgabe 1 stammt aus WeConnect-Versand, Abgabe 2 manuell erfasst.
    $pdo->prepare("INSERT INTO tenant_tender_submissions VALUES(1,?,1,1,'email','right@example.invalid','WeConnect E-Mail-Versand #1',NULL,'2026-11-30 08:18:07',NOW(),1,?),(2,?,1,1,'portal','Lieferantenportal','Quittung 4711',NULL,'2026-11-27 12:17:00','2026-11-27 12:20:00',1,?)")
        ->execute([$w,hash('sha256','pkg'),$w,hash('sha256','pkg2')]);

    $service=new TenantTenderSubmissionConfirmation($pdo,$root);
    $pdo->prepare('INSERT INTO tenant_tender_delivery_senders(delivery_id,tenant_id,sender) VALUES(1,?,?)')->execute([$w,'sender@example.invalid']);
    App\Core\DatabaseSchema::forget($pdo);
    $first=$service->render(1,$w,1,'delivery',1);
    repairAssert(str_starts_with($first['bytes'],'%PDF-')&&$first['name']==='Versandbestaetigung-Ausschreibung-1-V1.pdf','Render delivery');
    repairAssert(!is_dir($root.'/storage/tender_submission_confirmations'),'Nothing may be archived');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_tender_submission_confirmations')->fetchColumn()===0,'No archive rows');
    $text=$pdfText($first['bytes']);
    if($text!==null){
        foreach(['Versandbestätigung','Visible tender','Shared company','Right Contact · right@example.invalid','WeConnect E-Mail-Versand #1','sender@example.invalid','Visible person','visible.txt','Ergebnistext.txt','14.12.2026'] as $needle)
            repairAssert(str_contains($text,$needle),'Delivery PDF misses '.$needle);
        repairAssert(!str_contains($text,'nachträglich')&&!str_contains($text,'Anmeldung erforderlich'),'Obsolete texts');
    }else echo "Hinweis: pdftotext fehlt, PDF-Textprüfung übersprungen.\n";
    // Jederzeit neu erzeugbar mit gleichem Inhalt.
    $again=$pdfText($service->render(1,$w,1,'delivery',1)['bytes']);
    if($text!==null)repairAssert(preg_replace('/Erstellt am [0-9.: ]+Uhr/','',$again)===preg_replace('/Erstellt am [0-9.: ]+Uhr/','',$text),'Regenerated content differs');

    // Versand ohne Dateien, Ausgang geklärt, Absender nicht gespeichert.
    $text=$pdfText($service->render(1,$w,1,'delivery',2)['bytes']);
    if($text!==null)foreach(['nur die Nachricht','als versendet geklärt','Nicht erfasst','noch nicht gespeichert'] as $needle)repairAssert(str_contains($text,$needle),'Plain PDF misses '.$needle);
    $denied(fn()=>$service->render(1,$w,1,'delivery',3),'Uncertain delivery confirmed');
    $denied(fn()=>$service->render(1,$w,1,'submission',1),'Delivery-based submission rendered as manual');
    repairAssert($service->sourceForSubmission($w,1)===['type'=>'delivery','source'=>2]&&$service->sourceForSubmission($w,2)===['type'=>'submission','source'=>2],'Source mapping');

    // Manuelle Abgabe mit Briefpapier aus dem Mandanten-Design.
    putenv('TENANT_DESIGN_PARAMETERS=1');
    $pdfWith=static function(string $mark):string{$m=new Mpdf\Mpdf();$m->WriteHTML('<p>'.$mark.'</p>');return $m->Output('','S');};
    $assets=['customer_document_letterhead_pdf'=>$pdfWith('FIRST-PAGE-MARK'),'customer_document_following_letterhead_pdf'=>$pdfWith('FOLLOWING-PAGE-MARK'),'offer_letterhead_pdf'=>$pdfWith('ANGEBOT-MARK')];
    $pdo->exec("CREATE TABLE tenant_design_parameter_profiles(scope_id INT PRIMARY KEY,values_json LONGTEXT)");
    $pdo->exec("CREATE TABLE tenant_brand_media(scope_id INT,sha256 CHAR(64),mime_type VARCHAR(100),file_name VARCHAR(255),contents LONGBLOB)");
    $own=['customer_document_following_margin_top_mm'=>'35','customer_document_first_margin_bottom_mm'=>'45'];
    foreach($assets as $key=>$bytes){$own['asset:'.$key]=hash('sha256',$bytes);$pdo->prepare("INSERT INTO tenant_brand_media VALUES(?,?,'application/pdf','briefpapier.pdf',?)")->execute([$w,hash('sha256',$bytes),$bytes]);}
    $pdo->prepare('INSERT INTO tenant_design_parameter_profiles VALUES(0,?),(?,?)')->execute(['{}',$w,json_encode($own)]);
    $many=[];for($i=1;$i<=40;$i++)$many[]=['document_id'=>1,'sha256'=>hash('sha256','VISIBLE-BYTES'),'name'=>'visible.txt','version'=>1];
    $pdo->prepare('UPDATE tenant_tender_approvals SET document_manifest=? WHERE id=1')->execute([json_encode($many)]);
    App\Core\DatabaseSchema::forget($pdo);
    $text=$pdfText($service->render(1,$w,1,'submission',2)['bytes']);
    if($text!==null){
        foreach(['FIRST-PAGE-MARK','FOLLOWING-PAGE-MARK','Manuell erfasste Abgabe','Ausschreibungsportal','Lieferantenportal','Quittung 4711','visible.txt','27.11.2026 12:17'] as $needle)repairAssert(str_contains($text,$needle),'Manual PDF misses '.$needle);
        repairAssert(!str_contains($text,'Bisherigen Ansprechpartner'),'Placeholder contact printed');
        repairAssert(!str_contains($text,'ANGEBOT-MARK'),'Offer letterhead used for confirmation');
        repairAssert(substr_count($text,'FIRST-PAGE-MARK')===1,'First-page letterhead repeated on following pages');
    }
    putenv('TENANT_DESIGN_PARAMETERS');

    // Mandantentrennung.
    $denied(fn()=>$service->render(1,$g,1,'delivery',1),'Foreign tenant render');
    $denied(fn()=>$service->render(1,$w,2,'delivery',1),'Foreign tender render');
    echo "Tender submission confirmation: render on demand without archive, stable content, package documents, reconciled, manual with letterhead and tenant isolation passed.\n";
}finally{
    exec('chmod -R u+w '.escapeshellarg($root).' && rm -rf '.escapeshellarg($root));
}
