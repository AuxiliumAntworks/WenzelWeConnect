<?php
declare(strict_types=1);
// Exercise the complete download renderer using synthetic letterhead and unchanged legacy bytes/text.
$directory=dirname(__DIR__,2).'/evidence/pdf';if(!is_dir($directory))mkdir($directory,0700,true);
$tmp=sys_get_temp_dir().'/document-pdf-completion-'.bin2hex(random_bytes(6));mkdir($tmp,0700);
$original=$pdo->query('SELECT * FROM customer_documents WHERE id=21')->fetch();
$attachments=$pdo->query('SELECT * FROM customer_document_attachments WHERE document_id=21')->fetchAll();
$pdfFiles=[];$pdfIds=[];
try {
    $_ENV['APP_KEY']='synthetic-document-pdf-key-only-20261016';
    $blank=new Mpdf\Mpdf(['tempDir'=>$tmp]);$blank->WriteHTML('<p> </p>');$blank->Output($tmp.'/letterhead.pdf',Mpdf\Output\Destination::FILE);
    $q=$pdo->prepare('INSERT INTO offer_settings(setting_key,setting_value,is_active) VALUES(?,?,1) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');$q->execute(['customer_document_letterhead_path',$tmp.'/letterhead.pdf']);
    $q->execute(['customer_document_pdf_owner_password_encrypted',App\Services\CustomerDocumentPasswordCrypto::encrypt('synthetic-owner-password')]);
    (new ReflectionProperty(App\Services\SettingsReader::class,'cache'))->setValue(null,null);
    $pdo->exec('DELETE FROM customer_document_attachments WHERE document_id=21');
    $pdo->exec("UPDATE customer_documents SET body_html='<p>Sehr geehrte Damen und Herren,</p><p>Synthetischer Brief mit langem Betreff und historisch gespeichertem Inhalt.</p><p>{user.name}<br>{user.signature}</p>',subject='Synthetischer PDF-Vergleich',public_enabled=1,status='released',public_token=REPEAT('e',64) WHERE id=21");
    $store=App\Services\CustomerDocumentService::storageRoot().'/1';if(!is_dir($store))mkdir($store,0700,true);
    $appendix=new Mpdf\Mpdf(['tempDir'=>$tmp]);$appendix->WriteHTML('<h1>Synthetische PDF-Anlage</h1><p>Unveränderter Anlageninhalt.</p>');
    $pdfFiles=[$store.'/completion-appendix.pdf',$store.'/completion-history.txt'];$appendix->Output($pdfFiles[0],Mpdf\Output\Destination::FILE);file_put_contents($pdfFiles[1],"Historisch gespeicherte Dateianlage\n");
    foreach($pdfFiles as $n=>$path) {$q=$pdo->prepare('INSERT INTO customer_documents(customer_id,tenant_id,document_type,title,original_name,stored_name,mime_type,file_size,storage_path,status,created_at,updated_at) VALUES(1,?,"upload",?,?,?,?,?,?,"draft",NOW(),NOW())');$q->execute([$w,$n?'Historie.txt':'Anlage.pdf',$n?'Historie.txt':'Anlage.pdf',basename($path),$n?'text/plain':'application/pdf',filesize($path),'1/'.basename($path)]);$pdfIds[]=(int)$pdo->lastInsertId();}
    foreach([1,0] as $offer) foreach([false,true] as $withAttachments) {
        $prefix=$offer.($withAttachments?'-attachments':'');
        $pdo->exec('DELETE FROM customer_document_attachments WHERE document_id=21');
        if($withAttachments)foreach($pdfIds as $i=>$id)$pdo->prepare('INSERT INTO customer_document_attachments(document_id,attachment_document_id,sort_order,created_at) VALUES(21,?,?,NOW())')->execute([$id,$i]);

        $pdo->prepare('UPDATE customer_documents SET offer_id=? WHERE id=21')->execute([$offer?:null]);
        $_ENV['APP_ENV']='production';$_ENV['TENANT_OFFER_READS']='0';
        $legacy=App\Services\CustomerDocumentService::pdfBinary($pdo,21,$withAttachments);
        $_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';
        $before=$state();$tenant=(new App\Tenancy\TenantCustomerDocumentOutput($pdo))->internal(1,$w,21,$withAttachments);
        $check($state()===$before,'PDF internal capture has no write '.$offer);
        $check($legacy[0]===$tenant[0]&&$tenant[2]==='application/pdf','PDF filename and MIME retained '.$offer);
        foreach(['legacy'=>$legacy,'tenant'=>$tenant] as $kind=>$result) file_put_contents($directory.'/'.$prefix.'-'.$kind.'.pdf',$result[1]);
        $text=static function(string $path):string {
            $p=proc_open(['/opt/homebrew/bin/pdftotext',$path,'-'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);$text=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);repairAssert(proc_close($p)===0,$error);return $text;
        };
        $check($text($directory.'/'.$prefix.'-legacy.pdf')===$text($directory.'/'.$prefix.'-tenant.pdf'),'PDF complete extracted text parity '.$offer);
        $public=(new App\Tenancy\TenantCustomerDocumentOutput($pdo))->publicDownload(str_repeat('e',64),'127.0.0.1:8088',['REQUEST_METHOD'=>'HEAD']);
        file_put_contents($directory.'/'.$prefix.'-public.pdf',$public[1]);$check($text($directory.'/'.$prefix.'-public.pdf')===$text($directory.'/'.$prefix.'-tenant.pdf'),'public PDF uses same content '.$offer);
    }
} finally {
    $_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';
    $keys=array_keys($original);$pdo->prepare('UPDATE customer_documents SET '.implode(',',array_map(fn($key)=>'`'.$key.'`=?',$keys)).' WHERE id=21')->execute(array_values($original));
    $pdo->exec('DELETE FROM customer_document_attachments WHERE document_id=21');
    foreach($pdfIds as $id)$pdo->prepare('DELETE FROM customer_documents WHERE id=?')->execute([$id]);
    foreach($pdfFiles as $path)if(is_file($path))unlink($path);
    foreach($attachments as $row)$pdo->prepare('INSERT INTO customer_document_attachments('.implode(',',array_keys($row)).') VALUES('.implode(',',array_fill(0,count($row),'?')).')')->execute(array_values($row));
    $pdo->exec("DELETE FROM offer_settings WHERE setting_key='customer_document_letterhead_path'");
    (new ReflectionProperty(App\Services\SettingsReader::class,'cache'))->setValue(null,null);
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $file) $file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());rmdir($tmp);
}
