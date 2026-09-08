<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Audit;

final class CustomerAccessConfigurationService
{
    public static function generate(\PDO $pdo, int $customerId, array $input, ?int $actorId): void
    {
        $check=$pdo->prepare('SELECT id FROM customers WHERE id=:id'); $check->execute([':id'=>$customerId]);
        if(!$check->fetchColumn()){ throw new \RuntimeException('Kunde nicht gefunden.', 404); }
        $accessType=(string)($input['access_type'] ?? 'request') === 'order' ? 'order' : 'request';
        $pickupAddressId=$accessType === 'order' ? self::validatedRequestAccessAddressId($pdo,$customerId,$input['pickup_address_id'] ?? null) : null;
        $deliveryAddressId=$accessType === 'order' ? self::validatedRequestAccessAddressId($pdo,$customerId,$input['delivery_address_id'] ?? null) : null;
        $allowedServiceTypes=$accessType === 'order' ? \App\Services\CustomerOrderAccessPolicy::selected($input['allowed_service_types'] ?? [],\App\Services\PublicRequestFormatter::serviceOptions()) : null;
        $allowedPackageTypes=$accessType === 'order' ? \App\Services\CustomerOrderAccessPolicy::selected($input['allowed_package_types'] ?? [],\App\Services\LoadEquipmentCatalogService::labels($pdo)+['crate'=>'Kiste','bundle'=>'Bund','custom'=>'Sonderformat']) : null;
        if ($accessType === 'order' && (!$allowedServiceTypes || !$allowedPackageTypes)) { throw new \RuntimeException('Bitte mindestens eine Leistung und ein Lademittel freigeben.'); }
        $allowDangerousGoods=$accessType !== 'order' || !empty($input['allow_dangerous_goods']);
        $defaultStackable=$accessType === 'order' ? \App\Services\CustomerOrderAccessPolicy::stackable($input['default_stackable'] ?? null) : null;
        $access=\App\Services\CustomerAccessService::store($pdo,$customerId,$actorId,trim((string)($input['expires_at'] ?? '')),$accessType,$pickupAddressId,$deliveryAddressId,$allowedServiceTypes,$allowedPackageTypes,$allowDangerousGoods,$defaultStackable);
        CustomerPriceListService::configureAccess($pdo, $customerId, $accessType, (string)($input['delivery_input_mode'] ?? 'time_window'), (int)($input['price_list_id'] ?? 0) ?: null);
        Audit::log('customer.request_access.generated',$actorId,'customer',(string)$customerId,['access_type'=>$accessType,'expires_at'=>$access['expires_at'] ?? null,'pickup_address_id'=>$pickupAddressId,'delivery_address_id'=>$deliveryAddressId]);
    }

    public static function update(\PDO $pdo, int $customerId, array $input, ?int $actorId): void
    {
        \App\Services\CustomerAccessSchemaService::ensure($pdo);
        $accessType=(string)($input['access_type'] ?? 'request') === 'order' ? 'order' : 'request';
        $active=!empty($input['is_active'])?1:0;
        $expires=trim((string)($input['expires_at'] ?? ''));
        if($expires!==''){ $ts=strtotime($expires); $expires=$ts?date('Y-m-d 23:59:59',$ts):null; } else { $expires=null; }
        $pickupAddressId=$accessType === 'order' ? self::validatedRequestAccessAddressId($pdo,$customerId,$input['pickup_address_id'] ?? null) : null;
        $deliveryAddressId=$accessType === 'order' ? self::validatedRequestAccessAddressId($pdo,$customerId,$input['delivery_address_id'] ?? null) : null;
        $allowedServiceTypes=$accessType === 'order' ? \App\Services\CustomerOrderAccessPolicy::selected($input['allowed_service_types'] ?? [],\App\Services\PublicRequestFormatter::serviceOptions()) : null;
        $allowedPackageTypes=$accessType === 'order' ? \App\Services\CustomerOrderAccessPolicy::selected($input['allowed_package_types'] ?? [],\App\Services\LoadEquipmentCatalogService::labels($pdo)+['crate'=>'Kiste','bundle'=>'Bund','custom'=>'Sonderformat']) : null;
        if ($accessType === 'order' && (!$allowedServiceTypes || !$allowedPackageTypes)) { throw new \RuntimeException('Bitte mindestens eine Leistung und ein Lademittel freigeben.'); }
        $allowDangerousGoods=$accessType !== 'order' || !empty($input['allow_dangerous_goods']);
        $defaultStackable=$accessType === 'order' ? \App\Services\CustomerOrderAccessPolicy::stackable($input['default_stackable'] ?? null) : null;
        $st=$pdo->prepare('UPDATE customer_request_access_tokens SET is_active=:active,expires_at=:expires_at,pickup_address_id=:pickup_address_id,delivery_address_id=:delivery_address_id,allowed_service_types=:allowed_service_types,allowed_package_types=:allowed_package_types,allow_dangerous_goods=:allow_dangerous_goods,default_stackable=:default_stackable,updated_by=:updated_by,updated_at=NOW() WHERE customer_id=:customer_id AND access_type=:access_type');
        $st->execute([':active'=>$active,':expires_at'=>$expires,':pickup_address_id'=>$pickupAddressId,':delivery_address_id'=>$deliveryAddressId,':allowed_service_types'=>$allowedServiceTypes===null?null:json_encode($allowedServiceTypes,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),':allowed_package_types'=>$allowedPackageTypes===null?null:json_encode($allowedPackageTypes,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),':allow_dangerous_goods'=>$allowDangerousGoods?1:0,':default_stackable'=>$defaultStackable,':updated_by'=>$actorId?:null,':customer_id'=>$customerId,':access_type'=>$accessType]);
        CustomerPriceListService::configureAccess($pdo, $customerId, $accessType, (string)($input['delivery_input_mode'] ?? 'time_window'), (int)($input['price_list_id'] ?? 0) ?: null);
        Audit::log('customer.request_access.updated',$actorId,'customer',(string)$customerId,['access_type'=>$accessType,'is_active'=>$active,'expires_at'=>$expires,'pickup_address_id'=>$pickupAddressId,'delivery_address_id'=>$deliveryAddressId]);
    }

    private static function validatedRequestAccessAddressId(\PDO $pdo, int $customerId, mixed $rawAddressId): int
    {
        $raw = trim((string)$rawAddressId);
        if ($raw === '' || $raw === '-1') { throw new \RuntimeException('Bitte Absender- und Empfängeradresse auswählen.'); }
        $addressId = (int)$raw;
        if ($addressId === 0) { return 0; }
        $statement = $pdo->prepare('SELECT COUNT(*) FROM customer_addresses WHERE id=:id AND customer_id=:customer_id');
        $statement->execute([':id'=>$addressId, ':customer_id'=>$customerId]);
        if ((int)$statement->fetchColumn() < 1) { throw new \RuntimeException('Die gewählte Kundenadresse ist ungültig.'); }
        return $addressId;
    }
}
