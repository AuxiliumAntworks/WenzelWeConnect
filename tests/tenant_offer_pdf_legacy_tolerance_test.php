<?php
declare(strict_types=1);
// 27.11.2026 (Wenzel-Umschaltung, Nutzerentscheidungen „Altdaten wie bisher“, alle Mandanten): Erfassung in der Mandanten-PDF-
// Vorbereitung für Kontaktzuordnungen ohne PDF-Rolle bzw. mit inaktivem Kontakt, lesenden Verfasser-Rückfall der
// Innendienst-Signatur und globale Textvariablen des Bestandsmandanten. Nur synthetische SQLite-Daten.
require dirname(__DIR__).'/vendor/autoload.php';
function toleranceAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}

$pdo=new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
$pdo->exec("CREATE TABLE wenzel_contacts(id INTEGER PRIMARY KEY,name TEXT,email TEXT,is_active INTEGER,department_id INTEGER,sort_order INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE wenzel_contact_departments(id INTEGER PRIMARY KEY,name TEXT)");
$pdo->exec("CREATE TABLE tenant_internal_contacts(tenant_id INTEGER,contact_id INTEGER)");
$pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,username TEXT,name TEXT,email TEXT,wenzel_contact_id INTEGER,signature_text TEXT)");
$pdo->exec("CREATE TABLE offers(id INTEGER PRIMARY KEY,tenant_id INTEGER,created_by INTEGER)");
$pdo->exec("CREATE TABLE offer_contact_assignments(id INTEGER PRIMARY KEY,offer_id INTEGER,contact_id INTEGER,assignment_role TEXT)");
$pdo->exec("CREATE TABLE tenant_operation_primary(id INTEGER PRIMARY KEY,tenant_id INTEGER)");
$pdo->exec("CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT)");
$pdo->exec("CREATE TABLE global_text_variables(id INTEGER PRIMARY KEY,variable_key TEXT,variable_value TEXT,is_active INTEGER,sort_order INTEGER)");
$pdo->exec("INSERT INTO wenzel_contacts VALUES(11,'Aktiver Innendienst','a@example.invalid',1,NULL,0),(12,'Inaktiver Kontakt','i@example.invalid',0,NULL,0),(13,'Verfasser','v@example.invalid',1,NULL,0),(14,'Postfach','p@example.invalid',1,NULL,0),(15,'Fremder Verfasser','f@example.invalid',1,NULL,0)");
$pdo->exec("INSERT INTO tenant_internal_contacts VALUES(1,11),(1,12),(1,13),(1,14),(2,15)");
$pdo->exec("INSERT INTO users VALUES(5,'verfasser','Verfasser','v@example.invalid',13,''),(6,'fremd','Fremd','f@example.invalid',15,''),(7,'ohne','Ohne Kontakt','ohne@example.invalid',NULL,'')");
$pdo->exec("INSERT INTO offers VALUES(70,1,5),(71,1,6),(72,1,7)");
$pdo->exec("INSERT INTO tenant_operation_primary VALUES(1,1)");
$pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel'),(2,'gm')");
$pdo->exec("INSERT INTO global_text_variables VALUES(1,'company.name','Wenzel Logistics',1,1),(2,'system.name','Alt',0,2),(3,'bad key','x',1,3)");

// 1. Kontaktzuordnungen wie der bisherige Weg: nur PDF-Rollen, nur aktive Kontakte.
$rows=[['id'=>1,'offer_id'=>70,'contact_id'=>12,'assignment_role'=>''],['id'=>2,'offer_id'=>70,'contact_id'=>11,'assignment_role'=>'processor'],
    ['id'=>3,'offer_id'=>70,'contact_id'=>12,'assignment_role'=>'sales'],['id'=>4,'offer_id'=>70,'contact_id'=>14,'assignment_role'=>'mailbox'],
    ['id'=>5,'offer_id'=>70,'contact_id'=>13,'assignment_role'=>'unknown']];
$kept=App\Tenancy\TenantOfferPdfPreparation::pdfContactAssignments($pdo,$rows);
toleranceAssert(array_column($kept,'id')===[2,4],'Kontaktzuordnungen nicht wie im bisherigen Weg gefiltert');
toleranceAssert(App\Tenancy\TenantOfferPdfPreparation::pdfContactAssignments($pdo,[])===[],'Leere Zuordnungen nicht leer');

// 2. Lesender Verfasser-Rückfall: nur ohne Innendienst, nur freigegebener aktiver Kontakt, nie ein Schreibvorgang.
$preparation=(new ReflectionClass(App\Tenancy\TenantOfferPdfPreparation::class))->newInstanceWithoutConstructor();
(function(PDO $pdo){$this->pdo=$pdo;})->call($preparation,$pdo);
$author=fn(int $tenant,int $offer,array $assignments):int=>(fn()=>$this->signatureAuthor($tenant,$offer,$assignments))->call($preparation);
$before=(int)$pdo->query('SELECT COUNT(*) FROM offer_contact_assignments')->fetchColumn();
toleranceAssert($author(1,70,[])===13,'Verfasser nicht als Signaturrückfall erfasst');
toleranceAssert($author(1,70,[['contact_id'=>11,'assignment_role'=>'processor']])===0,'Rückfall trotz Innendienst');
toleranceAssert($author(1,71,[])===0,'Nicht freigegebener Verfasserkontakt verwendet');
toleranceAssert($author(1,72,[])===0,'Benutzer ohne Kontakt als Kontakt verwendet');
$pdo->exec('UPDATE wenzel_contacts SET is_active=0 WHERE id=13');
toleranceAssert($author(1,70,[])===0,'Inaktiver Verfasserkontakt verwendet');
$pdo->exec('UPDATE wenzel_contacts SET is_active=1 WHERE id=13');
toleranceAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_contact_assignments')->fetchColumn()===$before,'Verfasser wurde gespeichert');

// 3. Globale Textvariablen nur für den Bestandsmandanten, nur aktive, gültige Schlüssel.
$pdo->beginTransaction();
$captured=(new App\Tenancy\TenantOfferPdfGlobalVariables())->capture($pdo,1);
$foreign=(new App\Tenancy\TenantOfferPdfGlobalVariables())->capture($pdo,2);
$pdo->rollBack();
toleranceAssert($captured===['tenant_id'=>1,'values'=>['company.name'=>'Wenzel Logistics']],'Globale Textvariablen falsch erfasst');
toleranceAssert($foreign===[],'Wenzel-Textvariablen an fremden Mandanten übergeben');
toleranceAssert(App\Tenancy\TenantOfferPdfGlobalVariables::values(['tenant_id'=>1,'global_text_variables'=>$captured])===['company.name'=>'Wenzel Logistics'],'Erfasste Werte nicht lesbar');
toleranceAssert(App\Tenancy\TenantOfferPdfGlobalVariables::values(['tenant_id'=>1])===[],'Älterer Stand ohne Erfassung nicht leer');
try{App\Tenancy\TenantOfferPdfGlobalVariables::values(['tenant_id'=>2,'global_text_variables'=>$captured]);throw new RuntimeException('Fremder Stand akzeptiert');}catch(DomainException){}
try{(new App\Tenancy\TenantOfferPdfGlobalVariables())->capture($pdo,1);throw new RuntimeException('Erfassung ohne Transaktion');}catch(LogicException){}

echo "Mandanten-PDF Altdaten-Toleranz: Kontaktrollen/inaktive Kontakte, lesender Verfasser-Rückfall, globale Variablen nur Bestandsmandant passed.\n";
