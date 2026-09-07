<?php
declare(strict_types=1);
require __DIR__.'/support/offer_trash_bootstrap.php';
$bytes="%PDF-1.7\n\x00\xFFÄÖÜß\n%%EOF";
foreach([true,false]as$inline){
 $proc=proc_open([PHP_BINARY,__DIR__.'/support/offer_pdf_response_request.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
 fwrite($pipes[0],json_encode(['bytes'=>base64_encode($bytes),'filename'=>'Angebot-Ö.pdf','inline'=>$inline]));fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$headers=json_decode(stream_get_contents($pipes[2]),true,512,JSON_THROW_ON_ERROR);fclose($pipes[1]);fclose($pipes[2]);trashSame(0,proc_close($proc),'Response subprocess');
 trashSame($bytes,$out,'All output buffers discarded; binary exact');
 trashSame(true,in_array('Content-Type: application/pdf',$headers,true),'PDF MIME');trashSame(true,in_array('Content-Length: '.strlen($bytes),$headers,true),'Byte content length');trashSame(true,in_array('Content-Disposition: '.($inline?'inline':'attachment').'; filename="Angebot-Ö.pdf"',$headers,true),'Filename and disposition');trashSame(true,in_array('X-Content-Type-Options: nosniff',$headers,true),'No MIME sniffing');
}
echo "offer PDF response test passed\n";
