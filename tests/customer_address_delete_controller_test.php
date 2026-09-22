<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
$run=static function(array $input):array {
    $command=escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/support/customer_address_delete_worker.php').' '.escapeshellarg(json_encode($input,JSON_THROW_ON_ERROR));
    $output=shell_exec($command);return json_decode($output,true,512,JSON_THROW_ON_ERROR);
};
$post=['customer_id'=>1,'id'=>10,'_csrf'=>'fixture'];
foreach (['denied'=>'forbidden','logged_out'=>'login required'] as $flag=>$message) {
    $result=$run([$flag=>true,'post'=>$post]);mailSame($message,$result['error'],'Access rejected');mailSame(1,$result['remaining'],'Unauthorized address remains');mailSame([],$result['audit'],'No unauthorized audit mutation');
}
$result=$run(['post'=>array_replace($post,['_csrf'=>'invalid'])]);mailSame('csrf',$result['error'],'CSRF rejected before delete');mailSame(1,$result['remaining'],'Bad CSRF preserves address');
$result=$run(['post'=>array_replace($post,['customer_id'=>2])]);mailSame(1,$result['remaining'],'Cross-company address cannot be deleted');mailCheck(!$result['flash']['success'],'Ownership error shown');
$result=$run(['linked'=>true,'post'=>array_replace($post,['return_to'=>'edit'])]);mailSame(1,$result['remaining'],'Used address remains');mailCheck(str_contains($result['flash']['message'],'Angebote'),'Blocker shown');mailSame(['Location: /system/customer-address/edit?customer_id=1&id=10'],$result['headers'],'Blocked delete returns to edit');
foreach (['customer'=>'/system/customers/show?id=1#customer-tab-panel-addresses','list'=>'/system/customer-addresses','https://evil.invalid'=>'/system/customers/show?id=1#customer-tab-panel-addresses'] as $returnTo=>$url) {
    $result=$run(['post'=>array_replace($post,['return_to'=>$returnTo])]);
    mailSame(0,$result['remaining'],'Authorized unused address deleted');mailCheck($result['flash']['success'],'Success visible');
    mailSame(['Location: '.$url],$result['headers'],'Return URL restricted to local destinations');
    mailSame(1,count($result['audit']),'Deletion audited');mailSame('Loading',$result['audit'][0][2]['name'],'Audit contains before snapshot');mailSame(null,$result['audit'][0][3],'Audit records deletion');
}
echo "customer address delete controller tests passed\n";
