<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_category_bootstrap.php';

use App\Services\OfferBlockCategoryService as Category;

// No ambient connection or global metadata helper is available in this test.
$pdo = new CategoryTestPdo(); categoryTestSchema($pdo);
categoryTestBlock($pdo,['id'=>1,'code'=>'freight.table','config_json'=>'{"editor":"free_text"}']);
categoryTestBlock($pdo,['id'=>2,'code'=>'surcharge.additional_services','is_active'=>0]);
categoryTestBlock($pdo,['id'=>3,'code'=>'custom.legacy','group_code'=>'services_additioal','config_json'=>'{broken','deleted_at'=>'2026-09-01']);
categoryTestBlock($pdo,['id'=>4,'code'=>'custom.text.a','block_type'=>'content']);
categoryTestBlock($pdo,['id'=>5,'code'=>'freight_costs.spot','config_json'=>'{"editor":"free_text"}']);
categoryTestBlock($pdo,['id'=>6,'code'=>'custom.other','config_json'=>null]);
$before = $pdo->query('SELECT * FROM offer_blocks ORDER BY id')->fetchAll();
categorySame(5, Category::syncDerivedTypes($pdo), 'Sync skipped historical, inactive or deleted catalog rows.');
$after = $pdo->query('SELECT * FROM offer_blocks ORDER BY id')->fetchAll();
categorySame(['freight','surcharge','surcharge','content','content','custom'], array_column($after,'block_type'), 'Sync used detected editor instead of raw config or changed category fallbacks.');
foreach ($after as $i=>$row) {
    $expected = $before[$i];
    $expected['block_type'] = $row['block_type'];
    if ($i !== 3) { $expected['updated_at'] = '2026-09-06 12:00:00'; }
    categorySame($expected,$row,'Sync changed unrelated catalog fields or an unchanged timestamp.');
}
categorySame(0,Category::syncDerivedTypes($pdo),'Repeated sync wrote unchanged rows.');
categorySame($after,$pdo->query('SELECT * FROM offer_blocks ORDER BY id')->fetchAll(),'Repeated sync changed state.');

$empty = new CategoryTestPdo();
categorySame(0,Category::syncDerivedTypes($empty),'A complete connection polluted an empty connection.');
categorySame([], $empty->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(), 'Sync created missing schema.');
$empty->exec('CREATE TABLE offer_blocks (id INTEGER PRIMARY KEY,group_code TEXT,code TEXT,config_json TEXT,updated_at TEXT)');
categorySame(0,Category::syncDerivedTypes($empty),'Missing type column was ignored.');
$empty->exec('ALTER TABLE offer_blocks ADD COLUMN block_type TEXT');
$empty->exec("INSERT INTO offer_blocks VALUES (1,'freight','unknown','{}','old','wrong')");
categorySame(1,Category::syncDerivedTypes($empty),'Freshly installed column was hidden by stale metadata.');
foreach (['SHOW TABLES','SHOW COLUMNS'] as $failure) {
    $pdo->metadataFailure = $failure;
    categorySame(0,Category::syncDerivedTypes($pdo),'Metadata error escaped sync readiness check.');
}
$pdo->metadataFailure = '';
$pdo->exec("UPDATE offer_blocks SET block_type='wrong',updated_at='old timestamp' WHERE id IN (1,2)");
$pending = $pdo->query('SELECT * FROM offer_blocks ORDER BY id')->fetchAll();
$pdo->beginTransaction();
categorySame(2,Category::syncDerivedTypes($pdo),'Sync failed inside caller transaction.');
categorySame(true,$pdo->inTransaction(),'Sync ended the caller transaction.');
$pdo->rollBack();
categorySame($pending,$pdo->query('SELECT * FROM offer_blocks ORDER BY id')->fetchAll(),'Caller rollback did not restore catalog.');
$pdo->exec("CREATE TRIGGER reject_type BEFORE UPDATE ON offer_blocks WHEN NEW.id=2 BEGIN SELECT RAISE(ABORT,'write rejected'); END");
$pdo->beginTransaction();
$failed = false;
try { Category::syncDerivedTypes($pdo); } catch (PDOException) { $failed = true; }
categorySame(true,$failed,'Write error was swallowed.');
categorySame(true,$pdo->inTransaction(),'Write failure ended caller transaction.');
$pdo->rollBack();
categorySame($pending,$pdo->query('SELECT * FROM offer_blocks ORDER BY id')->fetchAll(),'Rollback after write failure did not restore earlier updates.');
echo "offer block category sync test passed\n";
