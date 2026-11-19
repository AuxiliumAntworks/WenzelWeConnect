<?php
declare(strict_types=1);
// Nutzerauftrag 12.11.2026: Kundenbetreuer im PDF-Kontaktbaustein immer unter dem gepflegten Bereich „Vertrieb“.
// Anlass Angebot 686: Michael Pink (Stammdatenbereich Lagerlogistik) war als Kundenbetreuer unter „Lagerlogistik“ angedruckt.
// Prüft Gruppierung (Wenzel-Renderer), Vorrang der Bereichsleitung, Rückfall ohne Bereich „Vertrieb“,
// Mandanten-PDF aus erfasstem Stand (ohne Live-Abfragen, alte Stände unverändert) und Abfrage-Cache.
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\OfferContactDataService as Data;
use App\Services\OfferContactSalesArea as SalesArea;

$assert=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
$layout=static function(array $groups):array{$out=[];foreach($groups as $group)foreach($group['roles'] as $role)foreach($role['rows'] as $row)$out[(int)$row['id']]=[$group['title'],$role['title']];return $out;};
$vertrieb=['area_id'=>1147,'area_name'=>'Vertrieb','area_sort'=>5];

// 1. Fall 686: Bereichsleitung ausgeschaltet, Michael Pink nur als Kundenbetreuer, Stammdatenbereich Lagerlogistik.
$pink=['id'=>4,'name'=>'Michael Pink','area_id'=>717,'area_name'=>'Lagerlogistik','area_sort'=>60,'department_name'=>'Lagerlogistik','department_sort'=>60];
$rows=[
    $pink+['assignment_role'=>'sales'],
    ['id'=>2,'name'=>'Heike Pammer','assignment_role'=>'processor','area_id'=>1556,'area_name'=>'Teil- und Komplettladung national','area_sort'=>20],
    ['id'=>5,'name'=>'Thomas Garbauer','assignment_role'=>'dispatcher','area_id'=>1,'area_name'=>'Stückgut','area_sort'=>10],
    ['id'=>9,'name'=>'Ohne Bereich','assignment_role'=>'sales'],
];
$before=$layout(Data::groupPersons($rows));
$assert($before[4]===['Lagerlogistik','Kundenbetreuer'],'Ausgangsfehler nicht nachgestellt: '.json_encode($before[4]));
$after=$layout(Data::groupPersons(SalesArea::apply($rows,$vertrieb)));
$assert($after[4]===['Vertrieb','Kundenbetreuer'],'Kundenbetreuer nicht unter Vertrieb: '.json_encode($after[4]));
$assert($after[9]===['Vertrieb','Kundenbetreuer'],'Kundenbetreuer ohne Bereich nicht unter Vertrieb');
$assert($after[2]===$before[2]&&$after[5]===$before[5],'Andere Rollen verändert');
$groups=Data::groupPersons(SalesArea::apply($rows,$vertrieb));
$assert(array_values(array_map(static fn($g)=>$g['title'],$groups))===['Vertrieb','Stückgut','Teil- und Komplettladung national'],'Sortierung nach Bereich Vertrieb falsch: '.json_encode(array_column($groups,'title')));

// 2. Bereichsleitung eingeschaltet: höchste Rolle gewinnt, abgeleitete Bereiche bleiben, keine zusätzliche Vertriebszeile.
$withLead=array_merge($rows,[array_replace($pink,['assignment_role'=>'area_lead','area_id'=>1,'area_name'=>'Stückgut, Teil- und Komplettladung national','area_sort'=>10])]);
$leadLayout=$layout(Data::groupPersons(SalesArea::apply($withLead,$vertrieb)));
$assert($leadLayout[4]===['Stückgut, Teil- und Komplettladung national','Bereichsleitung'],'Bereichsleitung verändert: '.json_encode($leadLayout[4]));
$html=(new App\Views\ViewRenderer())->render('offers/contact/persons-pdf',['groups'=>Data::groupPersons(SalesArea::apply($withLead,$vertrieb))]);
$assert(substr_count($html,'Michael Pink')===1,'Person doppelt angedruckt');

// 3. Ohne Bereich „Vertrieb“ bleibt das bisherige Verhalten; historische Zeilen ohne Zuordnungsrolle über Rollencode.
$assert(SalesArea::apply($rows,null)===$rows,'Rückfall ohne Vertriebsbereich verändert Zeilen');
$legacy=SalesArea::apply([['id'=>30,'name'=>'Alt','contact_role_code'=>'sales','area_name'=>'Seefracht'],['id'=>31,'name'=>'Alt2','contact_role_code'=>'processor','area_name'=>'Seefracht']],$vertrieb);
$assert($legacy[0]['area_name']==='Vertrieb'&&$legacy[1]['area_name']==='Seefracht','Rollencode-Zeilen falsch behandelt');

