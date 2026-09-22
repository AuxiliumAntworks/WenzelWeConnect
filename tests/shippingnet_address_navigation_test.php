<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
$root=sys_get_temp_dir().'/sn-navigation-'.bin2hex(random_bytes(5));mkdir($root,0700);
$id=str_repeat('a',32);file_put_contents($root.'/'.$id.'.json',json_encode(['id'=>$id,'kind'=>'preview','status'=>'completed']));
try {
    $body=['_csrf'=>'fixture','job_id'=>$id,'category'=>'branch','page'=>'7','previous_decisions'=>json_encode([60=>['action'=>'assign','customer_id'=>2]]),'decision'=>[2=>['action'=>'new_branch','customer_id'=>1],3=>['action'=>'']]];
    foreach (['category','page'] as $mode) {
        if ($mode==='page') {unset($body['category']);$body['current_category']='branch';$body['action']='page';}
        $process=proc_open([PHP_BINARY,__DIR__.'/support/shippingnet_address_navigation_worker.php',$root,json_encode($body)],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        mailSame(0,proc_close($process),'Navigation controller completed: '.$err);
        $result=json_decode($out,true,512,JSON_THROW_ON_ERROR);
        mailSame(['Location: /system/settings/shippingnet-companies?job='.$id.'&category=branch&page='.($mode==='category'?'1':'7')],$result['headers'],'Controller preserves filter, resets page only for category switch');
        mailSame(2,$result['draft'][$id][60]['customer_id'],'Decision outside visible page retained');
        mailSame('new_branch',$result['draft'][$id][2]['action'],'Visible decision persisted in session draft');
        mailCheck(!isset($result['draft'][$id][3]),'Empty decision not promoted to an action');
        mailSame(1,count(glob($root.'/*.json')),'Navigation never enqueues another import');
    }
    echo "shippingnet address navigation tests passed\n";
} finally {unlink($root.'/'.$id.'.json');rmdir($root);}
