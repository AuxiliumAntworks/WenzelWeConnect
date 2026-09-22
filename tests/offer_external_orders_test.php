<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\OfferExternalOrderService as Orders;

function orderAssert(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function rejected(callable $call): void {
    try { $call(); } catch (InvalidArgumentException|RuntimeException $e) { return; }
    throw new LogicException('Invalid operation accepted');
}
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY, shippingnet_order_number TEXT, external_order_numbers_json TEXT, status TEXT, hidden_at TEXT, updated_at TEXT)');
$pdo->exec("INSERT INTO offers VALUES (1,'SN-ALT',NULL,'accepted',NULL,NULL),(2,NULL,NULL,'downloaded',NULL,NULL),(3,NULL,NULL,'draft','2026-09-21',NULL)");
$service = new Orders();
$read = static function(int $id) use ($pdo): array { return Orders::rows($pdo->query('SELECT * FROM offers WHERE id='.$id)->fetch(PDO::FETCH_ASSOC)); };
orderAssert($read(1) === [['system'=>'shippingnet','number'=>'SN-ALT']], 'Legacy order lost');
$service->update($pdo, 1, ['order_action'=>'add','order_system'=>'translogica','order_number'=>' TL-002 ']);
$service->update($pdo, 1, ['order_action'=>'add','order_system'=>'shippingnet','order_number'=>'SN-003']);
orderAssert(count($read(1)) === 3, 'Multiple mixed-system orders missing');
$service->update($pdo, 1, ['order_action'=>'add','order_system'=>'translogica','order_number'=>'TL-002']);
orderAssert(count($read(1)) === 3, 'Duplicate submission created a second entry');
$service->update($pdo, 1, ['order_action'=>'add','order_system'=>'shippingnet','order_number'=>'TL-002']);
orderAssert(count($read(1)) === 4, 'Same number in different systems must be allowed');
$key = Orders::key($read(1)[0]);
$service->update($pdo, 1, ['order_action'=>'remove','order_key'=>$key]);
$service->update($pdo, 1, ['order_action'=>'remove','order_key'=>$key]);
orderAssert(count($read(1)) === 3 && $pdo->query('SELECT shippingnet_order_number FROM offers WHERE id=1')->fetchColumn() === 'SN-003', 'Exact removal or compatibility value wrong');
$before = $read(1);
$service->update($pdo, 2, ['order_action'=>'remove','order_key'=>Orders::key($before[0])]);
orderAssert($read(1) === $before && $read(2) === [], 'Removal escaped offer boundary');
foreach ([['order_action'=>'add','order_system'=>'other','order_number'=>'123'], ['order_action'=>'add','order_system'=>'shippingnet','order_number'=>''], ['order_action'=>'add','order_system'=>'shippingnet','order_number'=>str_repeat('Ä',101)], ['order_action'=>'remove','order_key'=>'0'], []] as $bad) {
    rejected(fn()=>$service->update($pdo,1,$bad));
    orderAssert($read(1) === $before, 'Invalid input changed data');
}
foreach ([3,999] as $id) { rejected(fn()=>$service->update($pdo,$id,['order_action'=>'add','order_system'=>'shippingnet','order_number'=>'A'])); }
foreach ($read(1) as $row) { $service->update($pdo,1,['order_action'=>'remove','order_key'=>Orders::key($row)]); }
orderAssert($read(1) === [] && $pdo->query('SELECT shippingnet_order_number FROM offers WHERE id=1')->fetchColumn() === null, 'Removing last order resurrected legacy value');
orderAssert($pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn() === 'accepted', 'Status lock changed');
$pdo->exec("UPDATE offers SET external_order_numbers_json='broken' WHERE id=2");
try { $service->update($pdo,2,['order_action'=>'add','order_system'=>'shippingnet','order_number'=>'A']); throw new LogicException('Corrupted JSON overwritten'); } catch (JsonException) {}
orderAssert(!$pdo->inTransaction(), 'Failed update left transaction open');
echo "External orders: legacy, multi-system add/remove, retries, boundaries, validation and locked status passed.\n";
