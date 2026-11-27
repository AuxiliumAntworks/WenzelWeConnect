<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use Throwable;

/**
 * Kundenbetreuer eines Kunden über alle Mandanten (Nutzerauftrag 25.11.2026).
 * Entscheidungen: alle Benutzer mit Zugriff auf die Kundenseite sehen alle Mandanten;
 * nur Mandanten mit hinterlegtem Kundenbetreuer; gleiche Ausgabe in jedem Arbeitsmandanten.
 * Quelle ist customer_tenant_relations.default_sales_contact_id (für Wenzel deckungsgleich mit customers).
 */
final class CustomerTenantSalesContactsService
{
    /** @return list<array{tenant_id:int,tenant_name:string,name:string,contact:string}> */
    public static function forCustomer(PDO $pdo, int $customerId): array
    {
        if ($customerId <= 0
            || !DatabaseSchema::cachedTableExists($pdo, 'customer_tenant_relations')
            || !DatabaseSchema::cachedTableExists($pdo, 'app_tenants')
            || !DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) {
            return [];
        }
        try {
            $stmt = $pdo->prepare('SELECT t.id tenant_id, t.name tenant_name, w.id contact_id, w.name, w.email, w.phone, w.mobile'
                .' FROM customer_tenant_relations r'
                .' JOIN app_tenants t ON t.id=r.tenant_id'
                .' JOIN wenzel_contacts w ON w.id=r.default_sales_contact_id'
                .' WHERE r.customer_id=:customer_id AND r.default_sales_contact_id IS NOT NULL'
                .' ORDER BY t.id');
            $stmt->execute([':customer_id' => $customerId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('Customer tenant sales contacts failed: '.$e->getMessage());
            return [];
        }
        $result = [];
        foreach ($rows as $row) {
            $name = trim((string)($row['name'] ?? ''));
            $result[] = [
                'tenant_id' => (int)$row['tenant_id'],
                'tenant_name' => trim((string)($row['tenant_name'] ?? '')) ?: ('Mandant '.(int)$row['tenant_id']),
                'name' => $name !== '' ? $name : ('Kontakt #'.(int)$row['contact_id']),
                'contact' => trim((string)(($row['email'] ?? '') ?: (($row['phone'] ?? '') ?: ($row['mobile'] ?? '')))),
            ];
        }
        return $result;
    }
}
