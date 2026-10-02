<?php
// Synthetic integration cases inside the guarded, read-only approval test.
$pdo->exec('ALTER TABLE wenzel_contacts ADD is_active TINYINT NOT NULL DEFAULT 1, ADD department_id INT NULL, ADD area_id INT NULL, ADD role_id INT NULL');
$pdo->exec('CREATE TABLE tenant_internal_contacts(tenant_id INT,contact_id INT,PRIMARY KEY(tenant_id,contact_id))');
foreach(['departments','areas','roles'] as $type) {
    $pdo->exec('CREATE TABLE wenzel_contact_'.$type.'(id INT PRIMARY KEY,name VARCHAR(100),sort_order INT)');
}
$pdo->exec("INSERT INTO wenzel_contact_areas VALUES(1,'Vertrieb',10); INSERT INTO wenzel_contact_roles VALUES(1,'Sammelkontakt',10)");
$pdo->exec("INSERT INTO wenzel_contacts(id,name,email,is_active,area_id,role_id) VALUES(30,'Foreign secret','foreign@example.invalid',1,NULL,NULL),(40,'Inactive','inactive@example.invalid',0,NULL,NULL),(50,'Shared mailbox','shared@example.invalid',1,1,1)");
$pdo->exec("INSERT INTO tenant_internal_contacts VALUES($w,10),($w,20),($g,30),($w,40),($w,50)");
$contacts = new App\Tenancy\TenantOfferApprovalContacts($pdo);
$readContacts = static function(int $actor=1, int $offer=1) use ($pdo,$contacts,$w): array {
    $pdo->exec('SET TRANSACTION READ ONLY'); $pdo->beginTransaction();
    try {return $contacts->forOffer($actor,$w,$offer);} finally {$pdo->rollBack();}
};
$rows=$readContacts();$ids=array_column($rows,'id');sort($ids);
repairAssert($ids===[10,20,50],'Selection excludes unlinked contacts or exposes foreign/inactive contacts');
$mailbox=array_values(array_filter($rows,static fn(array $r):bool=>(int)$r['id']===50))[0];
repairAssert($mailbox['area_name']==='Vertrieb' && $mailbox['role_name']==='Sammelkontakt' && $mailbox['email']==='shared@example.invalid','Existing picker metadata lost');
$pdo->exec("UPDATE users SET status='locked' WHERE id=2");
repairAssert($readContacts()===$rows,'Selection depends on unrelated account state');
$pdo->exec("UPDATE users SET status='active' WHERE id=2");
foreach([3,4,5,6,999] as $offer)$deny(fn()=>$readContacts(1,$offer),'contact list on out-of-scope offer');
$pdo->exec("UPDATE tenant_role_action_permissions SET is_allowed=0 WHERE tenant_id=$w AND action_code='action.offers.approval.view'");
$deny(fn()=>$readContacts(),'contact list without approval read');
$pdo->exec("UPDATE tenant_role_action_permissions SET is_allowed=1 WHERE tenant_id=$w AND action_code='action.offers.approval.view'");
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$deny(fn()=>$readContacts(),'contact list locked actor');
$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$pdo->exec("DELETE FROM tenant_internal_contacts WHERE tenant_id=$w AND contact_id=50");
repairAssert(!in_array(50,array_column($readContacts(),'id'),true),'Revoked tenant relation cached');
$pdo->exec("INSERT INTO tenant_internal_contacts VALUES($w,50)");
echo "PASS: all active tenant contacts incl. unlinked/mailbox, no user or decision-right filter, metadata, tenant/object/actor boundaries and revocation.\n";
