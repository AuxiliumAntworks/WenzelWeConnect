<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
$worker=__DIR__.'/support/user_access_worker.php';
$cases=[];
foreach (['edit','editRole','reassignRecords','invite','profile'] as $method) {
    foreach (['anonymous','csrf',...($method==='profile'?[]:['denied'])] as $mode) { $cases[]=['UserAdministrationController',$method,$mode]; }
}
foreach (['inviteLogin','devicePairing'] as $method) { $cases[]=['AuthenticationController',$method,'csrf']; }
foreach ($cases as [$class,$method,$mode]) {
    $process=proc_open([PHP_BINARY,$worker,'App\\Http\\Controller\\'.$class,$method,$mode],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    mailSame(0,proc_close($process),$class.'::'.$method.' '.$mode.' worker '.$error);
    $data=json_decode($output,true,512,JSON_THROW_ON_ERROR);
    mailSame($mode==='anonymous'?401:($mode==='csrf'?419:403),$data['status'],$class.'::'.$method.' '.$mode.' rejected');
    mailSame(0,$data['queries'],'No storage before access checks');
    if ($class==='UserAdministrationController' && $method!=='profile' && $mode!=='anonymous') { mailCheck(in_array('users.manage',$data['checks'],true),'User administration permission checked'); }
}
echo "user controller access tests passed\n";
