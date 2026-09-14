<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_roles_bootstrap.php';
use App\Services\OfferContactAreaService as Area;
use App\Services\ContactResponsibilityMatrixService as Matrix;
use App\Services\OfferContactAssignmentService as Assignments;
$pdo = $contactPdo;
$pdo->exec("INSERT INTO wenzel_contact_departments(id,name,sort_order,is_active) VALUES(11,'Intermodal',20,1)");
$pdo->exec("INSERT INTO wenzel_contacts(id,name,first_name,last_name,department_id,area_id,role_id,is_active,sort_order,email) VALUES
    (30,'Änne Zweig','Änne','Zweig',11,1,4,1,10,'zweig@example.test'),
    (31,'Özlem Adler','Özlem','Adler',11,1,3,1,10,'adler@example.test'),
    (32,'Jörg Müller','Jörg','Müller',11,1,4,1,10,'mueller@example.test')");
Area::saveAreaRoles($pdo,1,[4,30,32],[3,31]);
orderingAssertSame([4],array_keys(Area::leadContextsForDispatchers($pdo,[3])),'No lead from another department');
orderingAssertSame([30,32],array_keys(Area::leadContextsForDispatchers($pdo,[31])),'All configured leads of same department');
Area::saveAreaRoles($pdo,2,[4],[31]);
$contexts = Area::leadContextsForDispatchers($pdo,[3,31]);
orderingAssertSame([1],array_column($contexts[4]['areas'],'id'),'Department and area must match same dispatcher, not unrelated union');
$before = Assignments::personsForPdf($pdo,1);
contactRoleAssert((bool)array_filter($before,static fn($row)=>($row['assignment_role']??'')==='area_lead'),'PDF baseline contains assigned leader');
Area::saveAreaRoles($pdo,1,[30,32],[3,31]);
orderingAssertSame([],Area::leadContextsForDispatchers($pdo,[3]),'No leader chosen means no fallback to another department');
contactRoleAssert(!array_filter(Assignments::personsForPdf($pdo,1),static fn($row)=>($row['assignment_role']??'')==='area_lead'),'Stale offer leader omitted from PDF after clearing matrix');
$pdo->exec('UPDATE wenzel_contact_departments SET is_active=0 WHERE id=11');
orderingAssertSame([],Area::leadContextsForDispatchers($pdo,[31]),'Inactive department omitted');
$pdo->exec('UPDATE wenzel_contact_departments SET is_active=1 WHERE id=11');
$pdo->query('ALTER TABLE wenzel_contacts ADD COLUMN deleted_at TEXT');
$pdo->exec("UPDATE wenzel_contacts SET deleted_at='2026-09-14' WHERE id=30");
orderingAssertSame([32],array_keys(Area::leadContextsForDispatchers($pdo,[31])),'Deleted leader omitted');
$pdo->exec('UPDATE wenzel_contacts SET department_id=NULL WHERE id=31');
orderingAssertSame([],Area::leadContextsForDispatchers($pdo,[31]),'Missing department does not select an unrelated leader');
$pdo->exec('UPDATE wenzel_contacts SET department_id=11 WHERE id=31');
$areas = $pdo->query('SELECT * FROM wenzel_contact_areas')->fetchAll();
$departments = $pdo->query('SELECT * FROM wenzel_contact_departments')->fetchAll();
$contacts = $pdo->query('SELECT * FROM wenzel_contacts')->fetchAll();
$responsibilityMatrix = Matrix::prepare($pdo,$areas,$departments,$contacts,1);
$group = array_values(array_filter($responsibilityMatrix['candidates'],static fn($row)=>$row['id']===11))[0];
orderingAssertSame([31,32],array_column($group['people'],'id'),'Names sorted by surname; deleted excluded');
$areaForm = $editArea = $areas[0];
$html = (new App\Views\ViewRenderer())->render('settings/contact-responsibility-matrix',compact('responsibilityMatrix','areaForm','editArea'));
foreach (['Bereich → Abteilung → Bereichsleitung','Intermodal','Bereichsleitung','Migrationen 323 und 324'] as $needle) contactRoleAssert(str_contains($html,$needle),'Matrix renders '.$needle);
contactRoleAssert(!str_contains($html,'Zweig'),'Deleted person not offered');
echo "Department hierarchy, optional leads, scoped PDF output, stale assignment removal and matrix rendering passed\n";
