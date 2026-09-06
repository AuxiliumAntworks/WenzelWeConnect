<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_instance_bootstrap.php';
require __DIR__.'/support/offer_block_readiness_schema.php';

use App\Services\OfferBlockReadinessService as Ready;

$complete = new ContactTestPdo();
readinessTestSchema($complete);
$empty = new ContactTestPdo();
foreach (['blocks','editor','templates'] as $method) {
    orderingAssertSame(true,Ready::$method($complete),'Complete schema was not recognized: '.$method);
    orderingAssertSame(false,Ready::$method($empty),'Schema state leaked between connections: '.$method);
    orderingAssertSame(true,Ready::$method($complete),'Empty schema polluted a complete connection: '.$method);
}
foreach (['offer_block_categories','offer_blocks','offer_block_instances','offer_locations','offer_surcharge_types','wenzel_contact_departments','wenzel_contacts','offer_contact_assignments'] as $missing) {
    $pdo = new ContactTestPdo(); readinessTestSchema($pdo);
    $pdo->exec('DROP TABLE '.$missing);
    orderingAssertSame(false,Ready::blocks($pdo),'Missing base table was ignored: '.$missing);
}
foreach (['offer_blocks'=>['group_code','default_display_number'], 'offer_block_instances'=>['group_code','display_number','document_sort_order','edit_status','required_hint']] as $table=>$columns) {
    foreach ($columns as $column) {
        $pdo = new ContactTestPdo(); readinessTestSchema($pdo);
        $pdo->query('ALTER TABLE '.$table.' DROP COLUMN '.$column);
        orderingAssertSame(false,Ready::editor($pdo),'Missing editor column was ignored: '.$table.'.'.$column);
        orderingAssertSame(true,Ready::blocks($pdo),'Legacy base schema was incorrectly disabled.');
    }
}
$complete->exec('DROP TABLE offer_block_groups');
orderingAssertSame(false,Ready::editor($complete),'Missing editor group table was ignored.');
orderingAssertSame(true,Ready::blocks($complete),'Missing optional editor table disabled base blocks.');
foreach (['offer_block_template_sets','offer_block_template_items'] as $table) {
    $pdo = new ContactTestPdo(); readinessTestSchema($pdo);
    $pdo->exec('DROP TABLE '.$table);
    orderingAssertSame(false,Ready::templates($pdo),'Incomplete template storage was accepted.');
    $pdo->exec('CREATE TABLE '.$table.' (id INTEGER PRIMARY KEY)');
    orderingAssertSame(true,Ready::templates($pdo),'Template readiness retained stale negative state after installation.');
}
$failing = new class extends PDO {
    public function __construct() {}
    public function quote(string $string, int $type = PDO::PARAM_STR): string|false { return "'".$string."'"; }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false { throw new PDOException('Metadata unavailable'); }
};
foreach (['blocks','editor','templates'] as $method) { orderingAssertSame(false,Ready::$method($failing),'Metadata error escaped readiness check.'); }
orderingAssertSame([], $empty->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(), 'Readiness checks created schema.');
echo "offer block readiness service test passed\n";
