<?php

namespace App\Services;

use App\Core\Database;

final class PublicRequestVatService
{
    public function check(array $input): array
    {
        $uid = trim((string)($input['uid_number'] ?? $input['uid'] ?? ''));
        $fallbackCountry = trim((string)($input['country_code'] ?? $input['country'] ?? 'AT'));
        if ($uid === '') {
            return ['ok'=>false, 'valid'=>false, 'message'=>'Bitte zuerst eine UID-Nummer eingeben.'];
        }
        $result = customer_vat_registry_check(Database::pdo(), $uid, $fallbackCountry);
        $parts = PublicRequestFormatter::parseViesAddress((string)($result['address'] ?? ''), (string)($result['country_code'] ?? $fallbackCountry));
        $result['form_data'] = [
            'company_name'=>!empty($result['name_available']) ? (string)($result['name'] ?? '') : '',
            'street'=>!empty($result['address_available']) ? (string)$parts['street'] : '',
            'zip'=>!empty($result['address_available']) ? (string)$parts['zip'] : '',
            'city'=>!empty($result['address_available']) ? (string)$parts['city'] : '',
            'country_code'=>(string)($result['country_code'] ?? ($parts['country_code'] ?: strtoupper(substr($fallbackCountry, 0, 2)))),
            'uid_number'=>(string)($result['uid'] ?? ($result['normalized']['display'] ?? $uid)),
            'company_data_available'=>!empty($result['company_data_available']),
        ];
        return $result;
    }
}
