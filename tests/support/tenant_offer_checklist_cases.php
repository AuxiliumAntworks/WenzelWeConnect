<?php
// Run after the complete reference checklist matrix has exercised the adapter on every case.
$resetValidation();$setupStaff('ordinary');
$checklist=new App\Tenancy\TenantOfferChecklist($pdo);
$readChecklist=static function(int $actor=1,?int $tenant=null,int $offer=9940)use($pdo,$checklist,$w,$stateValidation):array{
 $before=$stateValidation();$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
 $GLOBALS['validation_forbid_global_pdo']=true;$GLOBALS['validation_global_pdo_calls']=0;
 try{return $checklist->data($actor,$tenant??$w,$offer);}
 finally{$GLOBALS['validation_forbid_global_pdo']=false;$pdo->rollBack();repairAssert($GLOBALS['validation_global_pdo_calls']===0,'Checklist adapter used global PDO');repairAssert($before===$stateValidation(),'Checklist adapter wrote data');}
};
$titlePresent=static fn(array $data,string $title):bool=>in_array($title,array_column($data['check']['issues'],'title'),true);
try{$checklist->data(1,$w,9940);throw new RuntimeException('Checklist accepted no transaction');}catch(LogicException){}
$initial=$readChecklist();repairAssert($titlePresent($initial,'Wenzel-Ansprechpartner vorhanden'),'Scoped visible contact not counted');
$full=$overview->data(1,$w,9940);
repairAssert($full['check']===$initial['check']&&$full['issueGroupCandidates']===$initial['issueGroupCandidates']&&$full['validationErrors']===[],'Overview did not attach complete checklist');
foreach([9943,9944]as$offer)$fails(fn()=>$readChecklist(1,$w,$offer));
$fails(fn()=>$readChecklist(1,$g,9940));
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.view'");
$fails(fn()=>$readChecklist());
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=1 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.view'");
$_ENV['TENANT_OFFER_READS']='0';try{$fails(fn()=>$readChecklist());}finally{$_ENV['TENANT_OFFER_READS']='1';}

// Existing visibility precedence, but foreign, removed and inactive contacts cannot satisfy it.
$pdo->exec('DELETE FROM offer_contact_assignments WHERE offer_id=9940');
$pdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_pdf,show_on_offer) VALUES(9940,9954,'processor',1,1),(9940,9955,'sales',1,1)");
repairAssert($titlePresent($readChecklist(),'Wenzel-Ansprechpartner fehlt'),'Foreign/inactive contact satisfied checklist');
$pdo->exec("INSERT INTO tenant_internal_contacts VALUES($w,9954)");
repairAssert($titlePresent($readChecklist(),'Wenzel-Ansprechpartner vorhanden'),'Explicit contact assignment ignored');
$pdo->exec("DELETE FROM tenant_internal_contacts WHERE tenant_id=$w AND contact_id=9954");
repairAssert($titlePresent($readChecklist(),'Wenzel-Ansprechpartner fehlt'),'Removed assignment cached');
$pdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_pdf,show_on_offer) VALUES(9940,9950,'processor',0,1)");
repairAssert($titlePresent($readChecklist(),'Wenzel-Ansprechpartner fehlt'),'PDF visibility precedence changed');
$pdo->exec('UPDATE offer_contact_assignments SET show_on_pdf=NULL WHERE offer_id=9940 AND contact_id=9950');
repairAssert($titlePresent($readChecklist(),'Wenzel-Ansprechpartner vorhanden'),'Legacy visibility fallback lost');

// Company scope and customer association are checked before evaluating any issuer metadata.
$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$g WHERE resource_kind='company' AND resource_id=1");
$fails(fn()=>$readChecklist());
$pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('company',1,$w,1,NOW())");$readChecklist();
$pdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='company' AND resource_id=1 AND tenant_id=$w");$fails(fn()=>$readChecklist());
$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$w WHERE resource_kind='company' AND resource_id=1");
$pdo->exec('UPDATE offers SET customer_contact_id=9942 WHERE id=9940');$fails(fn()=>$readChecklist());
$pdo->exec('UPDATE offers SET customer_contact_id=9940 WHERE id=9940');

// Saved price-only freight stays valid content without a source matrix or source-price lookup.
$putBlock(11001);$putBlock(11002,[],'','complete',111001);
$pdo->exec('INSERT INTO offer_freight_tariff_lines(id,offer_id,block_instance_id,net_price) VALUES(120000,9940,111002,23.89)');
$saved=$readChecklist();
repairAssert(!$titlePresent($saved,'Baustein ohne verwertbaren Inhalt: freight.table'),'Saved freight suddenly needs a matrix');

// Header, actor rights and checklist share one snapshot; next call observes revocation/change.
$setupStaff('ordinary');$before=$readChecklist();
OfferOverviewTestPdo::$beforeHeader=static function()use($other,$w):void{
 $other->exec('UPDATE offer_contact_assignments SET show_on_pdf=0,show_on_offer=0 WHERE offer_id=9940');
 $other->exec("INSERT INTO offer_settings VALUES('offer_validation_base_rules_json','{\"customer\":{\"active\":0}}',1) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
 $other->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.view'");
};
$during=$overview->data(1,$w,9940);repairAssert($during['check']===$before['check']&&$during['validationErrors']===[],'Mixed actor/contact/settings generations');
$fails(fn()=>$readChecklist());
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=1 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.view'");
$next=$readChecklist();repairAssert($titlePresent($next,'Wenzel-Ansprechpartner fehlt')&&!$titlePresent($next,'Kunde vorhanden'),'Next snapshot missed contact/settings updates');
$pdo->exec("UPDATE offer_settings SET setting_value='{\"customer\":{\"active\":0},\"valid_until\":{\"level\":\"yellow\"}}' WHERE setting_key='offer_validation_base_rules_json'");
$pdo->exec('UPDATE offers SET valid_until=NULL WHERE id=9940');
$custom=$readChecklist();$dateIssue=array_values(array_filter($custom['check']['issues'],static fn(array $issue):bool=>$issue['title']==='Gültigkeit fehlt'));
repairAssert(!$titlePresent($custom,'Kunde vorhanden')&&count($dateIssue)===1&&$dateIssue[0]['level']==='yellow','Authorized custom rule activation/severity changed');

// Sysadmin without membership/grant, then locked account and role removal.
$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');
$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.view'");
$readChecklist();$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$readChecklist());
$pdo->exec("UPDATE users SET status='active' WHERE id=1");$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$fails(fn()=>$readChecklist());
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=1 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.view'");

// A failed checklist must not be published as an empty/ready success or partial candidates.
$pdo->exec('RENAME TABLE offer_settings TO checklist_settings_unavailable');
try{
 $broken=$overview->data(1,$w,9940);
 repairAssert($broken['check']===null&&$broken['issueGroupCandidates']===[]&&count($broken['validationErrors'])===1,'Failed checklist became ready or partial');
}finally{$pdo->exec('RENAME TABLE checklist_settings_unavailable TO offer_settings');}
repairAssert(!$pdo->inTransaction(),'Overview left a transaction open');
echo "Offer checklist adapter: 21 exact checklist/candidate references and two existing no-customer access rejections; overview integration, no writes/global PDO, contact visibility/scope/revocation, issuer grants, foreign/hidden offers, saved freight without matrix, concurrent actor/settings/contact snapshot, Sysadmin/locked/revoked roles and failure isolation passed.\n";
