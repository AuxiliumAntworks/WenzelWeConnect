<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\AddressMapService;
use App\Services\AddressMapSnapshotService;
use DomainException;
use LogicException;
use PDO;
use Throwable;

/** Internal read preparation. No route, rollout switch, grant, rendering or external request. */
final class TenantAddressMapReader
{
    public function __construct(private readonly PDO $pdo, private readonly string $projectRoot) {}

    /** Metadata only; retain the complete existing list and its stable ordering. */
    public function forCustomer(int $actor, int $tenant, int $customer): array
    {
        return $this->snapshot($actor, $tenant, 'action.address_map.use', function() use ($tenant, $customer): array {
            $this->customer($customer);
            $q = $this->pdo->prepare('SELECT id,customer_id,title,created_at FROM customer_address_maps
                WHERE tenant_id=? AND customer_id=? ORDER BY created_at DESC,id DESC');
            $q->execute([$tenant, $customer]);
            return $q->fetchAll(PDO::FETCH_ASSOC);
        });
    }

    /** Same editable content as the existing tool; image_name is never part of the response. */
    public function find(int $actor, int $tenant, int $id): array
    {
        return $this->snapshot($actor, $tenant, 'action.address_map.use', function() use ($tenant, $id): array {
            $map = $this->map($tenant, $id);
            unset($map['image_name']);
            return $map;
        });
    }

    /** Capture stored bytes with their owning row; PDF layout/letterhead is a separate caller concern. */
    public function export(int $actor, int $tenant, int $id, string $title, array $rows, int $customer = 0): array
    {
        return $this->snapshot($actor, $tenant, 'action.address_map.pdf',
            fn():array=>$this->exportData($tenant,$id,$title,$rows,$customer));
    }

    public function exportForPdf(int $actor,int $tenant,int $id,string $title,array $rows,int $customer=0): array
    {
        return $this->snapshot($actor,$tenant,'action.address_map.pdf',function()use($tenant,$id,$title,$rows,$customer):array{
            return $this->exportData($tenant,$id,$title,$rows,$customer)
                + ['pdf'=>(new TenantAddressMapPdfContext($this->pdo))->capture($tenant)];
        });
    }

    private function exportData(int $tenant,int $id,string $title,array $rows,int $customer): array
    {
            if ($id > 0) {
                $map = $this->map($tenant, $id, true);
                $name = (string)$map['image_name'];
                $bytes = (new TenantAddressMapFiles($this->projectRoot))->read($tenant, $name);
                unset($map['image_name']);
                return ['map'=>$map, 'image'=>$bytes];
            }
            // As before, unsaved lists may be exported without a customer; only an explicitly
            // selected shared customer supplies a name. The tenant action/data gates still apply.
            $map = ['title'=>mb_substr(trim($title),0,180) ?: 'Adresskarte',
                'rows'=>AddressMapSnapshotService::normalize($rows), 'customer_name'=>''];
            if ($customer > 0) {
                $map['customer_id'] = $customer;
                $map['customer_name'] = $this->customer($customer)['name'];
            }
            return ['map'=>$map, 'image'=>null];
    }

    public function customerRows(int $actor, int $tenant, int $customer): array
    {
        return $this->snapshot($actor, $tenant, 'action.address_map.use', function() use ($customer): array {
            // Customer identities and addresses are shared; access belongs to the selected tenant.
            return (new AddressMapService())->customer($this->pdo, $customer);
        });
    }

    private function customer(int $id): array
    {
        $q = $this->pdo->prepare('SELECT id,name FROM customers WHERE id=?');
        $q->execute([$id]);
        return $q->fetch(PDO::FETCH_ASSOC) ?: throw new DomainException('Bitte einen vorhandenen Kunden auswählen.');
    }

    private function map(int $tenant, int $id, bool $captureFile = false): array
    {
        $q = $this->pdo->prepare('SELECT m.*,c.name customer_name FROM customer_address_maps m
            JOIN customers c ON c.id=m.customer_id WHERE m.id=? AND m.tenant_id=?'.($captureFile?' LOCK IN SHARE MODE':''));
        $q->execute([$id, $tenant]);
        $map = $q->fetch(PDO::FETCH_ASSOC);
        if (!$map) throw new DomainException('Gespeicherte Karte nicht gefunden.');
        // Bind later edits to the exact stored content, not to a second-resolution timestamp.
        $map['version'] = self::version($map);
        try { $stored = json_decode($map['rows_json'], true, 32, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { throw new DomainException('Ungültige gespeicherte Kartendaten.', 0, $e); }
        if (!is_array($stored)) throw new DomainException('Ungültige gespeicherte Kartendaten.');
        $map['rows'] = $stored['rows'] ?? $stored;
        if (!is_array($map['rows'])) throw new DomainException('Ungültige gespeicherte Kartendaten.');
        $map['source'] = $stored['source'] ?? AddressMapSnapshotService::sourceTable($map['rows']);
        unset($map['rows_json']);
        return $map;
    }

    public static function version(array $stored): string
    {
        ksort($stored);
        foreach($stored as &$value)if($value!==null)$value=(string)$value;
        unset($value);
        return hash('sha256',json_encode($stored,JSON_THROW_ON_ERROR));
    }

    private function snapshot(int $actor, int $tenant, string $action, callable $read): array
    {
        if (!OfferReadMode::enabled() || !TenantWorkspace::enabled()) {
            throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        }
        if ($this->pdo->inTransaction()) throw new LogicException('Kartenlesen benötigt eine eigene Transaktion.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->pdo->exec('SET TRANSACTION READ ONLY');
        $this->pdo->beginTransaction();
        try {
            (new TenantAddressMapAccess($this->pdo))->require($actor, $tenant, $action);
            $columns = DatabaseSchema::columns($this->pdo, 'customer_address_maps');
            foreach (['id','tenant_id','customer_id','title','rows_json','image_name','created_by','created_at'] as $column) {
                if (!isset($columns[$column])) throw new DomainException('Mandantenbindung der Karten ist noch nicht vorbereitet.');
            }
            $result = $read();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }
}
