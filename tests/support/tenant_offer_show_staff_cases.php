<?php
require __DIR__.'/OfferContactAssignmentOverviewReference.php';
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_contact_assignments(id INT AUTO_INCREMENT PRIMARY KEY,offer_id INT,contact_id INT,assignment_role VARCHAR(40),show_on_pdf INT,show_on_offer INT,department_id INT,sort_order INT)');
$pdo->exec('CREATE TABLE IF NOT EXISTS wenzel_contact_departments(id INT PRIMARY KEY,name VARCHAR(100),sort_order INT)');
$addOverviewColumns('offer_contact_assignments',['show_on_pdf'=>'INT','show_on_offer'=>'INT','department_id'=>'INT','sort_order'=>'INT']);
$addOverviewColumns('wenzel_contacts',['name'=>'VARCHAR(180)','sort_order'=>'INT','department_id'=>'INT','role_title'=>'VARCHAR(100)','phone'=>'VARCHAR(100)','mobile'=>'VARCHAR(100)']);
$addOverviewColumns('wenzel_contact_departments',['sort_order'=>'INT']);
$pdo->exec("INSERT INTO wenzel_contact_departments(id,name,sort_order) VALUES(9950,'Stammabteilung',10),(9951,'Angebotsabteilung',20)");
$pdo->exec("INSERT INTO wenzel_contacts(id,is_active,name,email,sort_order,department_id,role_title,phone,mobile) VALUES
 (9950,1,'Ada Innendienst','ada@example.invalid',10,9950,'Sachbearbeitung','+43 1 100',''),
 (9951,1,'Berta Kundenbetreuer','berta@example.invalid',20,9950,'Vertrieb','', '+43 660 200'),
 (9952,1,'Clara Disposition','clara@example.invalid',30,9950,'Disposition','+43 1 300',''),
 (9953,1,'Dora Disposition','dora@example.invalid',40,9950,'Disposition','+43 1 400',''),
 (9954,1,'Fremder Kontakt','foreign@example.invalid',1,9950,'SECRET','NO LEAK',''),
 (9955,0,'Inaktiv','inactive@example.invalid',0,9950,'Inaktiv','','')");
$pdo->exec("INSERT INTO tenant_internal_contacts VALUES($w,9950),($w,9951),($w,9952),($w,9953),($g,9954),($w,9955)");
$staffState=static function()use($pdo,$overviewState):string{$state=[$overviewState()];foreach(['offer_contact_assignments','wenzel_contacts','tenant_internal_contacts','wenzel_contact_departments']as$t)$state[]=$pdo->query('SELECT * FROM '.$t.' ORDER BY 1,2')->fetchAll(PDO::FETCH_ASSOC);return serialize($state);};
$readStaff=static function()use($staffState,$overview,$w):array{$before=$staffState();$page=$overview->data(1,$w,9940);repairAssert($before===$staffState(),'Staff overview wrote assignments/catalogs');return array_intersect_key($page,array_flip(['processorContact','salesContact','dispatcherContacts']));};
$setupStaff=static function(string $case)use($pdo):void{
 $pdo->exec('DELETE FROM offer_contact_assignments WHERE offer_id=9940');
 if($case==='empty')return;
 $pdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_pdf,show_on_offer,department_id,sort_order) VALUES(9940,9950,'processor',1,1,NULL,80),(9940,9951,'sales',1,1,NULL,70),(9940,9952,'dispatcher',0,0,NULL,60),(9940,9953,'dispatcher',1,1,NULL,50)");
 if($case==='not-on-pdf')$pdo->exec("UPDATE offer_contact_assignments SET show_on_pdf=0 WHERE offer_id=9940 AND assignment_role='processor'");
 if($case==='legacy-visibility')$pdo->exec("UPDATE offer_contact_assignments SET show_on_pdf=NULL,show_on_offer=0 WHERE offer_id=9940 AND assignment_role='processor'");
 if($case==='department')$pdo->exec("UPDATE offer_contact_assignments SET department_id=9951 WHERE offer_id=9940");
 if($case==='deleted-department')$pdo->exec("UPDATE offer_contact_assignments SET department_id=999999 WHERE offer_id=9940");
 if($case==='inactive-first')$pdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role) VALUES(9940,9955,'processor'),(9940,9955,'dispatcher')");
};
$staffCases=0;
foreach(['empty','ordinary','not-on-pdf','legacy-visibility','department','deleted-department','inactive-first']as$case){
 $setupStaff($case);
 $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
 try{$ref=['processorContact'=>App\Services\OfferContactAssignmentOverviewReference::contactByRole(9940,'processor',$pdo),'salesContact'=>App\Services\OfferContactAssignmentOverviewReference::contactByRole(9940,'sales',$pdo),'dispatcherContacts'=>App\Services\OfferContactAssignmentOverviewReference::contactsByRole(9940,'dispatcher',$pdo)];}finally{$pdo->rollBack();}
 $actual=$readStaff();repairAssert($ref===$actual,'Staff reference mismatch: '.$case);
 foreach(['processorContact'=>'Innendienst','salesContact'=>'Kundenbetreuer']as$key=>$label)repairAssert(App\Views\OfferContactCardRenderer::render($label,$ref[$key],9940)===App\Views\OfferContactCardRenderer::render($label,$actual[$key],9940),'Existing single contact markup changed');
 repairAssert(App\Views\OfferContactCardRenderer::multiple('Disponenten',$ref['dispatcherContacts'],9940)===App\Views\OfferContactCardRenderer::multiple('Disponenten',$actual['dispatcherContacts'],9940),'Existing multiple contact markup changed');$staffCases++;
}
$setupStaff('ordinary');$expected=$readStaff();
$pdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_pdf,show_on_offer) VALUES(9940,9954,'processor',1,1),(9940,9954,'sales',1,1),(9940,9954,'dispatcher',1,1)");
repairAssert($expected===$readStaff(),'Foreign earlier contact masked permitted selection or leaked');
$pdo->exec("INSERT INTO tenant_internal_contacts VALUES($w,9954)");repairAssert((int)$readStaff()['processorContact']['id']===9954,'Explicit internal contact assignment ignored');
$pdo->exec("DELETE FROM tenant_internal_contacts WHERE tenant_id=$w AND contact_id=9954");repairAssert($expected===$readStaff(),'Revoked internal contact remains selected');
// Department updates arriving between header and staff queries stay in the next snapshot.
$before=$readStaff();OfferOverviewTestPdo::$beforeHeader=static function()use($other):void{$other->exec("UPDATE wenzel_contact_departments SET name='New department' WHERE id=9950");};
$during=$overview->data(1,$w,9940);repairAssert($during['processorContact']===$before['processorContact'],'Mixed department generations in a single page read');
repairAssert($readStaff()['processorContact']['department_name']==='New department','Next snapshot missed department change');
$pdo->exec("INSERT IGNORE INTO user_roles VALUES(1,90)");$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
try{repairAssert((int)$readStaff()['processorContact']['id']===9950,'Sysadmin staff view denied');$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$overview->data(1,$w,9940));$pdo->exec("UPDATE users SET status='active' WHERE id=1");$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$fails(fn()=>$overview->data(1,$w,9940));}finally{$pdo->exec("UPDATE users SET status='active' WHERE id=1");$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");}
echo "Offer staff: $staffCases native role/contact/department and exact existing card-markup comparisons, tenant contact grant/revocation, snapshot consistency and Sysadmin/account boundaries passed.\n";
