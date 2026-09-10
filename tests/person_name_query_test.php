<?php
declare(strict_types=1);
require __DIR__.'/support/customer_list_bootstrap.php';
use App\Services\PersonNameQueryService as Query;
use App\Services\PersonNameService as Names;
use App\Services\SalesAssignmentSettingsService as Sales;
function db_table_exists(PDO $pdo,string $table): bool { return \App\Core\DatabaseSchema::tableExists($pdo,$table); }

$pdo=new CustomerListTestPdo();
$pdo->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT,email TEXT,status TEXT,first_name TEXT,last_name TEXT)');
$pdo->exec("INSERT INTO users VALUES(1,'Anna von der Leyen','anna@example.test','active','Anna','von der Leyen'),(2,'Jörg Müller','joerg@example.test','inactive','Jörg','Müller')");
$rows=Names::forList(Sales::users($pdo));
mailSame('von der Leyen, Anna',array_values($rows)[0]['name'],'Structured surname used by real user provider');
mailSame([1],array_column($rows,'id'),'Active user restriction preserved');
$parts=$pdo->query('SELECT '.Query::columns($pdo,'users','u').' FROM users u WHERE id=1')->fetch(PDO::FETCH_ASSOC);
mailSame(['first_name'=>'Anna','last_name'=>'von der Leyen'],$parts,'Qualified SQL fields');
$legacy=new CustomerListTestPdo();
$legacy->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT,email TEXT,status TEXT)');
$legacy->exec("INSERT INTO users VALUES(3,'Jörg Müller','j@example.test','active')");
mailSame('Müller, Jörg',array_values(Names::forList(Sales::users($legacy)))[0]['name'],'Legacy schema without name parts remains available');
mailSame('Anna von der Leyen',$pdo->query('SELECT name FROM users WHERE id=1')->fetchColumn(),'Display does not rewrite stored name');
mailThrows(fn()=>Query::columns($pdo,'users','u; DROP TABLE users'),'Invalid person query source');
mailThrows(fn()=>Query::columns($pdo,'other_table'),'Invalid person query source');
$pdo->exec('CREATE TABLE wenzel_contacts(id INTEGER PRIMARY KEY,name TEXT,first_name TEXT,last_name TEXT,is_active INTEGER,sort_order INTEGER)');
$pdo->exec("INSERT INTO wenzel_contacts VALUES(10,'Zoe Zimmer','Zoe','Zimmer',1,1),(11,'Anna von der Leyen','Anna','von der Leyen',1,99)");
$pdo->exec('CREATE TABLE offer_contact_assignments(offer_id INTEGER,contact_id INTEGER,assignment_role TEXT)');
$pdo->exec("INSERT INTO offer_contact_assignments VALUES(8,10,'sales'),(8,11,'sales'),(8,11,'sales')");
$offers=(new \App\Services\OfferListContactService())->enrich($pdo,[['id'=>8,'spot_dispatcher_user_id'=>1]]);
mailSame(['von der Leyen, Anna','Zimmer, Zoe'],$offers[0]['sales_contact_names'],'Offer list uses alphabetical structured names and keeps deduplication');
mailSame(['von der Leyen, Anna'],$offers[0]['dispatcher_contact_names'],'Spot dispatcher fallback uses structured names');
echo "person name query tests passed\n";
