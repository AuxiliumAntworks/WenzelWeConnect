<?php
// Native integration: current server projections, unchanged renderers, real access and snapshots.
require __DIR__.'/OfferSpotDispatcherShowReference.php';
$commentsReader = new App\Tenancy\TenantOfferShowComments($pdo);
$setCommentRight = static function(int $value) use ($pdo,$w): void {
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.comments.view',$value) ON DUPLICATE KEY UPDATE is_allowed=$value");
};
$setCommentRight(1);
App\Services\OfferNoteService::ensureSchema($pdo);
// Prepare only synthetic legacy schemas before enforcing read-only access.
App\Services\OfferCommentService::forOffer($pdo,9940);
$historyState = static function() use ($pdo): string {
    $data=['tables'=>$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)];
    foreach(['offers','leads','offer_notes','unavailable_notes','users','user_tenant_memberships','tenant_user_action_overrides','offer_block_instances'] as $table) {
        if(!in_array($table,$data['tables'],true))continue;
        $data[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
    }
    return serialize($data);
};
$readComments = static function(int $actor=1,?int $tenant=null,int $id=9940) use ($pdo,$w,$commentsReader,$historyState): array {
    $before=$historyState();$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
    OfferOverviewTestPdo::$forbidWrites=true;OfferOverviewTestPdo::$writeAttempts=0;
    $GLOBALS['validation_forbid_global_pdo']=true;$GLOBALS['validation_global_pdo_calls']=0;
    try { return $commentsReader->data($actor,$tenant??$w,$id); }
    finally {
        OfferOverviewTestPdo::$forbidWrites=false;$GLOBALS['validation_forbid_global_pdo']=false;
        repairAssert($pdo->inTransaction(),'Comment adapter ended snapshot');$pdo->rollBack();
        repairAssert(OfferOverviewTestPdo::$writeAttempts===0&&$GLOBALS['validation_global_pdo_calls']===0,'Comment adapter attempted writes/global PDO');
        repairAssert($historyState()===$before,'Comment adapter changed saved data');
    }
};
$compareComments = static function(string $case) use ($pdo,$readComments,$overview,$w): void {
    $ref=(new App\Services\OfferShowDataServiceOverviewReference())->comments($pdo,9940);
    $actual=$readComments();
    repairAssert($actual['offerNotes']===$ref['notes']&&$actual['offerCommentLeads']===$ref['leads']&&$actual['offerCommentCount']===$ref['count']&&$actual['commentErrors']===[],'Legacy comment projection differs: '.$case);
    $oldHtml=App\Views\OfferCommentRenderer::render(9940,$ref['notes'],$ref['leads'],'<input name="_csrf" value="synthetic">');
    $newHtml=App\Views\OfferCommentRenderer::render(9940,$actual['offerNotes'],$actual['offerCommentLeads'],'<input name="_csrf" value="synthetic">');
    repairAssert($oldHtml===$newHtml,'Comment renderer output changed: '.$case);
    if(($dir=getenv('WECONNECT_SHOW_HISTORY_EVIDENCE'))&&is_dir($dir)){
        file_put_contents($dir.'/'.md5($case).'-before.html',$oldHtml);
        file_put_contents($dir.'/'.md5($case).'-after.html',$newHtml);
    }
    $page=$overview->data(1,$w,9940);
    repairAssert(array_intersect_key($page,$actual)===$actual,'Comment data missing from overview: '.$case);
};
$compareComments('empty');
$insertLead=$pdo->prepare('INSERT INTO leads(id,tenant_id,customer_id,offer_id,responsible_user_id,created_by,lead_type_code,status_code,subject,description,source,created_at) VALUES(?,?,?,?,1,?,?,?,?,?,"offer_comment",?)');
for($i=0;$i<15;$i++) {
    $text=$i===14?'Änderung & <b>mehr</b>':($i===13?'':"Zeile $i\nZweite Zeile");
    if($i===12)$text=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Historischer <b>Editor</b>']]]]);
    $pdo->prepare('INSERT INTO offer_notes(id,offer_id,user_id,note_text,created_at,updated_at) VALUES(?,9940,?,?,?,?)')->execute([15000+$i,$i===14?null:2,$text,'2026-10-12 10:00:00','2026-10-12 10:00:00']);
    $insertLead->execute([15000+$i,$i===14?null:$w,1,9940,$i===14?null:2,$i===13?'phone':'comment',$i===13?'historical_custom':'open','Kommentar '.$i,$text,'2026-10-12 10:00:00']);
}
$compareComments('limits, tied dates, plaintext, HTML, editor JSON, unknown author/status, legacy null tenant/type');
repairAssert(array_column($readComments()['offerNotes'],'id')===range(15014,15003)&&count($readComments()['offerCommentLeads'])===12,'Separate 12-row limits/order not exercised');
$pdo->exec("UPDATE users SET status='locked' WHERE id=2");$compareComments('historical inactive author');$pdo->exec("UPDATE users SET status='active' WHERE id=2");
$pdo->prepare('UPDATE users SET name=? WHERE id=2')->execute([str_repeat('Langer Name ',8)]);
$compareComments('long names');
$clean=$readComments();
foreach([[15100,$g,1,9940],[15101,$w,2,9940],[15102,$w,1,9941],[15103,$g,1,9943],[15104,$w,1,9940],[15105,$w,1,9940]] as [$id,$tenant,$customer,$offer]) {
    $insertLead->execute([$id,$tenant,$customer,$offer,2,'comment','open','SECRET-'.$id,'NO DISCLOSURE','2026-10-12 11:00:00']);
}
$pdo->exec("UPDATE leads SET deleted_at=NOW() WHERE id=15104; UPDATE leads SET source='mail_import' WHERE id=15105");
$pdo->exec("INSERT INTO offer_notes(id,offer_id,user_id,note_text,created_at,updated_at) VALUES(15100,9943,2,'FOREIGN NOTE',NOW(),NOW())");
repairAssert($readComments()===$clean,'Foreign tenant/customer/offer, deleted lead or unrelated source leaked or displaced valid rows');
$setCommentRight(0);$denied=$readComments();
repairAssert(!$denied['canViewOfferComments']&&$denied['offerNotes']===[]&&$denied['offerCommentLeads']===[]&&$denied['offerCommentCount']===0,'Shared comment right failed to hide notes/leads/count');
$setCommentRight(1);
foreach([9943,9944] as $id)$fails(fn()=>$readComments(1,$w,$id));$fails(fn()=>$readComments(1,$g,9940));
try{$commentsReader->data(1,$w,9940);throw new RuntimeException('No snapshot accepted');}catch(LogicException){}
$_ENV['TENANT_OFFER_READS']='0';try{$fails(fn()=>$readComments());}finally{$_ENV['TENANT_OFFER_READS']='1';}
$before=$readComments();OfferOverviewTestPdo::$beforeHeader=static function() use ($other,$w): void {
    $other->beginTransaction();
    $other->exec("UPDATE offer_notes SET note_text='NEW NOTE' WHERE id=15014; UPDATE leads SET description='NEW COMMENT' WHERE id=15014");
    $other->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.comments.view'");$other->commit();
};
$during=$overview->data(1,$w,9940);repairAssert(array_intersect_key($during,$before)===$before,'Mixed notes/comments/permission generations');
repairAssert(!$readComments()['canViewOfferComments'],'Comment revocation stale on next snapshot');
$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
repairAssert($readComments()['offerNotes'][0]['note_text']==='NEW NOTE','Sysadmin without membership/with deny cannot read notes');
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$readComments());
$pdo->exec("UPDATE users SET status='active' WHERE id=1");$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$fails(fn()=>$readComments());
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$setCommentRight(1);
$pdo->exec('RENAME TABLE offer_notes TO unavailable_notes');
try{$broken=$readComments();repairAssert($broken['offerNotes']===[]&&count($broken['commentErrors'])===1&&count($broken['offerCommentLeads'])===12,'Note read error leaked partial rows or hid independent comments');}
finally{$pdo->exec('RENAME TABLE unavailable_notes TO offer_notes');}
$pdo->exec('ALTER TABLE leads RENAME COLUMN tenant_id TO unavailable_tenant_id');
try{$broken=$readComments();repairAssert($broken['offerCommentLeads']===[]&&count($broken['commentErrors'])===1&&count($broken['offerNotes'])===12,'Missing tenant schema weakened filtering or hid independent notes');}
finally{$pdo->exec('ALTER TABLE leads RENAME COLUMN unavailable_tenant_id TO tenant_id');}
echo "Offer comments: exact server data/HTML, shared right, limits/order/historical content, conflicting tenant/customer/source, account/Sysadmin, concurrent revocation and read-only boundaries passed.\n";

