<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

/** Loads only the company and primary contact explicitly assigned to the lead. */
final class LeadCalendarContactService
{
    public static function load(PDO $pdo, array $lead): array
    {
        $company = [];
        $contact = [];
        $customerId = (int)($lead['customer_id'] ?? 0);
        if ($customerId > 0) {
            $stmt = $pdo->prepare('SELECT * FROM customers WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$customerId]);
            $company = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        }
        $contactId = (int)($lead['customer_contact_id'] ?? 0);
        if ($company && $contactId > 0) {
            $stmt = $pdo->prepare('SELECT * FROM customer_contacts WHERE id=:id AND customer_id=:customer_id LIMIT 1');
            $stmt->execute([':id'=>$contactId, ':customer_id'=>$customerId]);
            $contact = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        }
        return ['company'=>$company, 'contact'=>$contact];
    }
}
