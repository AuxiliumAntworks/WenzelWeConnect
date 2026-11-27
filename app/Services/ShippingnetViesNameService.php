<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Audit;
use PDO;
use Throwable;

/**
 * VIES company name into WeConnect "Kundenname" and "Rechtlicher Name" after a real Shipping.net run
 * (user decision 20.11.2026). Only when unambiguous: VIES reports the UID valid with a name, exactly one
 * WeConnect company carries the UID and its main address (street, PLZ, country; city not compared) equals the VIES address.
 * Differences in upper/lower case only keep the WeConnect spelling. Companies with an active Translogica
 * assignment keep their WeConnect name and are not queried (user decision 20.11.2026). Runs after the import transaction,
 * one short transaction per company; VIES outages never fail the import.
 */
final class ShippingnetViesNameService
{
    public const CHECK_SOURCE='shippingnet';

    private ?\Closure $http;
    private ?\Closure $store;
    /** VIES results per UID within one run (one query per UID). */
    private array $checked=[];

    /** @param ?callable $http VIES transport (tests); @param ?callable $store stores the check (default VatCheckStore) */
    public function __construct(private readonly PDO $pdo, ?callable $http = null, ?callable $store = null)
    {
        $this->http=$http ? \Closure::fromCallable($http) : null;
        $this->store=$store ? \Closure::fromCallable($store) : null;
    }

    /** @return array<int,array{status:string,message:string}> result per customer id */
    public function apply(array $customerIds, int $actor, int $runId): array
    {
        $results=[];
        $customerIds=array_values(array_unique(array_filter(array_map('intval',$customerIds))));
        if (!$customerIds) return $results;
        // Like other external transports: the local test installation never calls the real service.
        if ($this->http===null && \App\Core\Env::get('APP_ENV')==='local') return $results;
        $byUid=[];
        foreach ($this->pdo->query('SELECT id,uid_number FROM customers WHERE uid_number IS NOT NULL AND uid_number<>\'\'')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $uid=ShippingnetAddressIdentityMatcher::uid((string)$row['uid_number']);
            if ($uid!=='') $byUid[$uid][]=(int)$row['id'];
        }
        $translogica=array_flip(array_map('intval',$this->pdo->query("SELECT DISTINCT customer_id FROM customer_external_ids WHERE source='translogica' AND is_active=1 AND customer_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN)));
        $select=$this->pdo->prepare('SELECT id,name,legal_name,street,zip,city,country_code,uid_number FROM customers WHERE id=?');
        foreach ($customerIds as $customerId) {
            if (isset($translogica[$customerId])) { $results[$customerId]=['status'=>'translogica','message'=>'']; continue; }
            $select->execute([$customerId]);$customer=$select->fetch(PDO::FETCH_ASSOC);$select->closeCursor();
            if (!$customer) continue;
            $uid=ShippingnetAddressIdentityMatcher::uid((string)$customer['uid_number']);
            if ($uid==='' || count($byUid[$uid] ?? [])!==1) continue;
            $vies=$this->checked[$uid] ??= $this->check($uid,(string)$customer['country_code']);
            $results[$customerId]=$this->applyOne($customer,$uid,$vies,$actor,$runId);
        }
        return $results;
    }

    private function check(string $uid, string $country): array
    {
        try {
            $result=ViesVatService::check($uid,$country,$this->http);
        } catch (Throwable $e) {
            return ['ok'=>false,'valid'=>false,'message'=>'VIES-Prüfung fehlgeschlagen.'];
        }
        $address=ShippingnetAddressFormatService::text((string)($result['address'] ?? ''),(string)($result['normalized']['country_code'] ?? $country));
        return $result+['address_fields'=>$address['fields'] ?? [],'address_country'=>$address['country_code'] ?? ''];
    }

    private function applyOne(array $customer, string $uid, array $vies, int $actor, int $runId): array
    {
        if (empty($vies['ok'])) return ['status'=>'unavailable','message'=>'VIES nicht erreichbar; Name unverändert.'];
        $this->storeCheck((int)$customer['id'],$uid,$vies,$runId);
        $name=trim(preg_replace('/\s+/u',' ',(string)($vies['name'] ?? '')) ?? '');
        if (empty($vies['valid']) || $name==='' || $name==='---') return ['status'=>'skipped','message'=>''];
        if (!self::sameAddress($customer,$vies)) return ['status'=>'skipped','message'=>''];
        $changes=[];
        foreach (['name','legal_name'] as $field) {
            $current=trim((string)($customer[$field] ?? ''));
            if (mb_strtolower(preg_replace('/\s+/u',' ',$current) ?? '','UTF-8')!==mb_strtolower($name,'UTF-8')) $changes[$field]=$name;
        }
        if (!$changes) return ['status'=>'unchanged','message'=>''];
        $this->pdo->beginTransaction();
        try {
            $lock=$this->pdo->prepare('SELECT id,name,legal_name,street,zip,city,country_code,uid_number FROM customers WHERE id=?'.($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql' ? ' FOR UPDATE' : ''));
            $lock->execute([(int)$customer['id']]);$fresh=$lock->fetch(PDO::FETCH_ASSOC);$lock->closeCursor();
            if (!$fresh || $fresh!=$customer) { $this->pdo->rollBack(); return ['status'=>'skipped','message'=>'Unternehmen wurde zwischenzeitlich geändert; VIES-Name nicht übernommen.']; }
            $set=implode(',',array_map(static fn($f)=>$f.'=?',array_keys($changes)));
            $this->pdo->prepare('UPDATE customers SET '.$set.',updated_by=?,updated_at=? WHERE id=?')->execute([...array_values($changes),$actor ?: null,date('Y-m-d H:i:s'),(int)$customer['id']]);
            Audit::log('shippingnet.vies_name_adopted',$actor ?: null,'customer',(string)$customer['id'],['before'=>array_intersect_key($customer,$changes),'after'=>$changes,'run_id'=>$runId,'uid'=>$uid]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            return ['status'=>'failed','message'=>'VIES-Name konnte nicht gespeichert werden.'];
        }
        $before=trim((string)($customer['legal_name'] ?: $customer['name']));
        return ['status'=>'adopted','message'=>'VIES-Unternehmensname übernommen: „'.$before.'“ → „'.$name.'“.'];
    }

    private static function sameAddress(array $customer, array $vies): bool
    {
        $fields=$vies['address_fields'] ?? [];
        foreach (['street','zip'] as $field) {
            $a=ShippingnetTextNormalizer::key((string)($customer[$field] ?? ''),$field);$b=ShippingnetTextNormalizer::key((string)($fields[$field] ?? ''),$field);
            if ($a==='' || $a!==$b) return false;
        }
        $country=(string)($fields['country_code'] ?? $vies['address_country'] ?? '');
        return $country==='' || ShippingnetTextNormalizer::key($country,'country_code')===ShippingnetTextNormalizer::key((string)$customer['country_code'],'country_code');
    }

    private function storeCheck(int $customerId, string $uid, array $vies, int $runId): void
    {
        try {
            $store=$this->store ?? static fn(PDO $pdo,int $customerId,string $uid,array $vies,int $runId)=>VatCheckStore::store(null,$pdo,$customerId,$uid,$vies,[],self::CHECK_SOURCE,$runId,0);
            $store($this->pdo,$customerId,$uid,$vies,$runId);
        } catch (Throwable $e) {
            error_log('Shipping.net VIES check not stored: '.$e->getMessage());
        }
    }
}