// Existing dispatcher priority, including users without a current membership: display only.
$pdo->exec("DELETE FROM offer_contact_assignments WHERE offer_id=9940 AND assignment_role='dispatcher'");
$pdo->exec("INSERT INTO users(id,status,name,email) VALUES(15200,'active','Historische Disposition','history@example.invalid'),(15201,'invited','Eingeladene Disposition','invited@example.invalid'),(15202,'locked','Gesperrte Disposition','locked@example.invalid')");
$pdo->exec('CREATE TABLE IF NOT EXISTS spot_price_requests(id INT PRIMARY KEY,offer_id INT,status_code VARCHAR(40),responded_by INT,responded_at DATETIME,updated_at DATETIME)');
$pdo->exec('CREATE TABLE IF NOT EXISTS spot_price_request_dispatchers(id INT PRIMARY KEY,request_id INT,user_id INT)');
$pdo->exec("INSERT INTO spot_price_requests VALUES(15200,9940,'answered',15200,'2026-10-12 10:00:00','2026-10-12 10:00:00'),(15201,9943,'answered',15201,'2026-10-12 11:00:00','2026-10-12 11:00:00')");
$pdo->exec('INSERT INTO spot_price_request_dispatchers VALUES(15200,15200,15201)');
$pdo->exec("INSERT INTO offer_block_instances(id,offer_id,is_enabled,data_json) VALUES(15200,9940,1,'{}'),(15201,9943,1,'{\"spot_dispatcher_user_id\":15201}')");
$compareDispatcher=static function(string $case) use ($pdo,$overview,$w): array {
    $expected=[];
    foreach(App\Services\OfferSpotDispatcherShowReference::recipients($pdo,9940,false) as $row)$expected[]=$row+['role_title'=>'Disposition','assignment_show_on_pdf'=>1];
    OfferOverviewTestPdo::$forbidWrites=true;OfferOverviewTestPdo::$writeAttempts=0;
    try{$actual=$overview->data(1,$w,9940)['dispatcherContacts'];}finally{OfferOverviewTestPdo::$forbidWrites=false;}
    repairAssert($actual===$expected&&OfferOverviewTestPdo::$writeAttempts===0,'Dispatcher reference differs/write attempted: '.$case);
    repairAssert(App\Views\OfferContactCardRenderer::multiple('Disponenten',$actual,9940)===App\Views\OfferContactCardRenderer::multiple('Disponenten',$expected,9940),'Dispatcher card markup changed: '.$case);
    return $actual;
};
$pdo->exec('UPDATE offers SET spot_dispatcher_user_id=15201 WHERE id=9940');
repairAssert(array_column($compareDispatcher('offer priority; invited; no membership'),'id')===[15201],'Saved offer dispatcher did not win');
$pdo->exec('UPDATE offers SET spot_dispatcher_user_id=15202 WHERE id=9940');
repairAssert($compareDispatcher('locked selected user does not revive fallback')===[],'Inactive dispatcher incorrectly replaced');
$pdo->exec('UPDATE offers SET spot_dispatcher_user_id=NULL WHERE id=9940');
$pdo->exec("UPDATE offer_block_instances SET data_json='{\"spot_dispatcher_user_id\":15201}' WHERE id=15200");
repairAssert(array_column($compareDispatcher('block priority'),'id')===[15201],'Saved block dispatcher did not win');
$pdo->exec('UPDATE offer_block_instances SET is_enabled=0 WHERE id=15200');
repairAssert(array_column($compareDispatcher('answered request; disabled block'),'id')===[15200],'Latest answered request dispatcher missing');
$pdo->exec('UPDATE spot_price_requests SET responded_by=NULL WHERE id=15200');
repairAssert(array_column($compareDispatcher('request assigned user fallback'),'id')===[15201],'Request assignee missing');
$pdo->exec("UPDATE spot_price_requests SET status_code='open' WHERE id=15200");
repairAssert($compareDispatcher('unanswered/foreign requests excluded')===[],'Unanswered or foreign request leaked');
$pdo->exec('UPDATE offers SET spot_dispatcher_user_id=15200 WHERE id=9940');
$pdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role) VALUES(9940,9952,'dispatcher')");
repairAssert(array_column($overview->data(1,$w,9940)['dispatcherContacts'],'id')===[9952],'Direct contacts lost priority');
$pdo->exec("DELETE FROM offer_contact_assignments WHERE offer_id=9940 AND assignment_role='dispatcher'");
$before=$overview->data(1,$w,9940)['dispatcherContacts'];
OfferOverviewTestPdo::$beforeHeader=static function()use($other):void{$other->exec('UPDATE offers SET spot_dispatcher_user_id=15201 WHERE id=9940');};
repairAssert($overview->data(1,$w,9940)['dispatcherContacts']===$before,'Mixed dispatcher generations');
repairAssert(array_column($overview->data(1,$w,9940)['dispatcherContacts'],'id')===[15201],'Next dispatcher snapshot stale');
repairAssert((int)$pdo->query('SELECT COUNT(*) FROM user_tenant_memberships WHERE user_id IN(15200,15201)')->fetchColumn()===0,'Historical display created memberships');
$fails(fn()=>$overview->data(15200,$w,9940));
echo "Offer historical dispatcher: exact current-server data/card output, direct/offer/block/request priority, invited/locked users, no membership grants, foreign offers and concurrent snapshots passed.\n";
