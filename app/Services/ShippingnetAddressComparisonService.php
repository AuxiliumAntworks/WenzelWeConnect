<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use RuntimeException;

final class ShippingnetAddressComparisonService
{
    public const FIELDS=['shippingnet_number'=>'Shipping.net-Kundennummer','name'=>'Firma / Adressname','street'=>'Straße','zip'=>'PLZ','city'=>'Ort','country_code'=>'Land','uid_number'=>'UID (Unternehmen)'];
    public function __construct(private readonly PDO $pdo) {}

    public function prepare(array $rows): array
    {
        $customerIds=[];$addressIds=[];
        foreach ($rows as $row) {
            $customerIds[]=$row['customer_id'] ?: ($row['suggestions'][0]['customer_id'] ?? 0);
            if ($row['customer_address_id']) $addressIds[]=$row['customer_address_id'];
        }
        $repo=new ShippingnetAddressRepository($this->pdo);
        $customers=$repo->comparisonCustomers($customerIds);$addresses=$repo->comparisonAddresses($addressIds);
        foreach ($rows as &$row) {
            $id=(int)($row['customer_id'] ?: ($row['suggestions'][0]['customer_id'] ?? 0));
            $addressId=(int)($row['customer_address_id'] ?? 0);
            $customer=$customers[$id] ?? null;$address=$addresses[$addressId] ?? null;
            $row['comparison_source']=self::source($row['data']);
            $row['comparison_target']=$customer && (!$addressId || ($address && (int)$address['customer_id']===$id)) ? self::target($customer,$address) : null;
            $row['comparison_suggestion']=!$row['customer_id'] && $id>0;
        }
        unset($row);return $rows;
    }
    public function customer(int $id): array
    {
        $repo=new ShippingnetAddressRepository($this->pdo);$customer=$repo->comparisonCustomers([$id])[$id] ?? null;
        if (!$customer) throw new RuntimeException('Unternehmen nicht gefunden.');
        return ['customer'=>self::target($customer),'addresses'=>array_map(static fn($address)=>self::target($customer,$address),$repo->addresses($id))];
    }
    public static function source(array $data): array
    {
        $values=[];
        foreach (['shippingnet_number'=>'BusinessPartnerNumber','name'=>'AddressName1','street'=>'AddressLine1','zip'=>'AddressPostalCode','city'=>'AddressCity','country_code'=>'AddressCountryID','uid_number'=>'_uid'] as $key=>$column) $values[$key]=(string)($data[$column] ?? '');
        return $values;
    }
    public static function target(array $customer,?array $address=null): array
    {
        $fields=[];
        foreach (self::FIELDS as $key=>$label) $fields[$key]=(string)($key==='uid_number' ? ($customer[$key] ?? '') : (($address ?? $customer)[$key] ?? ''));
        $numbers=$customer['shippingnet_numbers'][(int)($address['id'] ?? 0)] ?? ($address ? [] : [(string)($customer['external_customer_id'] ?? '')]);
        $fields['shippingnet_number']=implode(' · ',array_unique(array_filter($numbers,static fn($number)=>$number!=='')));
        return ['customer_id'=>(int)$customer['id'],'customer_name'=>(string)$customer['name'],'number'=>(string)($customer['main_customer_number'] ?? ''),
            'address_id'=>(int)($address['id'] ?? 0),'label'=>$address ? ((string)($address['label'] ?? '') ?: 'Niederlassung #'.$address['id']) : 'Hauptadresse','fields'=>$fields,
            'vat_check'=>self::vatCheck($customer['latest_vat_check'] ?? null)];
    }
    private static function vatCheck(?array $check): ?array
    {
        if (!$check) return null;
        $result=['status'=>empty($check['check_ok']) ? 'failed' : (empty($check['is_valid']) ? 'invalid' : 'valid'),
            'uid'=>(string)(($check['uid_checked'] ?? '') ?: ($check['uid_input'] ?? ''))];
        foreach (['checked_at','message','vies_name','vies_address','system_name','system_address','comparison_summary'] as $key) $result[$key]=(string)($check[$key] ?? '');
        foreach (['name','address'] as $field) {
            $score=$check[$field.'_match_score'] ?? null;
            $available=$result['status']==='valid' && in_array($check[$field.'_match_status'] ?? '',['ok','warning','critical'],true);
            $result[$field.'_score']=$available && is_numeric($score) && $score>=0 && $score<=100 ? (int)$score : null;
        }
        return $result;
    }
    public static function differs(string $source,string $target): bool
    {
        return mb_strtolower(preg_replace('/\s+/u',' ',trim($source)),'UTF-8')!==mb_strtolower(preg_replace('/\s+/u',' ',trim($target)),'UTF-8');
    }
}
