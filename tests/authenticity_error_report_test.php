<?php
declare(strict_types=1);
function expectProofReport(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$root=realpath(sys_get_temp_dir()).'/authenticity-errors-'.bin2hex(random_bytes(6));mkdir($root,0700);
try {
    foreach(['disabled','registry','database','success'] as $mode) {
        $dir=$root.'/'.$mode;mkdir($dir,0700);
        $process=proc_open([PHP_BINARY,__DIR__.'/support/authenticity_error_worker.php',$mode,$dir],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        $out=stream_get_contents($pipes[1]);$log=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
        expectProofReport($exit===0,'Worker failed: '.$mode.' '.$log);
        $response=json_decode($out,true,512,JSON_THROW_ON_ERROR);
        expectProofReport($response['handled']===true,'Public router dispatches '.$mode);
        $reports=glob($dir.'/reports/*.json')?:[];
        if($mode==='success') {
            expectProofReport($response['status']===200&&$response['body']===['matches'=>[]]&&!$reports,'Successful lookup stays unchanged without report');continue;
        }
        expectProofReport($response['status']===503,'Unavailable remains HTTP 503: '.$mode);
        expectProofReport($response['body']===['error'=>'Die Prüfung ist derzeit nicht verfügbar. Bitte versuchen Sie es später erneut.'],'No diagnostics exposed publicly');
        expectProofReport(count($reports)===1,'Exactly one diagnostic report');
        $report=json_decode(file_get_contents($reports[0]),true,512,JSON_THROW_ON_ERROR)['report'];
        expectProofReport($report['http_status']===503&&$report['path']==='/check/verify','Actual status and route retained');
        expectProofReport($report['file']!==''&&$report['line']>0&&count($report['trace'])>0,'Captured cause includes source and trace');
        expectProofReport(!str_contains(json_encode($report),str_repeat('a',64)),'Submitted fingerprint is not logged');
        $expected=['disabled'=>'AUTHENTICITY_CHECK_ENABLED','registry'=>'Prüfung vorübergehend nicht verfügbar.','database'=>'app_tenants'];
        expectProofReport(str_contains($report['message'],$expected[$mode]),'Concrete cause retained: '.$mode);
        expectProofReport(str_contains($log,'HTTP 503'),'Log uses actual status');
    }
    echo "Authenticity diagnostics: router, disabled switch, storage/database failure, privacy and successful lookup passed.\n";
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST)as $file)$file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());rmdir($root);
}
