<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class CustomerAddressService
{
    public static function typeLabels(): array {
        return [
            'main' => 'Hauptadresse',
            'project' => 'Projektadresse',
            'billing' => 'Rechnungsadresse',
            'shipping' => 'Versandadresse',
            'loading' => 'Ladestelle',
            'delivery' => 'Zustelladresse',
            'warehouse' => 'Lager',
            'branch' => 'Niederlassung',
            'other' => 'Sonstige Adresse',
        ];
    }

    public static function branches(PDO $pdo, int $customerId): array {
        if ($customerId <= 0 || !DatabaseSchema::tableExists($pdo, 'customer_addresses')) { return []; }
        try {
            $active = self::activeBranchPredicate($pdo);
            $stmt = $pdo->prepare('SELECT id,customer_id,address_type,label,name,street,zip,city,country_code,is_default FROM customer_addresses WHERE customer_id=:customer_id AND address_type="branch"'.$active.' ORDER BY is_default DESC,label,name,city,id');
            $stmt->execute([':customer_id'=>$customerId]);
            return $stmt->fetchAll() ?: [];
        } catch (Throwable $e) {
            error_log('Customer branch addresses load failed: '.$e->getMessage());
            return [];
        }
    }

    public static function isValidBranch(PDO $pdo, int $customerId, int $addressId): bool {
        if ($addressId <= 0) { return true; }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM customer_addresses WHERE id=:id AND customer_id=:customer_id AND address_type="branch"'.self::activeBranchPredicate($pdo));
        $stmt->execute([':id'=>$addressId, ':customer_id'=>$customerId]);
        return (int)$stmt->fetchColumn() > 0;
    }

    /** Selection eligibility only; historical recipient rendering deliberately keeps its stored address. */
    private static function activeBranchPredicate(PDO $pdo): string {
        return DatabaseSchema::hasColumn($pdo, 'customer_addresses', 'is_active')
            ? ' AND COALESCE(is_active,1)=1' : '';
    }

    public static function applyOfferRecipient(PDO $pdo, array $offer): array {
        $addressId = (int)($offer['customer_address_id'] ?? 0);
        $customerId = (int)($offer['customer_id'] ?? 0);
        if ($addressId <= 0 || $customerId <= 0 || !DatabaseSchema::tableExists($pdo, 'customer_addresses')) { return $offer; }
        try {
            $stmt = $pdo->prepare('SELECT id,label,name,street,zip,city,country_code FROM customer_addresses WHERE id=:id AND customer_id=:customer_id AND address_type="branch" LIMIT 1');
            $stmt->execute([':id'=>$addressId, ':customer_id'=>$customerId]);
            $address = $stmt->fetch();
            if (!$address) { return $offer; }
            $offer['main_customer_name'] = (string)($offer['customer_name'] ?? '');
            if (trim((string)($address['name'] ?? '')) !== '') { $offer['customer_name'] = trim((string)$address['name']); }
            $offer['customer_name_addition'] = '';
            $offer['street_addition'] = '';
            foreach (['street','zip','city','country_code'] as $field) {
                $offer[$field] = (string)($address[$field] ?? '');
            }
            $offer['customer_address_label'] = trim((string)($address['label'] ?? ''));
        } catch (Throwable $e) {
            error_log('Offer recipient branch resolution failed: '.$e->getMessage());
        }
        return $offer;
    }
}
