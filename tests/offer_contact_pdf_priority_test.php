<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_bootstrap.php';
use App\Services\OfferContactDataService as Data;
use App\Views\OfferContactRenderer as Renderer;
use App\Views\ViewRenderer;
function priorityRows(array $groups): array {
    $out=[];
    foreach ($groups as $group) { foreach ($group['roles'] as $role) { foreach ($role['rows'] as $row) { $out[$row['id']] = [$role['title'], $group['title']]; } } }
    return $out;
}
$person=['id'=>42,'name'=>'Müller & Eva','email'=>'eva@example.test','area_name'=>'Straße'];
$rows=[
 array_replace($person,['assignment_role'=>'processor']),
 array_replace($person,['assignment_role'=>'sales']),
 array_replace($person,['assignment_role'=>'area_lead','area_name'=>'Seefracht, Straße']),
 array_replace($person,['assignment_role'=>'dispatcher']),
 array_replace($person,['id'=>43,'assignment_role'=>'processor']),
 array_replace($person,['id'=>44,'name'=>'Andere Person','assignment_role'=>'sales']),
];
$groups=Data::groupPersons($rows);
orderingAssertSame(['Bereichsleitung','Seefracht, Straße'],priorityRows($groups)[42],'Highest role or its department context lost.');
orderingAssertSame(3,count(priorityRows($groups)),'Different contacts with same name/email must not be merged.');
orderingAssertSame(priorityRows($groups)[42],priorityRows(Data::groupPersons(array_reverse($rows)))[42],'Winner depends on input order.');
$html=(new ViewRenderer())->render('offers/contact/persons-pdf',compact('groups'));
orderingAssertSame(2,substr_count($html,'Müller &amp; Eva'),'Person duplicated across roles or same-name person hidden.');
$oneArea=Data::groupPersons(array_map(fn($row)=>array_replace($row,['area_name'=>'Straße']),$rows));
$html=(new ViewRenderer())->render('offers/contact/persons-pdf',['groups'=>$oneArea]);
orderingAssertSame(true,strpos($html,'Bereichsleitung')<strpos($html,'Kundenbetreuer') && strpos($html,'Kundenbetreuer')<strpos($html,'Innendienst'),'PDF role order is wrong.');
$lower=array_slice($rows,0,2);
orderingAssertSame('Kundenbetreuer',priorityRows(Data::groupPersons($lower))[42][0],'Sales must win when no visible lead exists.');
orderingAssertSame('Innendienst',priorityRows(Data::groupPersons([$rows[0]]))[42][0],'Processor-only contact missing.');
$legacy=[array_replace($person,['contact_role_code'=>'processor']),array_replace($person,['contact_role_code'=>'area_lead'])];
orderingAssertSame('Bereichsleitung',priorityRows(Data::groupPersons($legacy))[42][0],'Legacy role codes not prioritized.');
$legacy=[array_replace($person,['role_title'=>'Innendienst']),array_replace($person,['contact_role_name'=>'Bereichsleitung'])];
orderingAssertSame('Bereichsleitung',priorityRows(Data::groupPersons($legacy))[42][0],'Legacy role labels not prioritized.');
// Real selection + renderer: visibility filtering must run before deduplication.
$contactPdo->exec('UPDATE wenzel_contacts SET is_sales=1 WHERE id=1');
$contactPdo->exec("INSERT INTO offer_contact_assignments (offer_id,contact_id,assignment_role,show_on_pdf,show_on_offer) VALUES (1,1,'sales',1,1)");
$html=Renderer::personsPdfHtml(App\Services\OfferContactPresentationService::persons(App\Core\Database::pdo(), 1,['contact_output_roles'=>['processor'=>1,'sales'=>1]]));
orderingAssertSame(1,substr_count($html,'Processor'),'Assigned person appears twice in PDF.');
orderingAssertSame(true,str_contains($html,'Kundenbetreuer') && !str_contains($html,'Innendienst'),'Highest visible assigned role not selected.');
$html=Renderer::personsPdfHtml(App\Services\OfferContactPresentationService::persons(App\Core\Database::pdo(), 1,['contact_output_roles'=>['processor'=>1]]));
orderingAssertSame(true,str_contains($html,'Innendienst') && substr_count($html,'Processor')===1,'Hidden sales role must not suppress visible processor.');
$contactPdo->exec("UPDATE offer_contact_assignments SET show_on_pdf=0,show_on_offer=0 WHERE offer_id=1 AND contact_id=1 AND assignment_role='sales'");
$html=Renderer::personsPdfHtml(App\Services\OfferContactPresentationService::persons(App\Core\Database::pdo(), 1));
orderingAssertSame(true,str_contains($html,'Innendienst') && substr_count($html,'Processor')===1,'Legacy hidden assignment suppressed visible role.');
orderingAssertSame(2,(int)$contactPdo->query('SELECT COUNT(*) FROM offer_contact_assignments WHERE offer_id=1 AND contact_id=1')->fetchColumn(),'PDF deduplication changed stored assignments.');
echo "offer contact PDF priority tests passed\n";
