<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use PDO;
use RuntimeException;

/** Repeatable, atomic Wenzel adoption. No existing customer/global values are written. */
final class CustomerPaymentRollout
{
    public function __construct(private readonly PDO $pdo) {}

    public function adopt(int $actor,bool $activate=false): array
    {
        $store=new TenantCustomerPaymentTerms($this->pdo);
        return $store->locked(function() use($store,$actor,$activate):array {
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
            $this->pdo->beginTransaction();
            try {
                if (!SysadminAccess::allows($this->pdo,$actor,true)) throw new RuntimeException('Aktiver globaler Sysadmin erforderlich.',403);
                $enabled=$this->pdo->query('SELECT enabled FROM tenant_customer_payment_rollout WHERE id=1 FOR UPDATE')->fetchColumn();
                if ($enabled===false) throw new RuntimeException('Aktivierungsstand fehlt. Migration 396 prüfen.');
                $enabled=(int)$enabled;
                if ($enabled===1) { $this->pdo->commit(); return ['enabled'=>true,'unchanged'=>true]; }
                $tenant=$store->legacyTenant(); $count=0;
                $customers=$this->pdo->query('SELECT id,payment_terms_days,invoice_cycle FROM customers ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);
                foreach ($customers as $customer) {
                    $id=(int)$customer['id']; $before=$store->read($tenant,$id);
                    $q=$this->pdo->prepare('SELECT adopted_hash FROM tenant_customer_payment_adoption WHERE tenant_id=? AND customer_id=? FOR UPDATE');
                    $q->execute([$tenant,$id]); $adopted=$q->fetchColumn();
                    if ($before['exists'] && (!$adopted || !hash_equals($adopted,TenantCustomerPaymentTerms::version($before)))) throw new RuntimeException('Bereits bearbeitetes Zahlungsprofil bei Kunde '.$id.'. Keine automatische Übernahme.');
                    $q=$this->pdo->prepare('SELECT days,discount_percent FROM customer_payment_discount_tiers WHERE customer_id=? ORDER BY sort_order,days,id FOR UPDATE');
                    $q->execute([$id]); $tiers=$q->fetchAll(PDO::FETCH_ASSOC);
                    $q=$this->pdo->prepare('INSERT INTO customer_tenant_relations(tenant_id,customer_id,payment_terms_days,invoice_cycle) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE payment_terms_days=VALUES(payment_terms_days),invoice_cycle=VALUES(invoice_cycle)');
                    $q->execute([$tenant,$id,$customer['payment_terms_days'],$customer['invoice_cycle']]);
                    $store->replaceTiers($tenant,$id,$tiers);
                    $q=$this->pdo->prepare('INSERT INTO tenant_customer_payment_adoption(customer_id,tenant_id,adopted_hash) VALUES(?,?,?) ON DUPLICATE KEY UPDATE adopted_hash=VALUES(adopted_hash),adopted_at=NOW(6)');
                    $q->execute([$id,$tenant,TenantCustomerPaymentTerms::version($store->read($tenant,$id))]); $count++;
                }
                if ($activate) $this->pdo->prepare('UPDATE tenant_customer_payment_rollout SET enabled=1,activated_by=?,activated_at=NOW(6) WHERE id=1 AND enabled=0')->execute([$actor]);
                $this->pdo->commit();
                return ['enabled'=>$activate,'adopted'=>$count,'tenant'=>$tenant];
            } catch (\Throwable $e) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $e; }
        });
    }
}
