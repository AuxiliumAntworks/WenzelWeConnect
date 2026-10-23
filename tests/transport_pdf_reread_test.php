<?php
declare(strict_types=1);
require __DIR__.'/support/transport_order_fixture.php';
use App\Services\TransportOrderDraft;
$form=bin2hex(random_bytes(24));$part=bin2hex(random_bytes(16));$binding=bin2hex(random_bytes(32));
$path=TransportOrderDraft::path($form,$part,'order');mkdir(dirname($path),0700,true);transportPdf($path);copy($path,dirname($path).'/delivery.pdf');
$documents=['order'=>TransportOrderDraft::validatePdf($path,'order.pdf'),'delivery'=>TransportOrderDraft::validatePdf(dirname($path).'/delivery.pdf','delivery.pdf')];
$draft=['receipt'=>null,'attempts'=>0,'binding'=>$binding,'parts'=>[$part=>['documents'=>$documents,'extracted'=>[]]]];
function rejection(callable $fn):void {try{$fn();}catch(DomainException){return;}throw new RuntimeException('Expected rejection');}
try {
    $_ENV['TRANSPORT_PDFTOTEXT_BIN']='/missing/pdftotext';
    $failed=TransportOrderDraft::upload($draft,$form,[],$part);
    transportCheck(!str_contains(implode(' ',$failed['extracted']['warnings']),'Adresslayout'),'Unavailable extractor misdiagnosed as unknown layout');
    $_ENV['TRANSPORT_PDFTOTEXT_BIN']=getenv('WC_TEST_PDFTOTEXT_BIN')?:'/opt/homebrew/bin/pdftotext';
    $result=TransportOrderDraft::upload($draft,$form,[],$part);
    transportCheck($result['id']===$part && $result['documents']===$documents && count($draft['parts'])===1,'Reread mutated documents or duplicated part');
    transportCheck($result['extracted']['fields']['pickup_city']==='Graz' && $result['extracted']['fields']['delivery_city']==='Hamburg','Reread did not recover after installation');
    transportCheck(hash_file('sha256',$path)===$documents['order']['sha256'],'Original file changed');
    rejection(fn()=>TransportOrderDraft::upload($draft,$form,[],str_repeat('f',32)));
    rejection(fn()=>TransportOrderDraft::upload($draft,$form,[]));
    $draft['receipt']=['id'=>1];rejection(fn()=>TransportOrderDraft::upload($draft,$form,[],$part));
    $draft['receipt']=null;$draft['attempts']=80;rejection(fn()=>TransportOrderDraft::upload($draft,$form,[],$part));
    echo "Stored PDF reread: missing-tool recovery, no duplicate or file change, invalid/new/committed part and quota guards passed.\n";
} finally {TransportOrderDraft::removeFiles($form);@unlink(TransportOrderDraft::root().'/budget-'.hash('sha256',$binding).'.json');}
