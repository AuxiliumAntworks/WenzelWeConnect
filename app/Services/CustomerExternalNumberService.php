<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class CustomerExternalNumberService
{
    public static function shippingnet(PDO $pdo, int $customerId, ?int $customerAddressId): array {
        $empty = ['id'=>0,'source_customer_number'=>'','external_address_id'=>'','is_active'=>0];
        if ($customerId <= 0 || !DatabaseSchema::tableExists($pdo, 'customer_external_ids')) { return $empty; }
        try {
            $row = CustomerExternalMappingService::addressMapping($pdo, 'shippingnet', $customerId, $customerAddressId);
            return $row ? array_merge($empty, $row) : $empty;
        } catch (Throwable $e) {
            error_log('Shipping.net address numbers load failed: '.$e->getMessage());
            return $empty;
        }
    }

    public static function saveShippingnet(PDO $pdo, int $customerId, ?int $customerAddressId, string $customerNumber, string $addressNumber, string $customerName, int $userId): void {
        $customerNumber = trim($customerNumber);
        $addressNumber = trim($addressNumber);
        if ($customerNumber === '' && $addressNumber === '') {
            CustomerExternalMappingService::clearAddressMapping($pdo, 'shippingnet', $customerId, $customerAddressId, $userId);
            return;
        }
        CustomerExternalMappingService::saveMapping($pdo, 'shippingnet', $addressNumber, $customerId, $customerAddressId, $customerNumber, $customerName, $userId, false);
    }

    public static function translogica(PDO $pdo, int $customerId, ?int $customerAddressId): array {
        $empty = ['id'=>0,'source_customer_number'=>'','external_address_id'=>'','is_active'=>0];
        if ($customerId <= 0 || !DatabaseSchema::tableExists($pdo, 'customer_external_ids')) { return $empty; }
        try {
            $row = CustomerExternalMappingService::addressMapping($pdo, 'translogica', $customerId, $customerAddressId);
            return $row ? array_merge($empty, $row) : $empty;
        } catch (Throwable $e) {
            error_log('Translogica address numbers load failed: '.$e->getMessage());
            return $empty;
        }
    }

    public static function saveTranslogica(PDO $pdo, int $customerId, ?int $customerAddressId, string $customerNumber, string $addressNumber, string $customerName, int $userId, bool $replaceAddressMapping = false): void {
        $customerNumber = trim($customerNumber);
        $addressNumber = trim($addressNumber);
        if ($customerNumber === '' && $addressNumber === '') {
            CustomerExternalMappingService::clearAddressMapping($pdo, 'translogica', $customerId, $customerAddressId, $userId);
            return;
        }
        CustomerExternalMappingService::saveMapping($pdo, 'translogica', $addressNumber, $customerId, $customerAddressId, $customerNumber, $customerName, $userId, false, $replaceAddressMapping);
    }
}
