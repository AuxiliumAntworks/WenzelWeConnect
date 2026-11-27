<?php
declare(strict_types=1);
namespace App\Services;

/**
 * UID-based identity (user decision 20.11.2026): the same UID is the same company, a different UID a different company.
 * Exactly one WeConnect customer with the Shipping.net UID is assigned automatically: to the main address or branch with
 * the same street/PLZ/country (city ignored, PLZ defines it, e.g. "b.Graz"/"bei Graz"), otherwise as a new branch. Similarity scores never establish an identity.
 */
final class ShippingnetAddressIdentityMatcher
{
    private array $byUid=[];
    private array $addresses=[];
    private array $mappings=[];
    private array $customers=[];
    private array $leading=[];

    public function __construct(array $snapshot)
    {
        $this->customers=array_column($snapshot['customers'],null,'id');
        foreach ($snapshot['customers'] as $customer) {
            $uid=self::uid((string)($customer['uid_number'] ?? ''));
            if ($uid!=='') $this->byUid[$uid][]=(int)$customer['id'];
            $this->addAddress((int)$customer['id'],null,$customer);
        }
        foreach ($snapshot['addresses'] as $address) {
            if (isset($this->customers[$address['customer_id']])) $this->addAddress((int)$address['customer_id'],(int)$address['id'],$address);
        }
        foreach ($snapshot['mappings'] as $mapping) $this->mappings[$mapping['customer_id'].':'.(int)($mapping['customer_address_id'] ?? 0)][]=$mapping;
        foreach ($snapshot['leading_branches'] ?? [] as $addressId) $this->leading[(int)$addressId]=true;
    }

    /** Branch ids (not the main address) of a company at the given address key. */
    public function branchesAt(int $customerId, string $key): array
    {
        return array_values(array_filter($this->addresses[$customerId][$key] ?? [],static fn($id)=>$id!==null));
    }

    /**
     * Branch for a Shipping.net address among a company's branches at that address (user decision 21.11.2026):
     * none → new branch; one → that one; several identical → the oldest, unless one of them is kept by the
     * leading system, then a new branch. @return array{address_id:?int,new:bool}
     */
    public function pickBranch(array $branchIds): array
    {
        $branchIds=array_map('intval',$branchIds);
        if (!$branchIds) return ['address_id'=>null,'new'=>true];
        if (count($branchIds)===1) return ['address_id'=>$branchIds[0],'new'=>false];
        foreach ($branchIds as $id) if (isset($this->leading[$id])) return ['address_id'=>null,'new'=>true];
        return ['address_id'=>min($branchIds),'new'=>false];
    }

    /** Canonical UID for comparison; empty when no UID is given. */
    public static function uid(string $value): string
    {
        return trim($value)==='' ? '' : (string)VatNumberService::normalize($value)['display'];
    }

    /** @return array{match:?array,reason:string,new_branch:bool} */
    public function find(array $data): array
    {
        $none=['match'=>null,'reason'=>'','new_branch'=>false];
        $uid=self::uid((string)($data['_uid'] ?? ''));
        if ($uid==='') return $none;
        $candidates=$this->byUid[$uid] ?? [];
        if (!$candidates) return $none;
        if (count($candidates)>1) return ['match'=>null,'reason'=>'UID '.$uid.' ist bei mehreren WeConnect-Unternehmen hinterlegt. Manuelle Zuordnung erforderlich.','new_branch'=>false];
        $customerId=$candidates[0];
        $key=self::addressKey(['street'=>$data['AddressLine1'] ?? '','zip'=>$data['AddressPostalCode'] ?? '','country_code'=>$data['AddressCountryID'] ?? '']);
        if ($key===null) return ['match'=>null,'reason'=>'Gleiche UID wie ein WeConnect-Unternehmen, aber Straße/PLZ unvollständig. Manuelle Zuordnung erforderlich.','new_branch'=>false];
        $hits=$this->addresses[$customerId][$key] ?? [];
        if (count($hits)>1 && in_array(null,$hits,true)) return ['match'=>null,'reason'=>'Gleiche UID; die Adresse ist Hauptadresse und zugleich Niederlassung dieses WeConnect-Unternehmens. Manuelle Zuordnung erforderlich.','new_branch'=>false];
        $picked=$hits===[null] ? ['address_id'=>null,'new'=>false] : $this->pickBranch($hits);
        if ($picked['new']) return ['match'=>['customer_id'=>$customerId,'customer_address_id'=>null,'id'=>null],'reason'=>'','new_branch'=>true];
        $addressId=$picked['address_id'];
        $existing=$this->mappings[$customerId.':'.(int)$addressId] ?? [];
        $legacy=(string)($this->customers[$customerId]['external_customer_id'] ?? '');
        // Same UID = same company (user decision 20.11.2026): further numbers at an already linked address are added
        // as link only. A single mapping without number is reused; several are not chosen arbitrarily.
        $blank=array_values(array_filter($existing,static fn($m)=>(string)($m['source_customer_number'] ?? '')===''));
        if (count($blank)>1) return $this->conflict();
        $shared=count($blank)<count($existing) || (!$addressId && $legacy!=='');
        return ['match'=>['customer_id'=>$customerId,'customer_address_id'=>$addressId,'id'=>$blank[0]['id'] ?? null,'shared'=>$shared],'reason'=>'','new_branch'=>false];
    }

    private function conflict(): array
    {
        return ['match'=>null,'reason'=>'Gleiche UID und Adresse, aber mehrere Shipping.net-Zuordnungen ohne Kundennummer an dieser Adresse. Manuelle Prüfung erforderlich.','new_branch'=>false];
    }

    private function addAddress(int $customerId,?int $addressId,array $values): void
    {
        $key=self::addressKey($values);
        if ($key!==null) $this->addresses[$customerId][$key][]=$addressId;
    }

    /** Same address = same street, PLZ and country (user decision 20.11.2026); the city spelling is not compared. */
    public static function addressKey(array $values): ?string
    {
        $parts=[];
        foreach (['street','zip','country_code'] as $field) {
            $value=ShippingnetTextNormalizer::key((string)($values[$field] ?? ''),$field);
            if ($value==='') return null;
            $parts[]=$value;
        }
        return json_encode($parts,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }
}
