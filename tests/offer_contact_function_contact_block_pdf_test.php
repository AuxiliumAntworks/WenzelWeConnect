<?php
declare(strict_types=1);
// Nutzerauftrag 10.11.2026: „Funktion im Kontaktbaustein“ je Angebot. Abgewählt entfällt im
// Abschnitt „Ansprechpartner“ des Kontaktbausteins nur function_title; role_title, Name und
// Kontaktdaten bleiben. Ohne Auswahl bzw. mit Altbestand (nur intro/signature) bleibt alles wie bisher.
// Wenzel-Pfad (OfferContactPresentationService::prepareRows) und Mandantenpfad (erfasster Stand).
require __DIR__.'/tenant_offer_pdf_document_test.php';
use App\Services\OfferContactFunctionPdfService as FunctionPdf;
$assertBlock=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
$json=static fn(?bool $contact):?string=>$contact===null?null:json_encode(['area_lead'=>0,FunctionPdf::KEY=>['intro'=>false,'signature'=>false,'contact'=>$contact]]);
$legacy='{"area_lead":0,"function_display":{"intro":false,"signature":false}}';

// 1) Mandantenpfad: Kontakt-Gesamtbaustein aus dem erfassten Stand, ohne Live-Abfragen.
$stand['content']['offer_block_instances'][]=['id'=>9,'offer_id'=>7,'block_code'=>'wenzel.contact_group','title'=>'Kontakt','sort_order'=>90];
$stand['contact_presentation']=['tenant_id'=>1,'offer_id'=>7,'default'=>[
 'suppressed'=>['company'=>true],
 'persons'=>[
  ['id'=>1,'name'=>'Klaus Synthetisch','assignment_role'=>'processor','function_title'=>'Bereichsleitung Synthetisch','role_title'=>'','email'=>'klaus@example.test','phone'=>'+43 1 000 00-10'],
  ['id'=>2,'name'=>'Rita Synthetisch','assignment_role'=>'processor','function_title'=>'Leitung Innendienst','role_title'=>'Teamrolle Synthetisch','email'=>'rita@example.test'],
 ],
 'booking'=>[['fallback_text'=>'Auftragskontakt Test']],
],'blocks'=>[]];
foreach(['ohne Auswahl'=>[null,true],'Altbestand'=>[$legacy,true],'angehakt'=>[$json(true),true],'abgewählt'=>[$json(false),false]] as $case=>[$raw,$visible]){
 $s=$stand;$s['content']['offer']['contact_pdf_roles_json']=$raw;
 $calls=$guard->calls;
 $html=$composer->compose($s)['body_html'];
 $assertBlock($guard->calls===$calls,$case.': tenant contact block read live data');
 $part=substr($html,(int)strpos($html,'wenzel-contact-persons'));
 $assertBlock(str_contains($part,'Klaus Synthetisch')&&str_contains($part,'klaus@example.test')&&str_contains($part,'+43 1 000 00-10')&&str_contains($part,'Rita Synthetisch'),$case.': tenant contact data lost');
 $assertBlock(str_contains($part,'Bereichsleitung Synthetisch')===$visible&&str_contains($part,'Leitung Innendienst')===$visible,$case.': tenant function switch ignored');
 $assertBlock(str_contains($part,'Teamrolle Synthetisch'),$case.': tenant role_title removed');
 $assertBlock(!str_contains($part,'<br><br>'),$case.': empty function line left behind');
}
// Ungültige gespeicherte Auswahl wird nicht still umgedeutet.
$bad=$stand;$bad['content']['offer']['contact_pdf_roles_json']=json_encode([FunctionPdf::KEY=>['contact'=>1]]);
try{$composer->compose($bad);throw new RuntimeException('Invalid contact selection accepted');}catch(DomainException){}

// 2) Wenzel-Pfad: dieselbe Auswahl aus der Angebotszeile, einmal je PDF gelesen.
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY, contact_pdf_roles_json TEXT)');
$pdo->exec('INSERT INTO offers (id,contact_pdf_roles_json) VALUES (4711,NULL)');
$person=['id'=>1,'name'=>'Klaus Synthetisch','assignment_role'=>'processor','function_title'=>'Bereichsleitung Synthetisch','role_title'=>'Teamrolle Synthetisch','email'=>'klaus@example.test'];
$rows=['blocks'=>[['id'=>1,'block_code'=>'wenzel.contact_group','title'=>'Kontakt']],'_contactPresentation'=>['persons'=>[$person],'booking'=>[],'company'=>null,'suppressed'=>[]]];
foreach(['ohne Auswahl'=>[null,true],'Altbestand'=>[$legacy,true],'abgewählt'=>[$json(false),false]] as $case=>[$raw,$visible]){
 $q=$pdo->prepare('UPDATE offers SET contact_pdf_roles_json=? WHERE id=4711');$q->execute([$raw]);
 $prepared=App\Services\OfferContactPresentationService::prepareRows($pdo,$rows,4711);
 $html=App\Views\OfferContactRenderer::personsPdfHtml($prepared['_contactPresentation']['persons']);
 $assertBlock(str_contains($html,'Klaus Synthetisch')&&str_contains($html,'klaus@example.test')&&str_contains($html,'Teamrolle Synthetisch'),$case.': Wenzel contact data lost');
 $assertBlock(str_contains($html,'Bereichsleitung Synthetisch')===$visible,$case.': Wenzel function switch ignored');
}
// Ohne Kontaktbaustein wird die Auswahl nicht gelesen und nichts verändert.
$plain=['blocks'=>[['id'=>2,'block_code'=>'text.free','title'=>'Text']]];
$assertBlock(App\Services\OfferContactPresentationService::prepareRows($pdo,$plain,4711)===$plain,'Rows without contact block changed');
// Einleitung/Signatur bleiben von der neuen Auswahl unabhängig.
$assertBlock(FunctionPdf::fromJson($json(false))['intro']===false&&FunctionPdf::fromJson(json_encode([FunctionPdf::KEY=>['contact'=>false]]))['intro']===true,'Areas not independent');
echo "PASS: Funktion im Kontaktbaustein – Mandanten- und Wenzel-Pfad, Altbestand unverändert, role_title erhalten, keine Live-Abfragen im Mandantenpfad.\n";
