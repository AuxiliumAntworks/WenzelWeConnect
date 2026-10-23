<?php
declare(strict_types=1);
require __DIR__.'/support/transport_order_fixture.php';
use App\Services\{TransportDocumentParser,TransportDocumentTextExtractor,TransportOrderDraft,TransportOrderDraftCleanup,TransportOrderFields,TransportOrderUploadBudget};
function rejects(callable $fn,string $message): void {try {$fn();}catch(DomainException|RuntimeException){return;}throw new LogicException($message);}
$row=static fn(array $v): string=>implode('',array_map(static fn($s)=>str_pad($s,40),$v));
$text="Belegnummer/Datum: DEMO-1 / 22.10.2026\n".$row(['Lieferantenadresse:','Lieferadresse:','Rechnungsadresse:'])."\n".$row(['Supplier GmbH','Recipient GmbH','Invoice GmbH'])."\n".$row(['Testweg 1','Testweg 2','Testweg 3'])."\n".$row(['AT 8010 Graz','DE 20095 Hamburg','AT 1010 Wien'])."\n\nLiefertermin: 27.10.2026\nHinweis 30.10.2026";
$parsed=TransportDocumentParser::parse($text);
transportCheck($parsed['fields']['pickup_company']==='Supplier GmbH' && $parsed['fields']['delivery_city']==='Hamburg' && $parsed['fields']['delivery_date']==='2026-10-27' && $parsed['fields']['reference']==='DEMO-1','Labeled text extraction failed');
transportCheck(count($parsed['warnings'])===2,'Conflicting dates not flagged');
foreach(['','Unknown layout with arbitrary addresses'] as $unknown) transportCheck(count(array_filter(TransportDocumentParser::parse($unknown)['fields']))===0,'Unknown text guessed');
transportCheck(TransportDocumentParser::parse('Liefertermin: 31.02.2026')['fields']['delivery_date']==='','Invalid date normalized');
rejects(fn()=>(new TransportDocumentTextExtractor('/missing/pdftotext'))->extract('/tmp/unused'),'Missing extractor accepted');
$path=tempnam(sys_get_temp_dir(),'transport-validation-');
$form=bin2hex(random_bytes(24));$part=bin2hex(random_bytes(16));$binding=bin2hex(random_bytes(32));
try {
    file_put_contents($path,'not a PDF');rejects(fn()=>TransportOrderDraft::validatePdf($path,'fake.pdf'),'Non-PDF accepted');
    transportPdf($path);transportCheck(TransportOrderDraft::validatePdf($path,'real.pdf')['size']>0,'Valid PDF rejected');
    rejects(fn()=>TransportOrderDraft::validatePdf($path,'file.html'),'Wrong extension accepted');
    $h=fopen($path,'c');ftruncate($h,TransportOrderDraft::MAX_FILE_BYTES+1);fclose($h);clearstatcache(true,$path);rejects(fn()=>TransportOrderDraft::validatePdf($path,'large.pdf'),'Oversized PDF accepted');
    rejects(fn()=>TransportOrderDraft::path('../escape',$part,'order'),'Traversal accepted');
    $session=[];rejects(function()use(&$session,$form){TransportOrderDraft::get($session,$form);},'Foreign session accepted');
    $session['transport_orders'][$form]=['created'=>time()-TransportOrderDraft::TTL-1];rejects(function()use(&$session,$form){TransportOrderDraft::get($session,$form);},'Expired draft accepted');
    $draft=['parts'=>[$part=>[]]];$input=['parts'=>[transportInput($part)],'notes'=>''];$countries=['AT'=>'Austria','DE'=>'Germany'];
    $input['parts'][0]['pickup_city']=str_repeat('x',121);$input['parts'][0]['delivery_country']='ZZ';$input['parts'][0]['reviewed']='true';$input['notes']='{"blocks":[{"type":"raw","data":{"html":"<script>bad</script>"}}]}';
    $errors=TransportOrderFields::validate($input,$draft,$countries)['errors'];transportCheck(isset($errors['parts.0.pickup_city'],$errors['parts.0.delivery_country'],$errors['parts.0.reviewed'],$errors['notes']),'Server validation bypass');
    $input=['parts'=>[transportInput($part)],'notes'=>'{"blocks":[{"type":"paragraph","data":{"text":"<img src=x onerror=alert(1)><script>bad</script>safe"}}]}'];
    $result=TransportOrderFields::validate($input,$draft,$countries);transportCheck(!str_contains($result['notes'],'onerror') && !str_contains($result['notes'],'<script'),'Editor HTML not sanitized');
    for($i=0;$i<80;$i++)TransportOrderUploadBudget::consume($binding);
    rejects(fn()=>TransportOrderUploadBudget::consume($binding),'Budget bypass');
    $pdf=TransportOrderDraft::path($form,$part,'order');mkdir(dirname($pdf),0700,true);file_put_contents($pdf,'%PDF-synthetic');
    $dir=dirname(dirname($pdf));touch($dir,time()-TransportOrderDraft::TTL-3700);clearstatcache();
    transportCheck(TransportOrderDraftCleanup::run(false)['drafts']>=1 && is_file($pdf),'Dry run removed file');
    TransportOrderDraftCleanup::run(true);transportCheck(!file_exists($pdf),'Expired file retained');
    echo "Transport parser, manual fallback, limits, session/path isolation, Editor sanitization, shared upload budget and expiration cleanup passed.\n";
} finally {unlink($path);TransportOrderDraft::removeFiles($form);@unlink(TransportOrderDraft::root().'/budget-'.hash('sha256',$binding).'.json');}
