<?php
declare(strict_types=1);
require __DIR__.'/support/customer_list_bootstrap.php';
use App\Services\OfferListPersonFilterService as Filter;
$pdo=new CustomerListTestPdo();$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->createFunction('LOWER', fn($v)=>mb_strtolower((string)$v,'UTF-8'));
function db_table_exists(PDO $pdo,string $table):bool { $s=$pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name=?");$s->execute([$table]);return (bool)$s->fetchColumn(); }
function db_column_exists(string $table,string $column):bool { global $pdo;return in_array($column,array_column($pdo->query('PRAGMA table_info('.$table.')')->fetchAll(PDO::FETCH_ASSOC),'name'),true); }
$pdo->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY,spot_dispatcher_user_id INTEGER,status TEXT,hidden_at TEXT)');
$pdo->exec('CREATE TABLE wenzel_contacts (id INTEGER PRIMARY KEY,name TEXT,is_active INTEGER)');
$pdo->exec('CREATE TABLE offer_contact_assignments (offer_id INTEGER,contact_id INTEGER,assignment_role TEXT,show_on_pdf INTEGER)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,name TEXT,email TEXT)');
$pdo->exec("INSERT INTO offers VALUES (1,NULL,'draft',NULL),(2,NULL,'sent',NULL),(3,8,'draft',NULL),(4,NULL,'draft','deleted')");
$pdo->exec("INSERT INTO wenzel_contacts VALUES (1,'Jörg Müller',1),(2,'Anna Außen',1),(3,'Eva Innen',1),(4,'Historisch',0)");
$pdo->exec("INSERT INTO users VALUES (8,'Spot Dispo','spot@example.test')");
$pdo->exec("INSERT INTO offer_contact_assignments VALUES (1,1,'dispatcher',0),(1,1,'dispatcher',1),(1,2,'sales',1),(1,3,'processor',1),(2,1,'sales',1),(2,4,'processor',1),(4,1,'dispatcher',1)");
function matches(array $query,string $search=''):array { global $pdo;$p=Filter::predicates($pdo,Filter::input($query),$search);$where=array_merge(['o.hidden_at IS NULL'],$p['where']);if($p['search']!=='')$where[]=$p['search'];$sql=' FROM offers o WHERE '.implode(' AND ',$where);$s=$pdo->prepare('SELECT o.id'.$sql.' ORDER BY o.id');$s->execute($p['params']);$ids=$s->fetchAll(PDO::FETCH_COLUMN);$s=$pdo->prepare('SELECT COUNT(*)'.$sql);$s->execute($p['params']);if((int)$s->fetchColumn()!==count($ids))throw new RuntimeException('Count/result mismatch');return $ids; }
function same(array $want,array $got):void { if($want!==$got)throw new RuntimeException(json_encode([$want,$got])); }
same([1],matches(['dispatcher_id'=>'contact:1']));
same([2],matches(['sales_id'=>'contact:1']));
same([1],matches(['dispatcher_id'=>'contact:1','sales_id'=>'contact:2','processor_id'=>'contact:3']));
same([],matches(['dispatcher_id'=>'contact:1','processor_id'=>'contact:4']));
same([3],matches(['dispatcher_id'=>'user:8']));
same([1,2],matches([],'Müller'));
same([3],matches([],'Spot Dispo'));
same([2],matches(['processor_id'=>'contact:4']));
same([],matches(['processor_id'=>"' OR 1=1 --"]));
same([1,2,3],matches(['processor_id'=>[]]));
same([],matches(['sales_id'=>'user:8']));
same([],matches(['sales_id'=>'contact:999']));
// Identical names must not select another contact or the same ID in the user namespace.
$pdo->exec("INSERT INTO wenzel_contacts VALUES (8,'Jörg Müller',1)");
$pdo->exec("INSERT INTO offer_contact_assignments VALUES (2,8,'dispatcher',1)");
same([1],matches(['dispatcher_id'=>'contact:1']));
same([2],matches(['dispatcher_id'=>'contact:8']));
same([3],matches(['dispatcher_id'=>'user:8']));
$options=Filter::options($pdo,['o.hidden_at IS NULL']);
same(['contact:2','contact:1'],array_keys($options['sales']));
same(['Außen, Anna','Müller, Jörg'],array_values($options['sales']));
same(['Historisch','Innen, Eva'],array_values($options['processor']));
$scoped=Filter::options($pdo,['o.hidden_at IS NULL','o.id=:scope_id'],[':scope_id'=>1]);
same(['contact:1'],array_keys($scoped['dispatcher']));
same(['contact:3'],array_keys($scoped['processor']));
// Structured compound surnames have priority over the legacy full-name fallback.
$pdo->exec('ALTER TABLE wenzel_contacts ADD first_name TEXT');
$pdo->exec('ALTER TABLE wenzel_contacts ADD last_name TEXT');
$pdo->exec("UPDATE wenzel_contacts SET first_name='Anna',last_name='von der Leyen' WHERE id=2");
same(['Müller, Jörg','von der Leyen, Anna'],array_values(Filter::options($pdo)['sales']));
$pdo->exec('DROP TABLE offer_contact_assignments');
same([],Filter::options($pdo)['sales']);
same([],matches(['sales_id'=>'contact:2']));
same([3],matches(['dispatcher_id'=>'user:8']));
echo "offer list person filter tests passed\n";
