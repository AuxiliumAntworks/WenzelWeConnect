<?php
declare(strict_types=1);
namespace App\Services;

/** Exact identity lookup; similarity scores and UID history never establish an identity. */
final class ShippingnetAddressIdentityMatcher
{
    private array $identities=[];
    private array $mappings=[];
    private array $customers=[];

    public function __construct(array $snapshot)
    {
        $this->customers=array_column($snapshot['customers'],null,'id');
        foreach ($snapshot['customers'] as $customer) $this->add($customer,null);
        foreach ($snapshot['addresses'] as $address) {
            $customer=$this->customers[$address['customer_id']] ?? null;
            if ($customer) $this->add($customer,$address);
        }
        foreach ($snapshot['mappings'] as $mapping) $this->mappings[$mapping['customer_id'].':'.(int)($mapping['customer_address_id'] ?? 0)][]=$mapping;
    }
    public function find(array $data): array
    {
        $key=self::key(['uid_number'=>$data['_uid'] ?? '', 'name'=>$data['AddressName1'] ?? '', 'street'=>$data['AddressLine1'] ?? '',
            'zip'=>$data['AddressPostalCode'] ?? '', 'city'=>$data['AddressCity'] ?? '', 'country_code'=>$data['AddressCountryID'] ?? '']);
        $matches=$key===null ? [] : ($this->identities[$key] ?? []);
        if (!$matches) return ['match'=>null,'reason'=>''];
        if (count($matches)!==1) return ['match'=>null,'reason'=>'UID, Firmenname und vollständige Adresse passen zu mehreren WeConnect-Adressen. Manuelle Zuordnung erforderlich.'];
        $match=$matches[0];$number=(string)$data['BusinessPartnerNumber'];
        $existing=$this->mappings[$match['customer_id'].':'.(int)$match['customer_address_id']] ?? [];
        $legacy=(string)($this->customers[$match['customer_id']]['external_customer_id'] ?? '');
        if (count($existing)>1 || (!$match['customer_address_id'] && $legacy!=='' && $legacy!==$number)) return $this->conflict();
        if ($existing) {
            $existingNumber=(string)($existing[0]['source_customer_number'] ?? '');
            if ($existingNumber!=='' && $existingNumber!==$number) return $this->conflict();
            $match['id']=$existing[0]['id'];
        }
        return ['match'=>$match,'reason'=>''];
    }
    private function conflict(): array
    {
        return ['match'=>null,'reason'=>'UID, Firmenname und Adresse stimmen überein, aber die vorhandene Shipping.net-Nummernzuordnung widerspricht dem Import. Manuelle Prüfung erforderlich.'];
    }
    private function add(array $customer,?array $address): void
    {
        $values=$address ?? $customer;$values['uid_number']=$customer['uid_number'] ?? '';
        if (trim((string)($customer['legal_name'] ?? ''))!=='') $values['name']=$customer['legal_name'];
        $key=self::key($values);
        if ($key!==null) $this->identities[$key][]=['customer_id'=>(int)$customer['id'],'customer_address_id'=>$address ? (int)$address['id'] : null,'id'=>null];
    }
    private static function key(array $values): ?string
    {
        $parts=[];
        foreach (['uid_number','name','street','zip','city','country_code'] as $field) {
            $value=(string)($values[$field] ?? '');
            $value=$field==='uid_number' ? (string)VatNumberService::normalize($value)['display'] : ShippingnetTextNormalizer::key($value,$field);
            if ($value==='') return null;
            $parts[]=$value;
        }
        return json_encode($parts,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }
}
