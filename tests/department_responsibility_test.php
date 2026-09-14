<?php declare(strict_types=1);
require __DIR__.'/support/offer_contact_roles_bootstrap.php';
require __DIR__.'/support/department_responsibility_schema.php';
use App\Services\DepartmentResponsibilityService as Hierarchy;
use App\Services\DepartmentAreaLeadService as Leadership;
use App\Services\OfferContactAreaService as Area;
use App\Services\ContactResponsibilityMatrixService as Matrix;
use App\Services\OfferContactAssignmentService as Assignments;
$pdo=$contactPdo;
$pdo->query('ALTER TABLE wenzel_contacts ADD COLUMN deleted_at TEXT');
$pdo->exec("INSERT INTO wenzel_contact_departments(id,name,sort_order,is_active) VALUES(11,'Intermodal',20,1),(12,'Ohne Mitarbeiter',30,1)");
$pdo->exec("INSERT INTO wenzel_contacts(id,name,first_name,last_name,department_id,area_id,role_id,is_active,sort_order,email) VALUES(30,'Jörg Müller','Jörg','Müller',11,1,4,1,10,'mueller@example.test'),(31,'Özlem Adler','Özlem','Adler',11,1,3,1,10,'adler@example.test')");
Area::saveAreaRoles($pdo,1,[4,30],[3,31]);Area::saveAreaRoles($pdo,2,[4],[3]);
$post=['department_id'=>10,'area_id'=>1,'lead_contact_ids'=>[4],'version'=>''];
try { Hierarchy::save($pdo,$post);throw new RuntimeException('Missing migration accepted'); } catch (DomainException $error) { contactRoleAssert(str_contains($error->getMessage(),'324'),'Migration hint'); }
departmentResponsibilityTestSchema($pdo);
$save=static function(int $departmentId,int $areaId,array $leaders) use ($pdo): void {
 Hierarchy::save($pdo,['department_id'=>$departmentId,'area_id'=>$areaId,'lead_contact_ids'=>$leaders,'version'=>Hierarchy::version(Hierarchy::assignments($pdo),Leadership::configured($pdo),$departmentId)]);
};
orderingAssertSame([] ,Hierarchy::assignments($pdo),'Migration does not guess area from employee roles');
$save(10,1,[30]);
orderingAssertSame([1],Area::dispatcherAreaIds($pdo,[3]),'Department has one area despite conflicting employee areas');
orderingAssertSame([30],array_keys(Area::leadContextsForDispatchers($pdo,[3])),'Department leader may have another home department');
$rows=Assignments::personsForPdf($pdo,1);
orderingAssertSame([30],array_values(array_map(static fn($row)=>(int)$row['id'],array_filter($rows,static fn($row)=>($row['assignment_role']??'')==='area_lead'))),'PDF uses department leadership');
$save(11,1,[30,30]);
orderingAssertSame([30],array_keys(Area::leadContextsForDispatchers($pdo,[3,31])),'Same leader for two departments deduplicated');
$stale=['department_id'=>10,'area_id'=>1,'lead_contact_ids'=>[4],'version'=>Hierarchy::version(Hierarchy::assignments($pdo),Leadership::configured($pdo),10)];
$save(10,2,[30]);
orderingAssertSame([2],Area::dispatcherAreaIds($pdo,[3]),'Moving department replaces old area');
orderingAssertSame([1],Area::dispatcherAreaIds($pdo,[31]),'Other department unchanged');
orderingAssertSame(1,(int)$pdo->query('SELECT COUNT(*) FROM wenzel_department_area_assignment WHERE department_id=10')->fetchColumn(),'One assignment per department');
orderingAssertSame(1,(int)$pdo->query('SELECT area_id FROM wenzel_contacts WHERE id=3')->fetchColumn(),'Legacy employee data remains intact');
try { Hierarchy::save($pdo,$stale);throw new RuntimeException('Stale save accepted'); } catch (DomainException $error) { contactRoleAssert(str_contains($error->getMessage(),'zwischenzeitlich'),'Concurrent edit detected'); }
foreach ([[10,999,[4]],[10,1,[999]],[999,1,[4]],[10,1,['invalid']]] as [$d,$a,$ids]) {
 try { $save($d,$a,$ids);throw new RuntimeException('Invalid selection accepted'); } catch (DomainException) {}
 orderingAssertSame([2],Area::dispatcherAreaIds($pdo,[3]),'Invalid save cannot change department area');
 orderingAssertSame([30],array_keys(Area::leadContextsForDispatchers($pdo,[3])),'Invalid save preserves leader');
}
$pdo->exec("CREATE TRIGGER fail_leader_insert BEFORE INSERT ON wenzel_department_leads WHEN NEW.contact_id=4 BEGIN SELECT RAISE(ABORT,'simulated write failure'); END");
try { $save(10,1,[4]);throw new RuntimeException('Simulated database error ignored'); } catch (PDOException) {}
orderingAssertSame([2],Area::dispatcherAreaIds($pdo,[3]),'Failed leader write rolls back earlier area update');
orderingAssertSame([30],array_keys(Area::leadContextsForDispatchers($pdo,[3])),'Failed write restores deleted leadership');
$pdo->exec('DROP TRIGGER fail_leader_insert');
$pdo->exec("UPDATE wenzel_contacts SET deleted_at='2026-09-14' WHERE id=4");
try { $save(10,1,[4]);throw new RuntimeException('Deleted leader accepted'); } catch (DomainException) {}
$pdo->exec('UPDATE wenzel_contacts SET deleted_at=NULL WHERE id=4');
$save(10,2,[]);
orderingAssertSame([],Area::leadContextsForDispatchers($pdo,[3]),'Clearing leader never inherits legacy area leader');
$save(12,2,[4]);
$matrix=Matrix::prepare($pdo,$pdo->query('SELECT * FROM wenzel_contact_areas')->fetchAll(),$pdo->query('SELECT * FROM wenzel_contact_departments')->fetchAll(),$pdo->query('SELECT * FROM wenzel_contacts')->fetchAll(),0);
orderingAssertSame(3,count($matrix['hierarchy']['rows']),'Every department appears including those without employees');
$empty=array_values(array_filter($matrix['hierarchy']['rows'],static fn($row)=>(int)$row['department']['id']===12))[0];
orderingAssertSame([], $empty['dispatchers'],'No invented dispatcher');orderingAssertSame([4],array_column($empty['leaders'],'contact_id'),'Empty department can have leadership');
$pdo->exec('UPDATE wenzel_contact_areas SET is_active=0 WHERE id=2');
orderingAssertSame([],Area::dispatcherAreaIds($pdo,[3]),'Inactive mapped area does not fall back to old employee area');
$pdo->exec('UPDATE wenzel_contact_areas SET is_active=1 WHERE id=2');
$before=Area::roleRows($pdo,'dispatcher',1);
Leadership::saveArea($pdo,['id'=>1,'name'=>'Straße','is_active'=>1,'area_metadata_only'=>1]);
orderingAssertSame($before,Area::roleRows($pdo,'dispatcher',1),'Renaming area does not remove legacy dispatcher assignments');
echo "Area > department > leadership: migration, one-area assignment, move, validation, concurrency, empty leadership, PDF and legacy preservation passed\n";
