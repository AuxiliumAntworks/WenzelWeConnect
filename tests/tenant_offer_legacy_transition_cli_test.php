<?php
declare(strict_types=1);

// Invalid commands must stop before bootstrap/database access; this test has no database.
$tool=dirname(__DIR__).'/tools/register-historical-offer-approval.php';
$cases=[
    [['--help'],0,'Nur-Lese-Vorschau'],
    [[],1,'Positive ID erforderlich'],
    [['--actor=1','--tenant=1','--offer=2','--apply'],1,'Vorschau-Hash'],
    [['--actor=1','--tenant=1','--offer=2','--apply','--expected='.str_repeat('a',64)],1,'Auftragsschlüssel'],
    [['--actor=1','--tenant=1','--offer=2','--expected='.str_repeat('a',64)],1,'nur zusammen mit --apply'],
    [['--actor=1','--tenant=1','--offer=2','--all'],1,'Unbekanntes Argument'],
    [['--actor=1','--tenant=1','--offer=2','--offer=3'],1,'Argument doppelt'],
    [['--actor=1','--tenant=1','--offer=2','--apply','--apply'],1,'Argument doppelt'],
    [['--actor=0','--tenant=1','--offer=2'],1,'Positive ID erforderlich'],
    [['--actor=1','--tenant=-1','--offer=2'],1,'Positive ID erforderlich'],
    [['--actor=1','--tenant=1','--offer=2x'],1,'Positive ID erforderlich'],
    [['--actor=1','--tenant=1','--offer='.str_repeat('9',60)],1,'Positive ID erforderlich'],
];
foreach($cases as [$arguments,$expectedExit,$message]){
    $process=proc_open([PHP_BINARY,$tool,...$arguments],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($process))throw new RuntimeException('CLI launch failed');
    fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    if(proc_close($process)!==$expectedExit||!str_contains($stdout.$stderr,$message))throw new RuntimeException('CLI guard failed: '.json_encode($arguments));
}
echo "Historical transition CLI: help and 11 invalid/incomplete commands stop before database access.\n";
