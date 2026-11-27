<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use RuntimeException;

/** Access for the existing, complete lead workflow. No customer-based ownership. */
final class LeadRecordAccess
{
    public function __construct(private readonly PDO $pdo, public readonly int $actor, public readonly int $tenant)
    {
        if ($actor < 1 || $tenant < 1) throw new \InvalidArgumentException('Benutzer- und Mandantenbezug fehlen.');
    }

    /** Explicit actor for service/job calls that do not have a browser workspace. */
    public static function forRecord(PDO $pdo, int $actor, int $leadId): ?self
    {
        if (!LeadTenantMode::enabled()) return null;
        return new self($pdo,$actor,(new LeadTenantOwnership($pdo))->fromLead($leadId));
    }

    /** Keep existing trash/repair workflows; references have their own read policy. */
    public function filter(bool $write = false, bool $includeDeleted = false, string $alias = 'l', string $prefix = 'lead_'): array
    {
        if (!preg_match('/^[a-z][a-z_]*$/D', $alias) || !preg_match('/^[a-z_]+$/D', $prefix)) throw new \InvalidArgumentException('Ungültiger SQL-Bezug.');
        $permission = TenantScopeReadFilter::forUser($this->actor, $this->tenant, 'leads', $prefix, $write ? 3 : 2);
        return ['where'=>$alias.'.tenant_id=:'.$prefix.'tenant'.($includeDeleted ? '' : ' AND '.$alias.'.deleted_at IS NULL').' AND '.$permission['where'],
            'params'=>[':'.$prefix.'tenant'=>$this->tenant]+$permission['params']];
    }

    public function allowed(bool $write = false): bool
    {
        $scope = TenantScopeReadFilter::forUser($this->actor, $this->tenant, 'leads', 'lead_', $write ? 3 : 2);
        $s = $this->pdo->prepare('SELECT '.$scope['where']);
        $s->execute($scope['params']);
        return (bool)$s->fetchColumn();
    }

    public function requireCreate(): void
    {
        $this->requireTransaction();
        if (!$this->allowed(true)) throw new RuntimeException('Kein Schreibrecht für Leads in diesem Mandanten.', 403);
    }

    /** Read current account, role and scope again in the same transaction as the mutation. */
    public function requireRecord(int $id, bool $write = false, bool $includeDeleted = false): array
    {
        if ($write) $this->requireTransaction();
        $filter = $this->filter($write, $includeDeleted);
        $s = $this->pdo->prepare('SELECT l.* FROM leads l WHERE l.id=:lead_id AND '.$filter['where'].($write ? ' FOR UPDATE' : ''));
        $s->execute([':lead_id'=>$id]+$filter['params']);
        $lead = $s->fetch(PDO::FETCH_ASSOC);
        if (!$lead) throw new RuntimeException('Lead nicht gefunden oder kein Zugriff.', 404);
        return $lead;
    }

