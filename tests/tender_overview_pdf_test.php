<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
require __DIR__.'/support/tender_overview_fixture.php';
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$report=tenderOverviewFixture();
[$css,$html,$footer]=App\Views\TenderOverviewPdfRenderer::render($report,App\Views\QrCodeRenderer::dataUri($report['url']));
foreach(['Grunddaten','Dokumente','Freigabe','Abgabe','Zeitachse','Ausschreibung abgegeben','08:59','Durch neuere Version ersetzt','QR-Code','Anmeldung erforderlich'] as $needle)check(str_contains($html,$needle),'Missing '.$needle);
check(!str_contains($html,'REF-126'),'Cross-object content');
$report['tender']['description']='<img src="https://example.invalid/tracker"> & <script>evil</script>';
[, $escaped]=App\Views\TenderOverviewPdfRenderer::render($report,'data:image/svg+xml;base64,AA==');
check(!str_contains($escaped,'<script>')&&!str_contains($escaped,'src="https://example.invalid/tracker"'),'Untrusted HTML');
$report=tenderOverviewFixture();$report['approval']=null;$report['submission']=null;$report['documents']=[];
[, $empty]=App\Views\TenderOverviewPdfRenderer::render($report,'');
foreach(['Keine Dokumente vorhanden.','Keine Freigaberunde vorhanden','Keine Abgabe dokumentiert.'] as $needle)check(str_contains($empty,$needle),'Empty '.$needle);
$events=App\Services\TenderOverviewTimeline::build(['created_at'=>'invalid','submission_deadline'=>null],[],null,null,'2026-10-02 09:00:00');
check(count($events)===1,'Invented dates');
$events=tenderOverviewFixture()['timeline'];$dates=array_column($events,'at');$sorted=$dates;sort($sorted);check($dates===$sorted,'Chronology');
$service=new App\Services\TenderOverviewPdfService();
$out=$argv[1]??sys_get_temp_dir().'/weconnect-overview-pdf-test';if(!is_dir($out))mkdir($out,0700,true);
foreach(['standard'=>false,'long'=>true] as $name=>$long){$file=$service->create(tenderOverviewFixture($long));check(str_starts_with($file['bytes'],'%PDF-'),'Invalid PDF');file_put_contents($out.'/'.$name.'.pdf',$file['bytes']);}
echo "Overview PDF: sections, escaping, empty states, chronology and real mPDF standard/long rendering passed.\n";

$appendix=new Mpdf\Mpdf();$appendix->WriteHTML('<h1>ANHANG HOCHFORMAT</h1>');$appendix->AddPage('L');$appendix->WriteHTML('<h1>ANHANG QUERFORMAT</h1>');
$source=$appendix->Output('',Mpdf\Output\Destination::STRING_RETURN);
$report=tenderOverviewFixture();$report['appended_document_ids']=[11];
$merged=$service->create($report,[['name'=>'Anhang.pdf','bytes'=>$source]]);
file_put_contents($out.'/merged.pdf',$merged['bytes']);file_put_contents($out.'/appendix.pdf',$source);
$reader=new Mpdf\Mpdf();$base=$reader->setSourceFile($out.'/standard.pdf');$count=$reader->setSourceFile($out.'/merged.pdf');
check($count===$base+2,'Missing appendix pages or extra blank page');
$portrait=$reader->getTemplateSize($reader->importPage($count-1));$landscape=$reader->getTemplateSize($reader->importPage($count));
check($portrait['height']>$portrait['width']&&$landscape['width']>$landscape['height'],'Appendix orientation changed');
try{$service->create($report,[['name'=>'Kaputt.pdf','bytes'=>'%PDF-corrupt']]);throw new RuntimeException('Corrupt appendix accepted');}catch(DomainException $error){check(str_contains($error->getMessage(),'Kaputt.pdf'),'Failed appendix unidentified');}
echo "PDF append: exact page count, mixed orientation and corrupt-file all-or-nothing passed.\n";
