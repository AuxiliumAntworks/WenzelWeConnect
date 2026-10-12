<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\CustomerPaymentTermsService;
use PDO;
use RuntimeException;

/** Payment-only access to the canonical customer relation; never copies other private fields. */
final class TenantCustomerPaymentTerms
{
    public const LOCK = 'weconnect.customer.payment.rollout';
    public function __construct(private readonly PDO $pdo) {}

    public function enabled(): bool
    {
        // Deliberately uncached: activation can occur between requests on a persistent connection.
        return DatabaseSchema::tableExists($this->pdo,'tenant_customer_payment_rollout')
            && (int)$this->pdo->query('SELECT enabled FROM tenant_customer_payment_rollout WHERE id=1')->fetchColumn()===1;
    }

    public function legacyTenant(): int
    {
        $id=(int)$this->pdo->query("SELECT id FROM app_tenants WHERE code='wenzel'")->fetchColumn();
        if ($id<1) throw new RuntimeException('Wenzel-Mandant fehlt.');
        return $id;
    }

    /** Serializes only customer-form requests and the bounded activation, not the application. */
    public function locked(callable $operation): mixed
    {
        $q=$this->pdo->prepare('SELECT GET_LOCK(?,10)'); $q->execute([self::LOCK]);
        if ((int)$q->fetchColumn()!==1) throw new RuntimeException('Zahlungsbedingungen werden gerade gespeichert. Bitte erneut versuchen.',409);
        try { return $operation(); }
        finally { $this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([self::LOCK]); }
    }

    public function read(int $tenant,int $customer): array
    {
        if ($tenant<1 || $customer<0) throw new RuntimeException('Ungültiger Zahlungsbedingungsbezug.',404);
        $q=$this->pdo->prepare('SELECT r.payment_terms_days,r.invoice_cycle,r.revision,d.days,d.discount_percent FROM customer_tenant_relations r LEFT JOIN customer_tenant_discount_tiers d ON d.tenant_id=r.tenant_id AND d.customer_id=r.customer_id WHERE r.tenant_id=? AND r.customer_id=? ORDER BY d.sort_order');
        $q->execute([$tenant,$customer]); $rows=$q->fetchAll(PDO::FETCH_ASSOC); $row=$rows[0]??null;
        return ['payment_terms_days'=>$row && $row['payment_terms_days']!==null?(int)$row['payment_terms_days']:null,
            'invoice_cycle'=>(string)($row['invoice_cycle']??''),
            'tiers'=>array_values(array_map(static fn(array $r):array=>['days'=>(int)$r['days'],'discount_percent'=>(float)$r['discount_percent']],array_filter($rows,static fn(array $r):bool=>$r['days']!==null))),
            'revision'=>(int)($row['revision']??0),'exists'=>(bool)$row];
    }

    public static function version(array $profile): string
    {
        return hash('sha256',json_encode($profile,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION));
    }

    /** Called before any other writes/file effects in the customer's transaction. */
    public function checkWrite(array $context,int $customer): void
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Payment writes require transaction.');
        if (!empty($context['expired'])) throw new RuntimeException('Der Formularbezug ist abgelaufen. Ihre Eingaben bleiben zur Prüfung erhalten.',409);
        if (!$this->enabled()) throw new RuntimeException('Zahlungsbedingungen sind nicht aktiviert.',409);
        (new CustomerPaymentAuthority($this->pdo))->require($context['actor'],$context['tenant'],true,true);
        if ($customer>0) {
            $q=$this->pdo->prepare('SELECT id FROM customers WHERE id=? FOR UPDATE'); $q->execute([$customer]);
            if (!$q->fetchColumn()) throw new RuntimeException('Kunde nicht gefunden.',404);
            $q=$this->pdo->prepare('SELECT revision FROM customer_tenant_relations WHERE tenant_id=? AND customer_id=? FOR UPDATE');
            $q->execute([$context['tenant'],$customer]); $q->fetchColumn();
        }
        $current=$this->read($context['tenant'],$customer);
        if (!empty($context['legacy'])) {
            if ($context['tenant']!==$this->legacyTenant() || $current['revision']!==0) throw new RuntimeException('Zahlungsbedingungen wurden inzwischen geändert. Ihre Eingaben bleiben zur Prüfung erhalten.',409);
        } elseif (!hash_equals(self::version($current),(string)($context['expected']??''))) {
            throw new RuntimeException('Zahlungsbedingungen wurden inzwischen geändert. Ihre Eingaben bleiben zur Prüfung erhalten.',409);
        }
    }

    public function save(array $context,int $customer,?int $net,string $cycle,array $tiers): void
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Transaction required.');
        $this->checkWrite($context,$customer);
        if ($net!==null && ($net<0 || $net>3650)) throw new RuntimeException('Zahlungsziel muss zwischen 0 und 3650 Tagen liegen.');
        if (mb_strlen($cycle)>120) throw new RuntimeException('Fakturenlauf darf höchstens 120 Zeichen enthalten.');
        $tiers=CustomerPaymentTermsService::tiersFromInput(array_column($tiers,'days'),array_column($tiers,'discount_percent'),$net);
        $before=$this->read($context['tenant'],$customer);
        if ($before['exists'] && $before['payment_terms_days']===$net && $before['invoice_cycle']===$cycle && $before['tiers']===$tiers) return;
        if ($before['exists']) {
            $q=$this->pdo->prepare('UPDATE customer_tenant_relations SET payment_terms_days=?,invoice_cycle=?,revision=revision+1,updated_by=?,updated_at=NOW() WHERE tenant_id=? AND customer_id=?');
            $q->execute([$net,$cycle,$context['actor'],$context['tenant'],$customer]);
        } else {
            $q=$this->pdo->prepare('INSERT INTO customer_tenant_relations(tenant_id,customer_id,payment_terms_days,invoice_cycle,revision,created_by,updated_by) VALUES(?,?,?,?,1,?,?)');
            $q->execute([$context['tenant'],$customer,$net,$cycle,$context['actor'],$context['actor']]);
        }
        $this->replaceTiers($context['tenant'],$customer,$tiers);
        $q=$this->pdo->prepare('INSERT INTO customer_tenant_audit(tenant_id,customer_id,actor_id,before_values,after_values) VALUES(?,?,?,?,?)');
        $q->execute([$context['tenant'],$customer,$context['actor'],json_encode(['payment_terms'=>$before],JSON_THROW_ON_ERROR),json_encode(['payment_terms'=>$this->read($context['tenant'],$customer)],JSON_THROW_ON_ERROR)]);
    }

    public function replaceTiers(int $tenant,int $customer,array $tiers): void
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Transaction required.');
        $this->pdo->prepare('DELETE FROM customer_tenant_discount_tiers WHERE tenant_id=? AND customer_id=?')->execute([$tenant,$customer]);
        $q=$this->pdo->prepare('INSERT INTO customer_tenant_discount_tiers(tenant_id,customer_id,sort_order,days,discount_percent) VALUES(?,?,?,?,?)');
        foreach ($tiers as $i=>$tier) $q->execute([$tenant,$customer,($i+1)*10,$tier['days'],number_format((float)$tier['discount_percent'],2,'.','')]);
    }
}