    /** Direct entry/document requests must resolve through the authorized parent. */
    public function requireChild(string $kind, int $id, int $leadId, bool $write = false): array
    {
        $table = match ($kind) { 'entry'=>'lead_entries', 'document'=>'lead_documents', default=>throw new \InvalidArgumentException('Ungültiger Leadbezug.') };
        $this->requireRecord($leadId, $write);
        $s = $this->pdo->prepare('SELECT * FROM '.$table.' WHERE id=? AND lead_id=?'.($write ? ' FOR UPDATE' : ''));
        $s->execute([$id,$leadId]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: throw new RuntimeException('Leadbezug nicht gefunden.',404);
    }

    /** Null out only protected joins, never the authorized lead itself. */
    public function readableReferences(int $id): array
    {
        $filter = $this->filter(false, true);
        $offer = LeadReadFilter::offerReference($this->actor, $this->tenant);
        $tender = LeadReadFilter::tenderReference($this->actor, $this->tenant);
        $s = $this->pdo->prepare('SELECT '.$offer['sql'].' AS offer_id,'.$tender['sql'].' AS tender_id FROM leads l WHERE l.id=:lead_id AND '.$filter['where']);
        $s->execute([':lead_id'=>$id]+$filter['params']+$offer['params']+$tender['params']);
        return $s->fetch(PDO::FETCH_ASSOC) ?: throw new RuntimeException('Lead nicht gefunden oder kein Zugriff.',404);
    }

    /**
     * Fachbereich Leads (25.11.2026): a newly chosen responsible user needs lead access in this tenant. An unchanged stored
     * responsible user stays allowed so existing leads remain editable. Call inside the write transaction.
     */
    public function requireResponsible(int $userId, ?int $retained = null): void
    {
        if ($userId < 1 || ($retained !== null && $userId === $retained)) return;
        if (!(new self($this->pdo,$userId,$this->tenant))->allowed()) throw new RuntimeException('Der verantwortliche Benutzer hat keinen Zugriff auf Leads in diesem Mandanten.',422);
    }

    /** Shared customer/contact/address identities do not confer a commercial tenant. */
    public function validateReferences(int $customer, int $contact, int $address, int $offer, int $tender, ?array $before = null): void
    {
        $this->requireCreate();
        foreach ([['customers',$customer,0],['customer_contacts',$contact,$customer],['customer_addresses',$address,$customer]] as [$table,$id,$parent]) {
            if ($id < 1 && $table !== 'customers') continue;
            $s = $this->pdo->prepare('SELECT id FROM '.$table.' WHERE id=?'.($table === 'customers' ? '' : ' AND customer_id=?'));
            $s->execute($table === 'customers' ? [$id] : [$id,$parent]);
            if (!$s->fetchColumn()) throw new RuntimeException('Ungültiger Kundenbezug.',422);
        }
        // An unrelated edit retains a protected existing association. New associations
        // require readable records belonging to this tenant and the chosen customer.
        $sameCustomer = $before !== null && (int)$before['customer_id'] === $customer;
        if ($offer > 0 && !($sameCustomer && (int)($before['offer_id'] ?? 0) === $offer)) {
            $scope = OfferReadFilter::forAction($this->actor,$this->tenant,'action.offers.view','lead_offer_');
            $s = $this->pdo->prepare('SELECT o.id FROM offers o WHERE o.id=:id AND o.customer_id=:customer AND o.hidden_at IS NULL AND '.implode(' AND ',$scope['where']));
            $s->execute([':id'=>$offer,':customer'=>$customer]+$scope['params']);
            if (!$s->fetchColumn()) throw new RuntimeException('Angebot nicht verfügbar.',422);
        }
        if ($tender > 0 && !($sameCustomer && (int)($before['tender_id'] ?? 0) === $tender)) {
            $scope = TenantScopeReadFilter::forUser($this->actor,$this->tenant,'tenders','lead_tender_');
            $s = $this->pdo->prepare('SELECT id FROM tenders WHERE id=:id AND tenant_id=:tenant AND customer_id=:customer AND '.$scope['where']);
            $s->execute([':id'=>$tender,':tenant'=>$this->tenant,':customer'=>$customer]+$scope['params']);
            if (!$s->fetchColumn()) throw new RuntimeException('Ausschreibung nicht verfügbar.',422);
        }
    }

    /** Apply this predicate to an existing LEFT JOIN, before search/count/limits. */
    public function offerJoin(): array
    {
        $scope = OfferReadFilter::forAction($this->actor,$this->tenant,'action.offers.view','lead_join_offer_');
        return ['sql'=>' AND o.customer_id=l.customer_id AND o.hidden_at IS NULL AND '.implode(' AND ',$scope['where']),'params'=>$scope['params']];
    }

    /** Preserve the complete existing row shape and only mask unavailable references. */
    public function protect(array $row): array
    {
        $refs = $this->readableReferences((int)$row['id']);
        foreach (['offer','tender'] as $kind) {
            if ($refs[$kind.'_id'] !== null) continue;
            foreach ([$kind.'_id',$kind.'_number',$kind.'_title',$kind.'_status',$kind.'_status_code',$kind.'_submission_deadline',$kind.'_link'] as $key) {
                if (array_key_exists($key,$row)) $row[$key] = null;
            }
            if (!empty($row['metadata_json'])) {
                $metadata = json_decode($row['metadata_json'],true);
                if (is_array($metadata)) {
                    foreach ([$kind.'_id',$kind.'_number',$kind.'_title',$kind.'_link'] as $key) unset($metadata[$key]);
                    $row['metadata_json'] = json_encode($metadata,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
                }
            }
        }
        return $row;
    }

    /** An invisible association must not be removed by an unrelated form save. */
    public function retainProtectedReferences(array $before, int $customer, int $offer, int $tender): array
    {
        if ((int)$before['customer_id'] !== $customer) return [$offer,$tender];
        $refs = $this->readableReferences((int)$before['id']);
        if ($offer === 0 && $refs['offer_id'] === null) $offer = (int)($before['offer_id'] ?? 0);
        if ($tender === 0 && $refs['tender_id'] === null) $tender = (int)($before['tender_id'] ?? 0);
        return [$offer,$tender];
    }

    public function offerOptions(?int $customer = null, int $limit = 100): array
    {
        if ($limit < 1 || $limit > 1000) throw new \InvalidArgumentException('Ungültige Treffergrenze.');
        $scope = OfferReadFilter::forAction($this->actor,$this->tenant,'action.offers.view','lead_option_');
        $sql = 'SELECT o.id,o.customer_id,o.offer_number,o.title FROM offers o WHERE o.hidden_at IS NULL AND '.implode(' AND ',$scope['where']);
        $params = $scope['params'];
        if ($customer !== null) {$sql.=' AND o.customer_id=:customer';$params[':customer']=$customer;}
        $s = $this->pdo->prepare($sql.' ORDER BY o.created_at DESC,o.id DESC LIMIT '.$limit);
        $s->execute($params);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public function tenderOptions(int $customer): array
    {
        $scope = TenantScopeReadFilter::forUser($this->actor,$this->tenant,'tenders','lead_option_');
        $s = $this->pdo->prepare('SELECT id,title,status_code,submission_deadline FROM tenders WHERE customer_id=:customer AND tenant_id=:tenant AND '.$scope['where'].' ORDER BY COALESCE(submission_deadline,created_at) DESC,id DESC LIMIT 100');
        $s->execute([':customer'=>$customer,':tenant'=>$this->tenant]+$scope['params']);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    private function requireTransaction(): void
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Lead-Schreibprüfung benötigt die Schreibtransaktion.');
    }
}
