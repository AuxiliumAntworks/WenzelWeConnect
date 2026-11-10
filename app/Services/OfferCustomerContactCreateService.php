<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use InvalidArgumentException;

final class OfferCustomerContactCreateService
{
    public function customer(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT id,name FROM customers WHERE id=:id');
        $stmt->execute([':id'=>$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function save(PDO $pdo, int $customerId, array $input, int $actorId): int
    {
        if (!$this->customer($pdo, $customerId)) { throw new InvalidArgumentException('Das Unternehmen wurde nicht gefunden.'); }
        // Own tenant check of the service (decision W3), independent of the route boundary.
        \App\Tenancy\LegacyOfferTenantGate::requireCustomerContact($customerId);
        $data = [];
        foreach (['salutation','title','first_name','last_name','position','department','email','phone','mobile'] as $field) {
            $data[':'.$field] = is_scalar($input[$field] ?? '') ? trim((string)($input[$field] ?? '')) : '';
        }
        $data[':salutation'] = strtolower($data[':salutation']);
        if (!in_array($data[':salutation'], ['frau', 'herr', 'divers'], true)) {
            throw new InvalidArgumentException('Bitte eine Anrede auswählen.');
        }
        if ($data[':last_name'] === '') { throw new InvalidArgumentException('Bitte einen Nachnamen eingeben.'); }
        if ($data[':email'] !== '' && !filter_var($data[':email'], FILTER_VALIDATE_EMAIL)) { throw new InvalidArgumentException('Bitte eine gültige E-Mail-Adresse eingeben.'); }
        $hasAddress = \App\Core\DatabaseSchema::hasColumn($pdo, 'customer_contacts', 'customer_address_id');
        $addressId = $hasAddress ? (int)($input['customer_address_id'] ?? 0) : 0;
        if ($addressId > 0 && !CustomerAddressService::isValidBranch($pdo, $customerId, $addressId)) {
            throw new InvalidArgumentException('Die Niederlassung gehört nicht zum Unternehmen.');
        }
        $data += [':customer_id'=>$customerId, ':is_primary'=>!empty($input['is_primary']) ? 1 : 0, ':is_offer_contact'=>1, ':created_by'=>$actorId, ':updated_by'=>$actorId];
        if ($hasAddress) { $data[':customer_address_id'] = $addressId ?: null; }
        $columns = array_map(static fn(string $key): string => substr($key, 1), array_keys($data));
        $stmt = $pdo->prepare('INSERT INTO customer_contacts ('.implode(',', $columns).',created_at,updated_at) VALUES ('.implode(',', array_keys($data)).',NOW(),NOW())');
        $stmt->execute($data);
        $contactId = (int)$pdo->lastInsertIdForTable('customer_contacts');
        \App\Services\CustomerMasterAudit::created($pdo, 'contact', $contactId, $customerId, $actorId ?: null);
        return $contactId;
    }
}
