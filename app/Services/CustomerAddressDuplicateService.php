<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Support\CountryNormalizer;
use PDO;

final class CustomerAddressDuplicateService
{
    public static function search(PDO $pdo, array $input, int $excludeCustomerId = 0): array
    {
        $wanted = self::address($input);
        if (in_array('', [$wanted['street'], $wanted['zip'], $wanted['city'], $wanted['country']], true)) { return []; }
        $names = self::names($input);
        $matches = [];
        foreach (['customers','customer_addresses'] as $table) {
            if (!DatabaseSchema::tableExists($pdo, $table)) { continue; }
            $cols = DatabaseSchema::columns($pdo, $table);
            $main = $table === 'customers';
            $fields = ['a.id','a.name','a.street','a.zip','a.city','a.country_code'];
            foreach (['legal_name','name_addition','street_addition'] as $optional) {
                $fields[] = isset($cols[$optional]) ? 'a.'.$optional : "'' AS ".$optional;
            }
            $fields[] = $main ? 'a.id AS customer_id' : 'a.customer_id';
            $fields[] = $main ? "'main' AS address_type" : 'a.address_type';
            $fields[] = $main ? 'a.name AS customer_name' : 'c.name AS customer_name';
            $sql = 'SELECT '.implode(',', $fields).' FROM '.$table.' a'.($main ? '' : ' JOIN customers c ON c.id=a.customer_id')
                ." WHERE REPLACE(UPPER(TRIM(a.zip)),' ','')=:zip AND ".($main ? 'a.id' : 'a.customer_id').'<>:exclude ORDER BY a.id';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':zip'=>$wanted['zip'], ':exclude'=>$excludeCustomerId]);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $address = self::address($row);
                if ($address['street'] !== $wanted['street'] || $address['zip'] !== $wanted['zip'] || $address['city'] !== $wanted['city'] || $address['country'] !== $wanted['country']) { continue; }
                if (trim((string)$row['name']) === '') { $row['name'] = $row['customer_name']; }
                $exact = (bool)array_intersect($names, self::names($row))
                    && $address['addition'] === $wanted['addition']
                    && VatComparisonService::compareNormalize((string)($input['name_addition'] ?? '')) === VatComparisonService::compareNormalize((string)$row['name_addition']);
                $matches[] = [
                    'customer_id'=>(int)$row['customer_id'], 'address_id'=>$main ? null : (int)$row['id'],
                    'name'=>(string)$row['name'], 'customer_name'=>(string)$row['customer_name'],
                    'address'=>implode(', ', array_filter([(string)$row['street'], (string)$row['street_addition'], trim($row['zip'].' '.$row['city']), CountryDisplayService::name((string)$row['country_code'])])),
                    'type'=>CustomerAddressService::typeLabels()[(string)$row['address_type']] ?? 'Adresse',
                    'exact'=>$exact,
                    'url'=>'/system/customers/show?id='.(int)$row['customer_id'].($main ? '' : '#customer-tab-addresses'),
                ];
            }
        }
        usort($matches, static fn(array $a, array $b): int => ($b['exact'] <=> $a['exact']) ?: strnatcasecmp($a['name'], $b['name']));
        // Search all candidates before limiting so a warning cannot hide a blocking match.
        return array_slice($matches, 0, 20);
    }

    public static function hasExact(array $matches): bool
    {
        foreach ($matches as $match) { if (!empty($match['exact'])) { return true; } }
        return false;
    }

    private static function names(array $row): array
    {
        return array_values(array_filter(array_unique(array_map([VatComparisonService::class,'compareNormalize'], [(string)($row['name'] ?? ''), (string)($row['legal_name'] ?? '')]))));
    }

    private static function address(array $row): array
    {
        return [
            'street'=>self::streetText((string)($row['street'] ?? '')),
            'addition'=>self::streetText((string)($row['street_addition'] ?? '')),
            'zip'=>str_replace(' ', '', mb_strtoupper(trim((string)($row['zip'] ?? '')), 'UTF-8')),
            'city'=>VatComparisonService::compareNormalize((string)($row['city'] ?? '')),
            'country'=>CountryNormalizer::normalize((string)($row['country_code'] ?? '')),
        ];
    }

    private static function streetText(string $value): string
    {
        // Preserve separators between house/unit numbers: 8/1 must not equal 8-1 or 81.
        $value = preg_replace('/(?<=\d)\s*\/\s*(?=\d)/u', ' SLASH ', $value);
        $value = preg_replace('/(?<=\d)\s*-\s*(?=\d)/u', ' RANGE ', $value);
        return VatComparisonService::compareNormalize($value);
    }
}