// 4. Ermittlung des Bereichs: aktiv und exakt „Vertrieb“, je Verbindung einmal abgefragt.
$sqlite=new class('sqlite::memory:') extends PDO {public int $prepares=0;public function prepare(string $q,array $o=[]):PDOStatement|false{if(str_contains($q,'wenzel_contact_areas WHERE name'))$this->prepares++;return parent::prepare($q,$o);}};
$sqlite->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$sqlite->exec('CREATE TABLE wenzel_contact_areas(id INTEGER PRIMARY KEY,name TEXT NOT NULL,sort_order INTEGER NOT NULL DEFAULT 100,is_active INTEGER NOT NULL DEFAULT 1)');
$sqlite->exec("INSERT INTO wenzel_contact_areas VALUES(1,'Stückgut',10,1),(717,'Lagerlogistik',60,1),(1147,'Vertrieb',5,1)");
$assert(SalesArea::lookup($sqlite)===$vertrieb,'Vertriebsbereich nicht ermittelt');
SalesArea::lookup($sqlite);$assert($sqlite->prepares===1,'Vertriebsbereich mehrfach abgefragt: '.$sqlite->prepares);
$sqlite->exec('UPDATE wenzel_contact_areas SET is_active=0 WHERE id=1147');SalesArea::forget($sqlite);
$assert(SalesArea::lookup($sqlite)===null,'Inaktiver Vertriebsbereich verwendet');
$sqlite->exec("UPDATE wenzel_contact_areas SET is_active=1,name='Verkauf' WHERE id=1147");SalesArea::forget($sqlite);
$assert(SalesArea::lookup($sqlite)===null,'Umbenannter Bereich verwendet');
$empty=new PDO('sqlite::memory:');$assert(SalesArea::lookup($empty)===null,'Fehlende Tabelle nicht abgefangen');

// 5. Mandanten-PDF aus erfasstem Stand: ohne Live-Abfragen, alte Stände unverändert, ungültige Erfassung abgelehnt.
require __DIR__.'/tenant_offer_pdf_document_test.php';
$guard=new class extends PDO {public int $calls=0;public function __construct(){}
 public function prepare(string $q,array $options=[]):PDOStatement|false{$this->calls++;throw new LogicException('Live database');}
 public function query(string $q,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$this->calls++;throw new LogicException('Live database');}};
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$guard);
$persons=$stand;
$persons['parties']['internal_contacts']=[4=>$pink+['email'=>'pink@example.invalid'],2=>['id'=>2,'name'=>'Heike Pammer','area_name'=>'Teil- und Komplettladung national','area_sort'=>20,'department_name'=>'TL']];
$persons['content']['offer']['contact_pdf_roles_json']='{"area_lead":0}';
$persons['content']['offer_contact_assignments']=[['offer_id'=>7,'contact_id'=>4,'assignment_role'=>'sales','show_on_pdf'=>1],['offer_id'=>7,'contact_id'=>4,'assignment_role'=>'area_lead','show_on_pdf'=>1],['offer_id'=>7,'contact_id'=>2,'assignment_role'=>'processor','show_on_pdf'=>1]];
$block=['id'=>10,'offer_id'=>7,'block_code'=>'wenzel.contact_persons_placeholder','title'=>'Ansprechpartner','sort_order'=>10];
$adapter=new App\Tenancy\TenantOfferPdfPersons();
$old=$adapter->render($persons,$block,[]);
$assert(str_contains($old,'Lagerlogistik')&&!str_contains($old,'Vertrieb'),'Alter Stand ohne Erfassung verändert');
$captured=$persons;$captured['parties']['sales_area']=$vertrieb;
$new=$adapter->render($captured,$block,[]);
$assert(str_contains($new,'Vertrieb')&&!str_contains($new,'Lagerlogistik')&&str_contains($new,'Teil- und Komplettladung national'),'Mandanten-PDF nicht unter Vertrieb');
$assert(strpos($new,'Vertrieb')<strpos($new,'Teil- und Komplettladung national'),'Mandanten-PDF Sortierung falsch');
$none=$persons;$none['parties']['sales_area']=null;$assert($adapter->render($none,$block,[])===$old,'Erfasstes null verändert Ausgabe');
foreach([['area_id'=>'1147','area_name'=>'Vertrieb','area_sort'=>5],['area_id'=>1147,'area_name'=>'','area_sort'=>5],'Vertrieb'] as $bad){
    $broken=$persons;$broken['parties']['sales_area']=$bad;
    try{$adapter->render($broken,$block,[]);throw new RuntimeException('Ungültiger Vertriebsbereich akzeptiert');}catch(DomainException){}
}
$assert($guard->calls===0,'Mandanten-PDF hat live abgefragt');
echo "PASS: Kundenbetreuer unter Vertrieb (Wenzel-Gruppierung und Mandanten-PDF), Bereichsleitung unverändert, Rückfall ohne/inaktiven/umbenannten Bereich, alte Stände unverändert, ein Abfrage je Verbindung.\n";
