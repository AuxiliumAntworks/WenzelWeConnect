<?php
// Included only by the socket/ownership/marker-guarded synthetic MariaDB suite.
use App\Tenancy\TenantTenderSubmissionPreference as Preference;
use App\Tenancy\TenantTenderWorkspace as Workspace;
repairAssert(!Preference::ready($pdo),'Unexpected pre-migration preference table');
$prefData=['title'=>'Abgabeart Test','description'=>'','status_code'=>'draft','priority_code'=>'normal','submission_deadline'=>'','customer_contact_id'=>'1'];
$blocked(fn()=>$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$prefData,submissionInput:['submission_type'=>'mail']),'Unmigrated write accepted');
foreach([1,2] as $_repeat)foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/372_tender_submission_preferences.sql')) as $sql)$pdo->exec($sql);
$preferences=new Preference($pdo);
$mail=['submission_type'=>'mail','submission_email'=>' person@example.invalid '];
$key=bin2hex(random_bytes(16));
$prefId=$service->save(1,$w,0,1,'',$key,$prefData,submissionInput:$mail);
repairAssert($service->save(1,$w,0,1,'',$key,$prefData,submissionInput:$mail)===$prefId,'Preference create replay failed');
repairAssert($preferences->read(1,$w,$prefId)['submission_email']==='person@example.invalid','Email save/reload failed');
repairAssert($service->contacts(1,$w,1,'person@example.invalid')[0]['email']==='person@example.invalid','Email absent from search');
repairAssert((new App\Tenancy\TenantTenderContacts($pdo))->listing(1,$w,$service->find(1,$w,$prefId))[0]['email']==='person@example.invalid','Email absent from selected contacts');
$changePref=static function(array $input,?string $revision=null,int $actor=1)use($service,$preferences,$w,$prefId,$prefData):void{
 $current=$preferences->read($actor,$w,$prefId);
 $service->save($actor,$w,$prefId,1,Workspace::version($service->find($actor,$w,$prefId)),bin2hex(random_bytes(16)),$prefData,submissionInput:$input,submissionExpected:$revision??$current['expected']);
};
foreach([['submission_type'=>'fax'],['submission_type'=>[]],['submission_type'=>null],['submission_email'=>null],['submission_email'=>[]],['submission_email'=>"person@example.invalid\r\nBcc: x@example.invalid"],['submission_email'=>'bad'],['submission_email'=>str_repeat('x',255).'@example.invalid']] as $invalid){
 $blocked(fn()=>$changePref(array_replace($mail,$invalid)),'Invalid preference accepted');
}
$initial=$preferences->read(1,$w,$prefId);
$changePref(['submission_type'=>'portal']);
repairAssert($preferences->read(1,$w,$prefId)['submission_email']==='person@example.invalid','Inactive email lost');
$blocked(fn()=>$changePref($mail,$initial['expected']),'Stale preference revision accepted');
$changePref(['submission_type'=>'other']);
$changePref(['submission_type'=>'mail','submission_email'=>'']);
repairAssert($preferences->read(1,$w,$prefId)['submission_email']==='','Explicit email clearing failed');
// Old open forms retain metadata and their exact legacy audit payload/replay semantics.
$oldKey=bin2hex(random_bytes(16));$oldVersion=Workspace::version($service->find(1,$w,$prefId));
$service->save(1,$w,$prefId,1,$oldVersion,$oldKey,$prefData);
$service->save(1,$w,$prefId,1,$oldVersion,$oldKey,$prefData);
repairAssert($preferences->read(1,$w,$prefId)['submission_type']==='mail','Old form overwrote submission method');
$blocked(fn()=>$preferences->read(1,$g,$prefId),'Foreign tenant preference leaked');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders',2)");
$blocked(fn()=>$changePref($mail),'Reader wrote preference');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w AND scope_code='tenders'");
$pdo->exec('INSERT IGNORE INTO user_roles(user_id,role_id) VALUES(99,99)');
$changePref(['submission_type'=>'other'],actor:99);
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");
$blocked(fn()=>$changePref($mail,actor:99),'Locked sysadmin wrote preference');
$pdo->exec("UPDATE users SET status='active' WHERE id=99");
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
$blocked(fn()=>$preferences->read(99,$w,$prefId),'Revoked sysadmin read preference');
$before=$preferences->read(1,$w,$prefId);
$pdo->exec("CREATE TRIGGER reject_preference_audit BEFORE INSERT ON tenant_tender_write_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic preference audit failure'");
try{$changePref($mail);throw new RuntimeException('Audit failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_preference_audit');
repairAssert($preferences->read(1,$w,$prefId)===$before,'Audit rollback left preference');
// Hidden portal credentials survive method changes; company changes remove old associations.
$portalFields=['portal_id'=>'0','tender_link'=>'https://preference.example.invalid/tender','portal_username'=>'synthetic','portal_password'=>'synthetic-password'];
$portalPrefId=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$prefData,$portalFields,submissionInput:['submission_type'=>'portal']);
$portalBefore=$linkReader->read(1,$w,$portalPrefId);
$service->save(1,$w,$portalPrefId,1,Workspace::version($service->find(1,$w,$portalPrefId)),bin2hex(random_bytes(16)),$prefData,submissionInput:$mail,submissionExpected:$preferences->read(1,$w,$portalPrefId)['expected']);
repairAssert($linkReader->read(1,$w,$portalPrefId)===$portalBefore,'Switching to mail changed portal credentials');
$service->save(1,$w,$portalPrefId,2,Workspace::version($service->find(1,$w,$portalPrefId)),bin2hex(random_bytes(16)),array_replace($prefData,['customer_contact_id'=>'2']),portalExpected:$portalBefore['expected'],contactIds:['2'],submissionInput:['submission_type'=>'other'],submissionExpected:$preferences->read(1,$w,$portalPrefId)['expected']);
repairAssert($linkReader->read(1,$w,$portalPrefId)['portal_id']===0&&!$linkReader->read(1,$w,$portalPrefId)['has_password'],'Company switch retained old portal');
repairAssert($preferences->read(1,$w,$portalPrefId)['submission_email']==='','Company switch retained old mail');
echo "Submission preferences: migration repeatability, create/read/update, portal/mail/other, old forms/replay, revision conflicts, email validation, company change, scoped access, sysadmin revocation and audit rollback passed.\n";
