<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use App\Services\{TransportDocumentTextExtractor,TransportDocumentParser};
$root=realpath(__DIR__.'/..');
if(!str_starts_with($root,'/private/tmp/'))throw new RuntimeException('Isolated copy required');
if(($argv[1]??'')==='restricted') {
    if(ini_get('open_basedir')!==$root)throw new RuntimeException('Missing filesystem restriction');
    if(@is_file($argv[2]))throw new RuntimeException('Binary should be outside open_basedir');
    $text=(new TransportDocumentTextExtractor($argv[2]))->extract($argv[3]);
    $data=TransportDocumentParser::parse($text)['fields'];
    if($data['pickup_city']!=='Graz' || $data['delivery_city']!=='Hamburg')throw new RuntimeException('Address extraction failed under open_basedir');
    echo "Restricted extraction passed\n";exit;
}
require __DIR__.'/support/transport_order_fixture.php';
$dir=$root.'/tmp/pdf-runtime-test';if(!is_dir($dir))mkdir($dir,0700,true);
$pdf=$dir.'/synthetic.pdf';transportPdf($pdf);
$bin=getenv('WC_TEST_PDFTOTEXT_BIN')?:'/opt/homebrew/bin/pdftotext';
try {
    $process=proc_open([PHP_BINARY,'-d','open_basedir='.$root,__FILE__,'restricted',$bin,$pdf],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    if(proc_close($process)!==0)throw new RuntimeException($out.$err);
    foreach(['/missing/pdftotext','pdftotext'] as $bad) {
        try{(new TransportDocumentTextExtractor($bad))->extract($pdf);throw new LogicException('Unavailable binary accepted');}
        catch(RuntimeException $e){if(!str_contains($e->getMessage(),'nicht eingerichtet'))throw $e;}
    }
    echo $out."Missing executable and relative path fail closed.\n";
} finally {unlink($pdf);rmdir($dir);}
