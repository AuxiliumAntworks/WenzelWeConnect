<?php declare(strict_types=1);
require __DIR__.'/support/offer_contact_roles_bootstrap.php';
require __DIR__.'/support/contact_department_schema.php';
use App\Services\ContactDepartmentService as Departments;
use App\Services\OfferContactDepartmentService as Selection;
use App\Services\OfferContactAssignmentService as Assignments;
use App\Services\OfferContactAreaService as Area;
use App\Services\OfferContactRoleService as Role;
use App\Services\DepartmentResponsibilityService as Hierarchy;
use App\Services\DepartmentAreaLeadService as Leadership;
$pdo=$contactPdo;
contactDepartmentTestSchema($pdo);
$pdo->exec("INSERT INTO wenzel_contact_departments(id,name,sort_order,is_active,order_mail_contact_id) VALUES(11,'Intermodal',20,1,6),(12,'Inaktiv',30,0,NULL),(13,'Fremd',40,1,NULL)");
$pdo->exec('UPDATE wenzel_contact_departments SET order_mail_contact_id=5 WHERE id=10');
$pdo->exec("INSERT INTO wenzel_contacts(id,name,email,role_id,department_id,area_id,is_active,is_processor,show_on_pdf_default,sort_order) VALUES(30,'Leitung B','lead-b@example.test',4,10,1,1,0,1,10)");
foreach ([[10,1,[4]],[11,2,[30]]] as [$d,$a,$leaders]) Hierarchy::save($pdo,['department_id'=>$d,'area_id'=>$a,'lead_contact_ids'=>$leaders,'version'=>Hierarchy::version(Hierarchy::assignments($pdo),Leadership::configured($pdo),$d)]);
$save=static function(int $id,array $roles) use ($pdo): void {
    $data=Departments::validate($pdo,['contact_departments_present'=>1,'contact_departments'=>$roles]);
    $pdo->beginTransaction();try { Departments::save($pdo,$id,$data);$pdo->commit(); } catch(Throwable $e){$pdo->rollBack();throw $e;}
};
$save(3,['dispatcher'=>[11,11],'processor'=>[13]]);
orderingAssertSame([],Area::dispatcherAreaIds($pdo,[3],[3=>13]),'Unmapped additional department never inherits home area');
$save(1,['processor'=>[11]]);
orderingAssertSame([11],Departments::additional($pdo,3)['dispatcher'],'Additional IDs deduplicated');
orderingAssertSame([10,11],array_map('intval',array_column(Departments::options($pdo,3,'dispatcher'),'id')),'Primary and extra department available');
orderingAssertSame([10,13],array_map('intval',array_column(Departments::options($pdo,3,'processor'),'id')),'Assignments are role-specific');
contactRoleAssert(!Role::isValid($pdo,3,'processor'),'Department assignment must not grant the processor role');
$matrix=Hierarchy::prepare($pdo,$pdo->query('SELECT * FROM wenzel_contact_areas')->fetchAll(),$pdo->query('SELECT * FROM wenzel_contact_departments')->fetchAll(),$pdo->query('SELECT * FROM wenzel_contacts')->fetchAll(),['dispatcher'=>Area::roleRows($pdo,'dispatcher'),'area_lead'=>Area::roleRows($pdo,'area_lead')]);
$department=array_values(array_filter($matrix['rows'],static fn($row)=>(int)$row['department']['id']===11))[0];
orderingAssertSame([3],array_map('intval',array_column($department['dispatchers'],'contact_id')),'Matrix shows additional dispatcher department');
orderingAssertSame([1],array_map('intval',array_column($department['processors'],'contact_id')),'Matrix shows processor department');
$seed=[['contact_id'=>3,'role'=>'dispatcher','show_on_pdf'=>1],['contact_id'=>1,'role'=>'processor','show_on_pdf'=>1]];
$assigned=Selection::attach($pdo,1,$seed,['wenzel_contact_departments'=>['dispatcher'=>[3=>'11'],'processor'=>[1=>'10']]]);
Assignments::saveAssignments($pdo,1,$assigned);
orderingAssertSame(11,Selection::stored($pdo,1)['dispatcher'][3],'Dispatcher department persisted');
orderingAssertSame(10,Selection::stored($pdo,1)['processor'][1],'Processor department independently persisted');
orderingAssertSame([30],array_keys(Area::leadContextsForDispatchers($pdo,[3],Selection::stored($pdo,1)['dispatcher'])),'Chosen department supplies leadership');
orderingAssertSame([2],Area::dispatcherAreaIds($pdo,[3],Selection::stored($pdo,1)['dispatcher']),'Chosen department supplies area');
$pdf=Assignments::personsForPdf($pdo,1);
$byRole=[];foreach($pdf as $row)$byRole[$row['assignment_role']]=$row;
orderingAssertSame('Intermodal',$byRole['dispatcher']['department_name'],'PDF dispatcher department');
orderingAssertSame('Lagerlogistik',$byRole['dispatcher']['area_name'],'PDF dispatcher area');
orderingAssertSame('Transport',$byRole['processor']['department_name'],'PDF processor retains own selected department');
orderingAssertSame(30,(int)$byRole['area_lead']['id'],'PDF contains correct lead only');
$booking=Assignments::dispatcherBookingContacts(1);
orderingAssertSame(['contact6@example.test'],array_column($booking,'email'),'Only chosen department mailbox');
$assigned=Selection::attach($pdo,1,$seed,['wenzel_contact_departments'=>['dispatcher'=>[3=>'10'],'processor'=>[1=>'11']]]);
Assignments::saveAssignments($pdo,1,$assigned);
$pdf=Assignments::personsForPdf($pdo,1);$processor=array_values(array_filter($pdf,static fn($row)=>$row['assignment_role']==='processor'))[0];
orderingAssertSame('Intermodal',$processor['department_name'],'Processor selection affects PDF');
orderingAssertSame(['contact5@example.test'],array_column(Assignments::dispatcherBookingContacts(1),'email'),'Switching back updates mailbox');
$before=Selection::stored($pdo,1);
foreach ([['dispatcher'=>[3=>'13']],['dispatcher'=>[3=>'12']],['dispatcher'=>[3=>'']],['dispatcher'=>[3=>['11']]]] as $bad) {
    try { Selection::attach($pdo,1,$seed,['wenzel_contact_departments'=>$bad]);throw new RuntimeException('Invalid department accepted'); } catch (DomainException) {}
    orderingAssertSame($before,Selection::stored($pdo,1),'Rejected input cannot modify stored choice');
}
foreach ([['dispatcher'=>[12]],['dispatcher'=>[999]],['sales'=>[11]],['processor'=>'11']] as $bad) {
    try { $save(3,$bad);throw new RuntimeException('Invalid responsibility accepted'); } catch (DomainException) {}
}
$save(1,[]);$pdo->exec('UPDATE wenzel_contacts SET department_id=13 WHERE id=1');
Assignments::saveAssignments($pdo,1,$seed);
orderingAssertSame(11,Selection::stored($pdo,1)['processor'][1],'Unrelated save retains retired responsibility and old home department');
orderingAssertSame('Intermodal',Assignments::contactByRole(1,'processor',$pdo)['department_name'],'Text-variable lookup uses saved department');
$form=Selection::form($pdo,1,['processor'=>['contacts'=>[['id'=>1]]],'dispatcher'=>['contacts'=>[['id'=>3]]]]);
contactRoleAssert(in_array(11,array_column($form['options']['processor'][1],'id'),true),'Existing retired assignment available in editor');
$pdo->exec("UPDATE offer_contact_assignments SET department_id=0 WHERE offer_id=1 AND assignment_role='processor'");
orderingAssertSame('',Assignments::contactByRole(1,'processor',$pdo)['department_name'],'Explicit absence of a department never switches to a later home department');
$form=Selection::form($pdo,1,['processor'=>['contacts'=>[['id'=>1]]]]);
contactRoleAssert(in_array(0,array_column($form['options']['processor'][1],'id'),true),'Existing empty department selectable');
$pdo->exec("UPDATE offer_contact_assignments SET department_id=999 WHERE offer_id=1 AND assignment_role='processor'");
contactRoleAssert(str_contains(Assignments::contactByRole(1,'processor',$pdo)['department_name'],'#999'),'Missing historical department never switches to home department');
$pdo->exec('UPDATE wenzel_contacts SET is_processor=1 WHERE id=3');
$dualRole=Selection::attach($pdo,2,[['contact_id'=>3,'role'=>'processor','show_on_pdf'=>1],['contact_id'=>3,'role'=>'dispatcher','show_on_pdf'=>1]],['wenzel_contact_departments'=>['processor'=>[3=>'13'],'dispatcher'=>[3=>'11']]]);
Assignments::saveAssignments($pdo,2,$dualRole);
orderingAssertSame(13,Selection::stored($pdo,2)['processor'][3],'Same person has independent processor context');
orderingAssertSame(11,Selection::stored($pdo,2)['dispatcher'][3],'Same person has independent dispatcher context');
$pdo->exec("CREATE TRIGGER reject_assignment BEFORE INSERT ON offer_contact_assignments WHEN NEW.assignment_role='processor' BEGIN SELECT RAISE(ABORT,'simulated write failure'); END");
$before=$pdo->query('SELECT * FROM offer_contact_assignments WHERE offer_id=1')->fetchAll();
try{Assignments::saveAssignments($pdo,1,$seed);throw new RuntimeException('Expected failure');}catch(PDOException){}
orderingAssertSame($before,$pdo->query('SELECT * FROM offer_contact_assignments WHERE offer_id=1')->fetchAll(),'Failed assignment write rolls back deletion');
echo "Contact departments: role isolation, validation, matrix, offer selection, persistence, leadership, mailbox, PDF, historical preservation and rollback passed\n";
