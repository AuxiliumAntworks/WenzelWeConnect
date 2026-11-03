<?php
declare(strict_types=1);
require_once __DIR__.'/../app/bootstrap.php';

use App\Services\CustomerContactSyncStatusService as Status;
use App\Services\CustomerContactAddressBookService;

function checkSync(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
$contact = ['id'=>7, 'customer_id'=>9, 'updated_at'=>'2026-09-24 12:00:00'];
$context = ['is_field_sales'=>true, 'available'=>true, 'eligible_customer_ids'=>[9], 'statuses'=>[]];
checkSync(Status::forContact($contact, [])['state'] === 'unknown', 'Load failure must stay unknown');
checkSync(Status::forContact($contact, $context)['state'] === 'not_synced', 'New contact');
$context['statuses'][7] = ['last_status'=>'synced', 'synced_at'=>'2026-09-24 12:01:00'];
checkSync(Status::forContact($contact, $context)['state'] === 'synced', 'Successful transfer');
$contact['updated_at'] = '2026-09-24 12:02:00';
checkSync(Status::forContact($contact, $context)['state'] === 'pending', 'Changed since transfer');
$contact['updated_at'] = '2026-09-24 12:00:00';
foreach (['queued'=>'pending', 'running'=>'pending', 'failed'=>'error', 'skipped'=>'not_synced'] as $queue=>$expected) {
    $context['statuses'][7]['queue_status'] = $queue;
    checkSync(Status::forContact($contact, $context)['state'] === $expected, 'Queue overrides old success: '.$queue);
}
$context['statuses'][7]['queue_status'] = 'completed';
$context['available'] = false;
checkSync(Status::forContact($contact, $context)['state'] === 'not_synced', 'Missing connection');
$context['eligible_customer_ids'] = [10];
checkSync(Status::forContact($contact, $context)['state'] === 'not_eligible', 'Unassigned customer');

final class SaveSyncStatement extends PDOStatement {
    public function __construct(private mixed $value) {}
    public function fetchColumn(int $column = 0): mixed { return $this->value; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $orientation = PDO::FETCH_ORI_NEXT, int $offset = 0): mixed { return false; }
}
final class SaveSyncPdo extends PDO {
    public array $queries = [];
    public bool $busy = false;
    private bool $transaction = false;
    public function __construct() {}
    public function exec(string $statement): int|false { $this->queries[]=$statement; return 0; }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        $this->queries[]=$query;
        return new SaveSyncStatement(str_contains($query, 'GET_LOCK') ? ($this->busy ? 0 : 1) : 0);
    }
    public function beginTransaction(): bool { $this->transaction=true; return true; }
    public function commit(): bool { $this->transaction=false; return true; }
    public function inTransaction(): bool { return $this->transaction; }
}
$pdo = new SaveSyncPdo();
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$service = new CustomerContactAddressBookService();
$service->processQueue(1, 7);
$sql = implode("\n", $pdo->queries);
checkSync(str_contains($sql, 'AND customer_contact_id=7'), 'Immediate processing must only select the saved contact');
checkSync(str_contains($sql, 'FOR UPDATE') && str_contains($sql, 'RELEASE_LOCK'), 'Existing concurrency protection retained');
$pdo->queries=[];
$service->processQueue();
checkSync(!str_contains(implode("\n", $pdo->queries), 'AND customer_contact_id='), 'Cron processes all contacts');
$pdo->busy=true;
$pdo->queries=[];
checkSync($service->processQueue(1, 7)['status'] === 'busy', 'Busy worker leaves durable job queued');
checkSync(!str_contains(implode("\n", $pdo->queries), 'FOR UPDATE'), 'Busy worker does not claim jobs');
try { $service->processQueue(1, 0); throw new LogicException('Invalid contact accepted'); }
catch (RuntimeException $e) { checkSync(!$e instanceof LogicException, 'Invalid ID must not broaden processing'); }
$controller = file_get_contents(__DIR__.'/../app/Http/Controller/CustomerContactController.php');
checkSync(str_contains($controller, '$this->syncAddressBookAutomatically($savedContactId)'), 'Edit save hook');
checkSync(str_contains($controller, '$createdContactId = $this->customerContactInsertId($pdo);') && str_contains($controller, '$this->syncAddressBookAutomatically($createdContactId)'), 'Create save hook');
$source = file_get_contents(__DIR__.'/../app/Services/CustomerContactAddressBookService.php');
checkSync(str_contains($source, '$this->processQueue(min(100, $result[\'queued\']), $contactId)'), 'Assigned save processing hook');
echo "customer_contact_save_sync_test: ok\n";
