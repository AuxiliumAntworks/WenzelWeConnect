<?php
declare(strict_types=1);
require __DIR__.'/support/portal_reminder_lead_bootstrap.php';
$pdo=domainFixture();
$lead=App\Services\LeadDataService::find($pdo,31)+['teams_join_url'=>'https://teams.example.test/meet?a=1&b=2','is_teams_meeting'=>1];
$entries=[['id'=>1,'entry_text'=>'{"blocks":[{"type":"paragraph","data":{"text":"Rückruf für Müller"}}]}','user_name'=>'Jörg','created_at'=>'2026-09-07 12:00:00','result_code'=>'offer']];
$comments=[1=>[['comment_text'=>'Größe & Süd','user_name'=>'Özlem','created_at'=>'2026-09-07 12:30:00']]];
[$css,$html]=App\Views\LeadPdfRenderer::render($lead,$entries,$comments,[],[],App\Services\LeadCatalogService::statuses($pdo,false),'dejavusans',10,[]);
foreach (['Müller &amp; Söhne','Rückruf für Müller','Größe &amp; Süd','Angebot legen','href="https://teams.example.test/meet?a=1&amp;b=2">Teams Besprechung</a>'] as $needle) {mailCheck(str_contains($html,$needle),'Lead PDF includes '.$needle);}
mailCheck(!str_contains($html,'"blocks"'),'PDF does not render serialized Editor.js');
mailCheck(!str_contains($html,'>Dokumente<') && !str_contains($html,'Keine Dokumente vorhanden'),'Empty document section omitted');
mailCheck(!str_contains($html,'Bericht erstellt am'),'Creation note is not in report body');
$footer=App\Views\LeadPdfRenderer::footer('15.09.2026 09:32');
mailCheck(str_contains($footer,'Bericht erstellt am 15.09.2026 09:32 · Wenzel WeConnect / WeLead'),'Footer contains creation time and sender');
[, $withDocumentHtml]=App\Views\LeadPdfRenderer::render($lead,[],[],[['original_name'=>'Müller & Söhne.pdf','file_size'=>2048,'created_at'=>'2026-09-15 09:00:00']],[],[],'dejavusans',10,[]);
mailCheck(str_contains($withDocumentHtml,'>Dokumente<') && str_contains($withDocumentHtml,'Müller &amp; Söhne.pdf'),'Existing documents still listed');

preg_match('/\.entry\{([^}]+)\}/',$css,$entryStyle);
mailCheck(isset($entryStyle[1]) && !str_contains($entryStyle[1],'border-left') && str_contains($entryStyle[1],'padding:2mm 0 3.5mm;'),'History text has no left accent line or reserved indent');
if (!class_exists(Mpdf\Mpdf::class)) {echo "lead PDF renderer passed; mPDF integration skipped (dependency absent)\n";exit;}
communicationSetting($pdo,'pdf_font_family','dejavusans');communicationSetting($pdo,'report_pdf_use_letterhead','0');
$root=sys_get_temp_dir().'/weconnect-lead-pdf-'.bin2hex(random_bytes(8));mkdir($root,0700,true);
$before=glob(sys_get_temp_dir().'/wenzel-lead-report-*');
try {
    [$filename,$binary]=App\Services\LeadPdfService::create($pdo,31);
    mailCheck(str_starts_with($binary,'%PDF-'),'Real mPDF report generated');
    mailCheck(str_starts_with($filename,'leadbericht-'),'Report name retained');
    mailSame('leadbericht-Müller-Söhne-Rückfrage-Größe.pdf',$filename,'Umlauts and sharp s preserved in PDF filename');
    $pdf=new Mpdf\Mpdf(['format'=>[120,80],'default_font'=>'dejavusans']);$pdf->WriteHTML('<p>Querformat Süd</p>');$attachment=$pdf->Output('',Mpdf\Output\Destination::STRING_RETURN);
    App\Services\LeadDocumentStorageService::storeBytes($pdo,31,'Größe.pdf','application/pdf',$attachment,7,null,[],'manual',$root);
    App\Services\LeadDocumentStorageService::storeBytes($pdo,31,'Größe.eml','message/rfc822',"Subject: Größe\r\n\r\nText",7,null,[],'manual',$root);
    [$mergedName,$merged]=App\Services\LeadPdfService::withDocuments($pdo,31,7,$root);
    mailCheck(str_ends_with($mergedName,'-mit-dokumenten.pdf'),'Merged report name');
    mailCheck(str_contains($merged,'/EmbeddedFiles'),'Original attachments embedded');
    $mergedPath=$root.'/merged.pdf';file_put_contents($mergedPath,$merged);
    foreach (['normal'=>[$filename,$binary],'combined'=>[$mergedName,$merged]] as $kind=>[$expectedTitle,$pdfBytes]) {
        $metadataPath=$root.'/'.$kind.'-metadata.pdf';file_put_contents($metadataPath,$pdfBytes);
        $process=proc_open(['pdfinfo',$metadataPath],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        $metadata=stream_get_contents($pipes[1]);fclose($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[2]);
        mailSame(0,proc_close($process),'PDF metadata extraction '.$error);
        preg_match('/^Title:\s*(.+)$/m',$metadata,$title);
        mailSame($expectedTitle,trim($title[1]??''),'Browser document title equals actual download filename '.$kind);
        mailCheck(str_contains($pdfBytes,'/DisplayDocTitle true'),'Viewer preference requests document title '.$kind);
    }

    $reader=new Mpdf\Mpdf();mailSame(2,$reader->setSourceFile($mergedPath),'Report and attached PDF page combined');
    $size=$reader->getTemplateSize($reader->importPage(2));
    mailCheck(abs($size['width']-120)<0.2&&abs($size['height']-80)<0.2,'Appended landscape dimensions preserved');
    mailSame($before,glob(sys_get_temp_dir().'/wenzel-lead-report-*'),'Temporary report cleaned after success');
    $pdo->exec("UPDATE lead_documents SET storage_path='missing-file.pdf' WHERE mime_type='application/pdf'");
    mailThrows(static fn()=>App\Services\LeadPdfService::withDocuments($pdo,31,7,$root),'nicht gefunden');
    mailSame($before,glob(sys_get_temp_dir().'/wenzel-lead-report-*'),'Temporary report cleaned on attachment failure');
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($root);
}
echo "lead PDF service test passed\n";
