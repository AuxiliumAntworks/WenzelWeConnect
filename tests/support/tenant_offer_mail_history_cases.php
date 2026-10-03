<?php
declare(strict_types=1);

// The parent test guards the synthetic-only MariaDB socket. No FKs here, so even
// incorrectly imported child rows must be excluded by the read service itself.
$mailTables=['tenant_offer_deliveries','tenant_offer_internal_deliveries','tenant_offer_customer_link_deliveries','tenant_offer_sent_notifications'];
foreach($mailTables as $table){
    $extra=match($table){
        'tenant_offer_customer_link_deliveries'=>',link_id BIGINT',
        'tenant_offer_sent_notifications'=>',delivery_id BIGINT,error_message VARCHAR(1000)',
        default=>'',
    };
    $pdo->exec("CREATE TABLE $table(id BIGINT PRIMARY KEY,tenant_id INT,offer_id INT,recipient VARCHAR(254),subject VARCHAR(255),status VARCHAR(30),created_at DATETIME(6),reconciliation_reason VARCHAR(1000) $extra)");
}
$pdo->exec('CREATE TABLE tenant_offer_customer_links(id BIGINT PRIMARY KEY,tenant_id INT,offer_id INT,revoked_at DATETIME,token_hash VARCHAR(64))');
$pdo->exec("INSERT INTO tenant_offer_customer_links VALUES(1,$w,1,NOW(),'PRIVATE-LINK-TOKEN'),(2,$g,1,NULL,'PRIVATE-FOREIGN-TOKEN'),(3,$w,4,NULL,'PRIVATE-OTHER-OFFER')");
$insertMail=static function(string $table,int $id,int $tenant,int $offer,string $status='sent',array $extra=[],string $time='2026-10-03 12:00:00')use($pdo):void {
    $data=['id'=>$id,'tenant_id'=>$tenant,'offer_id'=>$offer,'recipient'=>'stored-'.$id.'@example.invalid','subject'=>$table.' '.$id,'status'=>$status,'created_at'=>$time,'reconciliation_reason'=>'Historical clarification'];
    $data=array_merge($data,$extra);
    $pdo->prepare('INSERT INTO '.$table.' ('.implode(',',array_keys($data)).') VALUES ('.implode(',',array_fill(0,count($data),'?')).')')->execute(array_values($data));
};
foreach($mailTables as $table){
    $extra=match($table){'tenant_offer_customer_link_deliveries'=>['link_id'=>1],'tenant_offer_sent_notifications'=>['delivery_id'=>1,'error_message'=>'Recorded follow-up error'],default=>[]};
    $insertMail($table,1,$w,1,$table==='tenant_offer_sent_notifications'?'pending':'sent',$extra);
    $insertMail($table,2,$w,1,'uncertain',$extra);
    $insertMail($table,90,$g,1,'sent',$extra,'2026-10-04 12:00:00');
    $insertMail($table,91,$w,4,'sent',$extra,'2026-10-04 12:00:00');
    $insertMail($table,92,$w,6,'sent',$extra,'2026-10-04 12:00:00');
}
foreach([2,3,999] as $link){$insertMail('tenant_offer_customer_link_deliveries',100+$link,$w,1,'sent',['link_id'=>$link],'2026-10-04 12:00:00');}
foreach([90,91,999] as $delivery){$insertMail('tenant_offer_sent_notifications',200+$delivery,$w,1,'sent',['delivery_id'=>$delivery,'error_message'=>'Foreign follow-up secret'],'2026-10-04 12:00:00');}
$mailSnapshot=static function()use($pdo,$mailTables):string {
    $rows=[];foreach(array_merge($mailTables,['tenant_offer_customer_links']) as $table){$rows[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll();}
    return hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));
};
$beforeMail=$mailSnapshot();
$completeMail=$read()['mailLogs'];
repairAssert(count($completeMail)===20,'Global mail limit changed');
$keys=array_map(static fn(array $row):string=>($row['source']??'legacy').':'.$row['id'],$completeMail);
$expected=[];$sortedTables=$mailTables;rsort($sortedTables,SORT_STRING);
foreach($sortedTables as $table){$expected[]=$table.':2';$expected[]=$table.':1';}
repairAssert(array_slice($keys,0,8)===$expected,'Tied IDs/timestamps merged, misordered or foreign delivery exposed');
repairAssert(count(array_unique($keys))===20,'Duplicate history identity');
repairAssert($completeMail[8]['source']==='tenant_offer_approval_notifications' && $completeMail[8]['status']==='blocked','Approval history disappeared');
repairAssert($completeMail[16]===$legacyMail[0],'Original mail history not preserved verbatim');
foreach(array_slice($completeMail,0,8) as $row){
    repairAssert($row['to_email']==='stored-'.$row['id'].'@example.invalid','Historical recipient re-resolved');
    repairAssert($row['status']===($row['id']===2?'uncertain':($row['source']==='tenant_offer_sent_notifications'?'pending':'sent')),'Delivery state changed');
    repairAssert($row['error_message']===($row['source']==='tenant_offer_sent_notifications'?'Recorded follow-up error':null),'Clarification was invented as mail failure');
}
repairAssert(!str_contains(json_encode($completeMail),'PRIVATE-') && !str_contains(json_encode($completeMail),'Foreign follow-up secret'),'Link token or unrelated details exposed');
repairAssert($mailSnapshot()===$beforeMail && $historySnapshot()===$historyBefore && $snapshot()===$before,'Mail history read changed data');
repairAssert($read(2)['mailLogs']===[],'Another visible offer inherited mail');
// Enough newer rows in one source to require its local limit and the global limit.
foreach(range(10,34) as $i){$insertMail('tenant_offer_internal_deliveries',$i,$w,1,['sending','sent','uncertain','failed'][$i%4],[],sprintf('2026-10-05 12:00:00.%06d',$i));}
$latest=$read()['mailLogs'];
repairAssert(array_column($latest,'id')===range(34,15) && count(array_unique(array_column($latest,'source')))===1,'Source/global limit is not the newest 20 across all evidence');
repairAssert(count(array_unique(array_column($latest,'status')))===4,'Delivery status variants lost');
echo "PASS: all six mail sources, original destinations/states, source/id collisions, global newest-20, revoked-link history, foreign/missing linked objects, no token exposure and no writes.\n";
