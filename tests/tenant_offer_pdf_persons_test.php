<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_document_test.php';
$guard=new class extends PDO {public int $calls=0;public array $traces=[];public function __construct(){}
 public function prepare(string $q,array $options=[]):PDOStatement|false{$this->calls++;$this->traces[]=array_map(static fn($t)=>($t['class']??'').($t['function']??''),debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS));throw new LogicException('Live database');}
 public function query(string $q,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$this->calls++;throw new LogicException('Live database');}};
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$guard);
$persons=$stand;
$persons['parties']['internal_contacts']=[17=>['id'=>17,'name'=>'Anna Test','email'=>'anna@example.invalid','area_name'=>'Transport','area_sort'=>10,'department_name'=>'Vertrieb'],18=>['id'=>18,'name'=>'Max Muster','phone'=>'+43 000','area_name'=>'Transport','area_sort'=>10,'department_name'=>'Disposition']];
$persons['content']['offer_contact_assignments']=[['offer_id'=>7,'contact_id'=>17,'assignment_role'=>'processor','show_on_pdf'=>1],['offer_id'=>7,'contact_id'=>17,'assignment_role'=>'sales','show_on_pdf'=>1],['offer_id'=>7,'contact_id'=>18,'assignment_role'=>'dispatcher','show_on_pdf'=>0]];
$block=['id'=>10,'offer_id'=>7,'block_code'=>'wenzel.contact_persons_placeholder','title'=>'Ansprechpartner','sort_order'=>10,'structure_parent_id'=>11];
$persons['content']['offer_block_instances'][]=['id'=>11,'offer_id'=>7,'block_code'=>'wenzel.contact_group','title'=>'Kontakt','sort_order'=>9,'data_json'=>'{"contact_child_ids":[10]}'];
$persons['content']['offer_block_instances'][]=$block;
$adapter=new App\Tenancy\TenantOfferPdfPersons();$html=$adapter->render($persons,$block,[]);
documentAssert(substr_count($html,'Anna Test')===1&&!str_contains($html,'Max Muster')&&str_contains($html,'Kundenbetreuer')&&str_contains($html,'Transport'),'Contact visibility/deduplication/grouping failed');
$override=$persons;$override['content']['offer']['contact_pdf_roles_json']='{"processor":0,"sales":0,"dispatcher":1,"hidden_order_mails":["orders@example.invalid"]}';
$html=$adapter->render($override,$block,[]);documentAssert(str_contains($html,'Max Muster')&&!str_contains($html,'Anna Test'),'Offer role overrides failed');
$individual=$persons;$individual['content']['offer']['contact_pdf_roles_json']='[]';
documentAssert(str_contains($adapter->render($individual,$block,['contact_output_roles'=>['sales'=>0]]),'Anna Test'),'Explicit individual defaults replaced by block override');
foreach(['foreign','missing','group','flag','roles','source'] as $case){
 $bad=$persons;$badBlock=$block;
 if($case==='foreign')$bad['content']['offer_contact_assignments'][0]['offer_id']=8;
 if($case==='missing')unset($bad['parties']['internal_contacts'][17]);
 if($case==='group')unset($bad['parties']['internal_contacts'][17]['area_name']);
 if($case==='flag')$bad['content']['offer_contact_assignments'][0]['show_on_pdf']='false';
 if($case==='roles')$bad['content']['offer']['contact_pdf_roles_json']='broken';
 if($case==='source')$badBlock['block_code']='wenzel.booking_contact_placeholder';
 try{$adapter->render($bad,$badBlock,[]);throw new RuntimeException('Invalid person stand accepted: '.$case);}catch(DomainException){}
}
$departmentStand=$persons;
$departmentStand['content']['offer']['contact_pdf_roles_json']='{"processor":1,"sales":0,"dispatcher":0}';
$departmentStand['content']['offer_contact_assignments'][0]['department_id']=25;
$departmentStand['parties']['internal_contact_departments']['processor'][17]=['department_id'=>25,'department_name'=>'Zweite Abteilung','department_sort'=>20,'area_id'=>2,'area_name'=>'Zweiter Bereich','area_sort'=>20];
$departmentHtml=$adapter->render($departmentStand,$block,[]);
documentAssert(str_contains($departmentHtml,'Zweiter Bereich')&&!str_contains($departmentHtml,'Transport'),'Captured role-specific department was not used');
$missingDepartment=$departmentStand;unset($missingDepartment['parties']['internal_contact_departments']);
try{$adapter->render($missingDepartment,$block,[]);throw new RuntimeException('Missing captured department accepted');}catch(DomainException){}
$personRows=[$persons['parties']['internal_contacts'][17]+['assignment_role'=>'sales']];
$persons['contact_presentation']=['tenant_id'=>1,'offer_id'=>7,'default'=>['persons'=>$personRows,'booking'=>[],'suppressed'=>['company'=>true,'booking'=>true]],'blocks'=>[10=>['persons'=>$personRows,'booking'=>[]]]];
$pdf=$renderer->render($sign($persons));documentAssert($guard->calls===0,'Persons renderer performed live queries: '.json_encode($guard->traces));
if($path=getenv('TENANT_PERSONS_TEST_PDF'))file_put_contents($path,$pdf);
echo "Captured persons: explicit assignments, visibility, role overrides, grouping, deduplication and zero live reads passed.\n";
