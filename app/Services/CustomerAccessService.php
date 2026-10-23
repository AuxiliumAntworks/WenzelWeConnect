<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Core\DatabaseSchema;

final class CustomerAccessService
{
    public static function find(PDO $pdo, int $customerId, string $accessType = 'request'): ?array
    {
        \App\Services\CustomerAccessSchemaService::ensure($pdo);
        $accessType = $accessType === 'order' ? 'order' : 'request';
        $st = $pdo->prepare('SELECT * FROM customer_request_access_tokens WHERE customer_id=:customer_id AND access_type=:access_type LIMIT 1');
        $st->execute([':customer_id'=>$customerId, ':access_type'=>$accessType]);
        $row = $st->fetch();
        if (!$row) { return null; }
        $row['code'] = \App\Services\CustomerAccessCipher::decrypt($pdo, (string)($row['token_cipher'] ?? ''));
        return $row;
    }

    public static function store(PDO $pdo, int $customerId, ?int $userId, ?string $expiresAt = null, string $accessType = 'request', ?int $pickupAddressId = null, ?int $deliveryAddressId = null, ?array $allowedServiceTypes = null, ?array $allowedPackageTypes = null, bool $allowDangerousGoods = true, ?string $defaultStackable = null): array
    {
        \App\Services\CustomerAccessSchemaService::ensure($pdo);
        $accessType = $accessType === 'order' ? 'order' : 'request';
        $defaultStackable=\App\Services\CustomerOrderAccessPolicy::stackable($defaultStackable);
        if ($accessType !== 'order') { $pickupAddressId = null; $deliveryAddressId = null; $allowedServiceTypes=null; $allowedPackageTypes=null; $allowDangerousGoods=true; $defaultStackable=null; }
        $allowedServiceTypesJson=$allowedServiceTypes === null ? null : json_encode(array_values($allowedServiceTypes),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $allowedPackageTypesJson=$allowedPackageTypes === null ? null : json_encode(array_values($allowedPackageTypes),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $code = \App\Services\CustomerAccessCodeService::generate();
        $normalized = \App\Services\CustomerAccessCodeService::normalize($code);
        $hash = hash_hmac('sha256', $normalized, \App\Services\CustomerAccessCipher::key($pdo));
        $cipher = \App\Services\CustomerAccessCipher::encrypt($pdo, $code);
        $expiresAt = trim((string)$expiresAt);
        if ($expiresAt !== '') {
            $timestamp = strtotime($expiresAt);
            $expiresAt = $timestamp ? date('Y-m-d 23:59:59', $timestamp) : null;
        } else { $expiresAt = null; }
        $sql = 'INSERT INTO customer_request_access_tokens (customer_id,token_hash,token_cipher,token_prefix,access_type,pickup_address_id,delivery_address_id,allowed_service_types,allowed_package_types,allow_dangerous_goods,default_stackable,is_active,expires_at,last_used_at,use_count,created_by,updated_by,created_at,updated_at) VALUES (:customer_id,:token_hash,:token_cipher,:token_prefix,:access_type,:pickup_address_id,:delivery_address_id,:allowed_service_types,:allowed_package_types,:allow_dangerous_goods,:default_stackable,1,:expires_at,NULL,0,:created_by,:updated_by,NOW(),NOW()) ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),token_cipher=VALUES(token_cipher),token_prefix=VALUES(token_prefix),pickup_address_id=VALUES(pickup_address_id),delivery_address_id=VALUES(delivery_address_id),allowed_service_types=VALUES(allowed_service_types),allowed_package_types=VALUES(allowed_package_types),allow_dangerous_goods=VALUES(allow_dangerous_goods),default_stackable=VALUES(default_stackable),is_active=1,expires_at=VALUES(expires_at),last_used_at=NULL,use_count=0,updated_by=VALUES(updated_by),updated_at=NOW()';
        $pdo->prepare($sql)->execute([
            ':customer_id'=>$customerId, ':token_hash'=>$hash, ':token_cipher'=>$cipher,
            ':token_prefix'=>substr($code, 0, 8), ':access_type'=>$accessType,
            ':pickup_address_id'=>$pickupAddressId, ':delivery_address_id'=>$deliveryAddressId, ':expires_at'=>$expiresAt,
            ':allowed_service_types'=>$allowedServiceTypesJson, ':allowed_package_types'=>$allowedPackageTypesJson, ':allow_dangerous_goods'=>$allowDangerousGoods?1:0, ':default_stackable'=>$defaultStackable,
            ':created_by'=>$userId ?: null, ':updated_by'=>$userId ?: null,
        ]);
        return \App\Services\CustomerAccessService::find($pdo, $customerId, $accessType) ?? ['code'=>$code];
    }

    public static function contacts(PDO $pdo, int $customerId): array
    {
        if (!DatabaseSchema::tableExists($pdo, 'customer_contacts')) { return []; }
        $cols = DatabaseSchema::columns($pdo, 'customer_contacts');
        $statusSql = isset($cols['status']) ? " AND COALESCE(status,'active')='active'" : '';
        $st = $pdo->prepare("SELECT id,salutation,title,first_name,last_name,position,department,email,phone,mobile,is_primary FROM customer_contacts WHERE customer_id=:customer_id".$statusSql." ORDER BY is_primary DESC,last_name,first_name,id");
        $st->execute([':customer_id'=>$customerId]);
        return $st->fetchAll() ?: [];
    }

    public static function addresses(PDO $pdo, array $customer): array
    {
        $customerId = (int)($customer['customer_id'] ?? $customer['id'] ?? 0);
        if ($customerId < 1) { return []; }

        $addresses = [[
            'id'=>0,
            'address_type'=>'main',
            'label'=>'Hauptadresse',
            'name'=>(string)($customer['name'] ?? ''),
            'street'=>(string)($customer['street'] ?? ''),
            'zip'=>(string)($customer['zip'] ?? ''),
            'city'=>(string)($customer['city'] ?? ''),
            'country_code'=>(string)($customer['country_code'] ?? 'AT'),
            'is_default'=>1,
            'default_delivery_equipment'=>\App\Services\PublicRequestFormatter::equipmentNormalize((string)($customer['default_delivery_equipment'] ?? '')),
            'default_loading_time_from'=>\App\Services\PublicRequestFormatter::quarterTimeNormalize((string)($customer['default_loading_time_from'] ?? '')),
            'default_loading_time_to'=>\App\Services\PublicRequestFormatter::quarterTimeNormalize((string)($customer['default_loading_time_to'] ?? '')),
            'default_loading_schedule_json'=>(string)($customer['default_loading_schedule_json'] ?? ''),
        ]];
        if (!DatabaseSchema::tableExists($pdo, 'customer_addresses')) { return $addresses; }

        $columns = DatabaseSchema::columns($pdo, 'customer_addresses');
        $activeSql = isset($columns['is_active']) ? ' AND COALESCE(is_active,1)=1' : '';
        $defaultColumn = isset($columns['is_default']) ? 'is_default' : '0 AS is_default';
        $equipmentColumn = isset($columns['default_delivery_equipment']) ? 'default_delivery_equipment' : "'' AS default_delivery_equipment";
        $loadingFromColumn = isset($columns['default_loading_time_from']) ? 'default_loading_time_from' : "'' AS default_loading_time_from";
        $loadingToColumn = isset($columns['default_loading_time_to']) ? 'default_loading_time_to' : "'' AS default_loading_time_to";
        $loadingScheduleColumn = isset($columns['default_loading_schedule_json']) ? 'default_loading_schedule_json' : "'' AS default_loading_schedule_json";
        $st = $pdo->prepare('SELECT id,address_type,label,name,street,zip,city,country_code,'.$defaultColumn.','.$equipmentColumn.','.$loadingFromColumn.','.$loadingToColumn.','.$loadingScheduleColumn.' FROM customer_addresses WHERE customer_id=:customer_id'.$activeSql.' ORDER BY is_default DESC,address_type,label,name,city,id');
        $st->execute([':customer_id'=>$customerId]);
        $typeLabels = \App\Services\CustomerAddressService::typeLabels();
        foreach ($st->fetchAll() ?: [] as $row) {
            $type = (string)($row['address_type'] ?? 'other');
            $customLabel = trim((string)($row['label'] ?? ''));
            $row['label'] = (string)($typeLabels[$type] ?? 'Adresse').($customLabel !== '' ? ' · '.$customLabel : '');
            $row['name'] = trim((string)($row['name'] ?? '')) ?: (string)($customer['name'] ?? '');
            $addresses[] = $row;
        }
        return $addresses;
    }

    public static function resolve(PDO $pdo, string $code, bool $markUsed = false): ?array
    {
        \App\Services\CustomerAccessSchemaService::ensure($pdo);
        \App\Services\CustomerAddressSchemaService::ensure($pdo);
        $normalized = \App\Services\CustomerAccessCodeService::normalize($code);
        if (strlen($normalized) !== 19 || !str_starts_with($normalized, 'WZL')) { return null; }
        $hash = hash_hmac('sha256', $normalized, \App\Services\CustomerAccessCipher::key($pdo));
        $st = $pdo->prepare("SELECT t.*,c.name,c.legal_name,c.uid_number,c.street,c.zip,c.city,c.country_code,c.email,c.phone,c.default_delivery_equipment,c.default_loading_time_from,c.default_loading_time_to,c.default_loading_schedule_json,c.status customer_status FROM customer_request_access_tokens t INNER JOIN customers c ON c.id=t.customer_id WHERE t.token_hash=:token_hash AND t.access_type IN ('request','order') AND t.is_active=1 AND (t.expires_at IS NULL OR t.expires_at>=NOW()) AND COALESCE(c.status,'active') NOT IN ('blocked','archived') LIMIT 1");
        $st->execute([':token_hash'=>$hash]);
        $row = $st->fetch();
        if (!$row || !hash_equals((string)$row['token_hash'], $hash)) { return null; }
        if ($markUsed) {
            $pdo->prepare('UPDATE customer_request_access_tokens SET last_used_at=NOW(),use_count=use_count+1,updated_at=NOW() WHERE id=:id')->execute([':id'=>(int)$row['id']]);
        }
        $row['code'] = \App\Services\CustomerAccessCodeService::display($code);
        $row['contacts'] = \App\Services\CustomerAccessService::contacts($pdo, (int)$row['customer_id']);
        $row['addresses'] = \App\Services\CustomerAccessService::addresses($pdo, $row);
        return $row;
    }
}
