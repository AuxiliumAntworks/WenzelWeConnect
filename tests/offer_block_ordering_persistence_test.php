<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_ordering_bootstrap.php';

use App\Services\OfferBlockNumberingService as Numbering;
use App\Services\OfferBlockOrderingService as Ordering;
use App\Services\OfferStructureService as Structure;

// MySQL SHOW TABLES/COLUMNS checks are outside this isolated SQLite fixture.
function offer_blocks_ready(): bool { return true; }
function offer_block_editor_ready(): bool { return true; }

$pdo = $serviceOptionsPdo;
foreach (['group_code TEXT', 'default_display_number TEXT', 'sort_order INTEGER', 'is_active INTEGER'] as $column) {
    $pdo->query('ALTER TABLE offer_blocks ADD COLUMN '.$column);
}
foreach (['content TEXT', 'display_number TEXT', 'group_code TEXT', 'updated_by INTEGER', 'updated_at TEXT'] as $column) {
    $pdo->query('ALTER TABLE offer_block_instances ADD COLUMN '.$column);
}
$pdo->exec('CREATE TABLE offer_block_groups (code TEXT PRIMARY KEY, default_number_prefix TEXT, sort_order INTEGER)');
$pdo->exec('CREATE TABLE offer_block_template_sets (id INTEGER PRIMARY KEY)');
$pdo->exec('CREATE TABLE offer_block_template_items (template_id INTEGER, block_id INTEGER, sort_order INTEGER)');
$pdo->exec("INSERT INTO offer_block_groups VALUES ('terms', '5', 50)");
$pdo->exec("INSERT INTO offer_blocks (id,code,name,group_code,default_display_number,sort_order,is_active,structure_area_key) VALUES
    (1,'cover.customer','Cover','cover','0',1,1,'front'),
    (2,'logistics.services','Logistics','logistics_services','10',20,1,'logistics_container'),
    (3,'route.destinations','Destination','destinationen','11',30,1,'road_destination'),
    (4,'terms.a','Terms','terms','30',40,1,'terms'),
    (5,'wenzel.contact_group','Contact','contact_group','20',50,1,'contact_container'),
    (6,'terms.inactive','Inactive','terms','31',60,0,'terms')");
Structure::rules(true);
// The template display follows configured parent/child structure, including
// inactive rules, independently of historical library display numbers.
$pdo->exec("UPDATE offer_structure_rules SET sort_order=5000");
$pdo->exec("UPDATE offer_structure_rules SET sort_order=0 WHERE area_key='front'");
$pdo->exec("UPDATE offer_structure_rules SET sort_order=10 WHERE area_key='contact_container'");
$pdo->exec("UPDATE offer_structure_rules SET sort_order=20 WHERE area_key='logistics_container'");
$pdo->exec("UPDATE offer_structure_rules SET sort_order=900, numbering_enabled=0, is_active=0 WHERE area_key='road_destination'");
$pdo->exec("UPDATE offer_structure_rules SET sort_order=30 WHERE area_key='terms'");
$templates = $pdo->query('SELECT * FROM offer_blocks WHERE is_active=1 ORDER BY id DESC')->fetchAll();
orderingAssertSame([1,5,2,3,4], array_column(Ordering::sortTemplates($templates), 'id'), 'Template structure hierarchy was replaced by flat rule/library order.');
$numbers = Numbering::templateNumberMap($templates);
orderingAssertSame(['number'=>'—','is_child'=>false,'parent_label'=>''], $numbers[1], 'Front matter template label changed.');
orderingAssertSame(['number'=>'10','is_child'=>false,'parent_label'=>''], $numbers[5], 'Template main number ignored configured sort order.');
orderingAssertSame(['number'=>'','is_child'=>true,'parent_label'=>'Logistik-Bausteine'], $numbers[3], 'Inactive child rule, disabled numbering or parent label lost.');
orderingAssertSame(['main'=>0,'child'=>1,'orphan'=>2], Ordering::templateStructureOrderMap([
    ['area_key'=>'orphan','parent_key'=>'missing'], ['area_key'=>'child','parent_key'=>'main'], ['area_key'=>'main','parent_key'=>''],
]), 'Orphan template areas no longer follow complete parent/child groups.');

$pdo->exec('INSERT INTO offer_block_template_sets VALUES (1),(2)');
$pdo->exec('INSERT INTO offer_block_template_items VALUES (1,4,1),(1,3,2),(1,2,3),(1,5,4),(1,1,5),(1,6,777),(2,4,9),(2,1,8)');
Ordering::normalizeTemplateItems($pdo, 1);
orderingAssertSame([1=>10,5=>20,2=>30,3=>40,4=>50,6=>777], $pdo->query('SELECT block_id,sort_order FROM offer_block_template_items WHERE template_id=1 ORDER BY sort_order')->fetchAll(PDO::FETCH_KEY_PAIR), 'Template item order was not persisted or inactive template changed.');
orderingAssertSame([4=>9,1=>8], $pdo->query('SELECT block_id,sort_order FROM offer_block_template_items WHERE template_id=2')->fetchAll(PDO::FETCH_KEY_PAIR), 'Single-template normalization crossed template boundary.');
Ordering::normalizeAllTemplates($pdo);
orderingAssertSame([1=>10,4=>20], $pdo->query('SELECT block_id,sort_order FROM offer_block_template_items WHERE template_id=2 ORDER BY sort_order')->fetchAll(PDO::FETCH_KEY_PAIR), 'All-template normalization missed a set.');
Ordering::normalizeTemplateItems($pdo, 0);
Ordering::normalizeTemplateItems($pdo, 99);

// Real writes: enabled rows in one offer only, explicit actor, group fallback,
// stable numbering/order and untouched content/data.
$insert = $pdo->prepare('INSERT INTO offer_block_instances (id,offer_id,block_id,block_code,is_enabled,document_sort_order,sort_order,display_number,group_code,content,data_json) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
foreach ([[10,1,1,'cover.customer',1,40],[20,1,4,'terms.a',1,20],[30,1,4,'terms.a',1,30],[40,1,4,'terms.a',0,1],[50,2,4,'terms.a',1,1]] as $row) {
    $insert->execute([...$row, $row[5], '88', null, 'Keep content', '{"keep":"data"}']);
}
orderingAssertSame(3, Numbering::renumberOffer($pdo, 1, 77), 'Renumbering did not update exactly the enabled offer instances.');
$rows = $pdo->query('SELECT * FROM offer_block_instances ORDER BY id')->fetchAll();
orderingAssertSame(['','1','2','88','88'], array_column($rows, 'display_number'), 'Stored numbers or offer/enabled boundary changed.');
orderingAssertSame([10,20,30,1,1], array_column($rows, 'document_sort_order'), 'Stored document order changed.');
orderingAssertSame([10,20,30,1,1], array_column($rows, 'sort_order'), 'Stored fallback order diverged.');
orderingAssertSame([77,77,77,null,null], array_column($rows, 'updated_by'), 'Actor or offer boundary changed.');
orderingAssertSame('terms', $rows[1]['group_code'], 'Library group fallback was not persisted.');
orderingAssertSame(array_fill(0, 5, 'Keep content'), array_column($rows, 'content'), 'Renumbering changed content.');
orderingAssertSame(array_fill(0, 5, '{"keep":"data"}'), array_column($rows, 'data_json'), 'Renumbering changed instance data.');
orderingAssertSame(0, Numbering::renumberOffer($pdo, 99, null), 'Missing offer returned changed rows.');
Numbering::renumberOffer($pdo, 1, null);
orderingAssertSame(null, $pdo->query('SELECT updated_by FROM offer_block_instances WHERE id=20')->fetchColumn(), 'Nullable actor was not preserved.');
echo "offer block ordering persistence test passed\n";
