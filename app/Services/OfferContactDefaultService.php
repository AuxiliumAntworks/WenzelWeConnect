<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

final class OfferContactDefaultService
{
    public static function customerContactIds(PDO $pdo, int $customerId): array {
        \App\Services\OfferContactSchemaService::ensureCustomerDefaults($pdo);
        $result = ['processor' => 0, 'sales' => 0];
        if ($customerId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customers')) { return $result; }
        if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'customers', 'default_processor_contact_id') || !\App\Core\DatabaseSchema::hasColumn($pdo, 'customers', 'default_sales_contact_id')) { return $result; }
        try {
            $stmt = $pdo->prepare('SELECT default_processor_contact_id, default_sales_contact_id FROM customers WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$customerId]);
            $row = $stmt->fetch() ?: [];
            $processorId = (int)($row['default_processor_contact_id'] ?? 0);
            $salesId = (int)($row['default_sales_contact_id'] ?? 0);
            if (\App\Services\OfferContactRoleService::isValid($pdo, $processorId, 'processor')) { $result['processor'] = $processorId; }
            if (\App\Services\OfferContactRoleService::isValid($pdo, $salesId, 'sales')) { $result['sales'] = $salesId; }
        } catch (Throwable $e) {
            error_log('Customer default offer contacts load failed: '.$e->getMessage());
        }
        return $result;
    }

    public static function forRole(PDO $pdo, array $offer, string $role): ?array {
        $role = in_array($role, ['processor', 'sales'], true) ? $role : 'processor';
        $customerId = (int)($offer['customer_id'] ?? 0);
        if ($customerId > 0) {
            $defaults = self::customerContactIds($pdo, $customerId);
            $contactId = (int)($defaults[$role] ?? 0);
            if ($contactId > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) {
                try {
                    $stmt = $pdo->prepare('SELECT * FROM wenzel_contacts WHERE id=:id AND is_active=1 LIMIT 1');
                    $stmt->execute([':id'=>$contactId]);
                    $row = $stmt->fetch();
                    if ($row) { return $row; }
                } catch (Throwable $e) {
                    error_log('Offer default '.$role.' contact load failed: '.$e->getMessage());
                }
            }
        }

        foreach (\App\Services\OfferContactRoleService::safeOptions($pdo, $role) as $row) {
            if ((int)($row['id'] ?? 0) > 0) { return $row; }
        }
        return null;
    }

    public static function salesContact(PDO $pdo, array $offer): ?array {
        $customerId = (int)($offer['customer_id'] ?? 0);
        if ($customerId <= 0) { return null; }
        $defaults = self::customerContactIds($pdo, $customerId);
        $contactId = (int)($defaults['sales'] ?? 0);
        if ($contactId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) { return null; }
        try {
            $stmt = $pdo->prepare('SELECT * FROM wenzel_contacts WHERE id=:id AND is_active=1 LIMIT 1');
            $stmt->execute([':id'=>$contactId]);
            $row = $stmt->fetch();
            return $row ?: null;
        } catch (Throwable $e) {
            error_log('Offer customer default sales contact load failed: '.$e->getMessage());
            return null;
        }
    }

    public static function processorContact(PDO $pdo): ?array {
        return self::forRole($pdo, [], 'processor');
    }

    public static function userProcessorId(PDO $pdo, ?int $userId): int {
        if (!self::userHasOfferRole($pdo, 'processor', $userId)) { return 0; }
        $userId = (int)$userId;
        if ($userId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'users') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) { return 0; }
        try {
            $contactIdSelect = \App\Core\DatabaseSchema::hasColumn($pdo, 'users', 'wenzel_contact_id')
                ? 'wenzel_contact_id'
                : 'NULL AS wenzel_contact_id';
            $stmt = $pdo->prepare('SELECT '.$contactIdSelect.', email FROM users WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$userId]);
            $user = $stmt->fetch() ?: [];

            $contactId = (int)($user['wenzel_contact_id'] ?? 0);
            if ($contactId > 0 && \App\Services\OfferContactRoleService::isValid($pdo, $contactId, 'processor')) {
                return $contactId;
            }

            $email = trim((string)($user['email'] ?? ''));
            if ($email === '') { return 0; }
            $stmt = $pdo->prepare('SELECT id FROM wenzel_contacts
                WHERE is_active=1 AND LOWER(TRIM(email))=LOWER(TRIM(:email))
                ORDER BY sort_order, id
                LIMIT 1');
            $stmt->execute([':email'=>$email]);
            $contactId = (int)($stmt->fetchColumn() ?: 0);
            return $contactId > 0 && \App\Services\OfferContactRoleService::isValid($pdo, $contactId, 'processor')
                ? $contactId
                : 0;
        } catch (Throwable $e) {
            error_log('Current user processor contact resolution failed: '.$e->getMessage());
            return 0;
        }
    }

    public static function userHasOfferRole(PDO $pdo, string $offerRole, ?int $userId): bool {
        $roleValues = $offerRole === 'sales'
            ? ['sales_external', 'sales', 'außendienst', 'aussendienst', 'kundenbetreuer']
            : ['sales_internal', 'processor', 'innendienst'];
        try {
            $viewRole = \App\Auth\Auth::viewAsRole();
            if (is_array($viewRole)) {
                $code = mb_strtolower(trim((string)($viewRole['code'] ?? '')), 'UTF-8');
                $name = mb_strtolower(trim((string)($viewRole['name'] ?? '')), 'UTF-8');
                return in_array($code, $roleValues, true) || in_array($name, $roleValues, true);
            }
        } catch (Throwable) {}
        $userId = (int)$userId;
        if ($userId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'user_roles') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'roles')) { return false; }
        try {
            $placeholders = implode(',', array_fill(0, count($roleValues), '?'));
            $stmt = $pdo->prepare('SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id
                WHERE ur.user_id=? AND (LOWER(TRIM(r.code)) IN ('.$placeholders.') OR LOWER(TRIM(r.name)) IN ('.$placeholders.')) LIMIT 1');
            $stmt->execute(array_merge([$userId], $roleValues, $roleValues));
            return (bool)$stmt->fetchColumn();
        } catch (Throwable $e) {
            error_log('Current user offer role resolution failed: '.$e->getMessage());
            return false;
        }
    }

    public static function userSalesId(PDO $pdo, ?int $userId): int {
        if (!self::userHasOfferRole($pdo, 'sales', $userId)) { return 0; }
        $userId = (int)$userId;
        if ($userId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'users') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) { return 0; }
        try {
            $contactIdSelect = \App\Core\DatabaseSchema::hasColumn($pdo, 'users', 'wenzel_contact_id') ? 'wenzel_contact_id' : 'NULL AS wenzel_contact_id';
            $stmt = $pdo->prepare('SELECT '.$contactIdSelect.', email FROM users WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$userId]);
            $user = $stmt->fetch() ?: [];
            $contactId = (int)($user['wenzel_contact_id'] ?? 0);
            if ($contactId > 0 && \App\Services\OfferContactRoleService::isValid($pdo, $contactId, 'sales')) { return $contactId; }
            $email = trim((string)($user['email'] ?? ''));
            if ($email === '') { return 0; }
            $stmt = $pdo->prepare('SELECT id FROM wenzel_contacts WHERE is_active=1 AND LOWER(TRIM(email))=LOWER(TRIM(:email)) ORDER BY sort_order, id LIMIT 1');
            $stmt->execute([':email'=>$email]);
            $contactId = (int)($stmt->fetchColumn() ?: 0);
            return $contactId > 0 && \App\Services\OfferContactRoleService::isValid($pdo, $contactId, 'sales') ? $contactId : 0;
        } catch (Throwable $e) {
            error_log('Current user sales contact resolution failed: '.$e->getMessage());
            return 0;
        }
    }

    public static function defaultContact(?int $offerId = null): ?array {
        try {
            $pdo = Database::pdo();

            if ($offerId && $offerId > 0) {
                $stmt = $pdo->prepare('SELECT wc.*, d.name AS department_name
                    FROM offer_contact_assignments oca
                    JOIN wenzel_contacts wc ON wc.id=oca.contact_id
                    LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id
                    WHERE oca.offer_id=:offer_id AND COALESCE(oca.show_on_pdf, oca.show_on_offer)=1 AND wc.is_active=1
                    ORDER BY FIELD(oca.assignment_role, "signature", "processor", "sales", "contact"), wc.sort_order, wc.name
                    LIMIT 1');
                $stmt->execute([':offer_id'=>$offerId]);
                $row = $stmt->fetch();
                if ($row) {
                    return $row;
                }
            }

            if(\App\Core\DatabaseSchema::tableExists($pdo,'tenant_offer_numbering_defaults')) {
                $tenant=(new \App\Tenancy\TenantCompanyContacts($pdo))->tenantForOffer($offerId?['id'=>$offerId]:[]);
                $settings=new \App\Tenancy\TenantOfferNumberingSettings($pdo);
                $contactId=(int)$settings->defaults($tenant)['default_wenzel_contact_id'];
                $contacts=$settings->contacts($tenant);
                foreach($contacts as $contact)if((int)$contact['id']===$contactId)return $contact;
                usort($contacts,static fn(array $a,array $b):int=>[-(int)($a['is_processor']??0),-(int)($a['is_sales']??0),(int)($a['sort_order']??0),$a['name']]<=>[-(int)($b['is_processor']??0),-(int)($b['is_sales']??0),(int)($b['sort_order']??0),$b['name']]);
                return $contacts[0]??null;
            }

            $settingContactId = (int)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'default_wenzel_contact_id', '0');
            if ($settingContactId > 0) {
                $stmt = $pdo->prepare('SELECT wc.*, d.name AS department_name
                    FROM wenzel_contacts wc
                    LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id
                    WHERE wc.id=:id AND wc.is_active=1
                    LIMIT 1');
                $stmt->execute([':id'=>$settingContactId]);
                $row = $stmt->fetch();
                if ($row) {
                    return $row;
                }
            }

            $stmt = $pdo->query('SELECT wc.*, d.name AS department_name
                FROM wenzel_contacts wc
                LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id
                WHERE wc.is_active=1
                ORDER BY wc.is_processor DESC, wc.is_sales DESC, wc.sort_order, wc.name
                LIMIT 1');
            $row = $stmt ? $stmt->fetch() : null;
            return $row ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function authorContact(?int $offerId, ?PDO $connection = null): ?array {
        if (!$offerId || $offerId <= 0) {
            return null;
        }

        static $cache = [];
        if ($connection === null && array_key_exists($offerId, $cache)) {
            return $cache[$offerId];
        }

        // Explicit callers need a fresh read on their own connection, never the request cache.
        $result = static function(mixed $value) use (&$cache, $offerId, $connection): mixed {
            if ($connection === null) { $cache[$offerId] = $value; }
            return $value;
        };
        try {
            $pdo = $connection ?? Database::pdo();
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offers') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'users') || !\App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'created_by')) {
                return $result(null);
            }

            $contactIdSelect = \App\Core\DatabaseSchema::hasColumn($pdo, 'users', 'wenzel_contact_id')
                ? 'u.wenzel_contact_id'
                : 'NULL AS wenzel_contact_id';
            $signatureSelect = \App\Core\DatabaseSchema::hasColumn($pdo, 'users', 'signature_text')
                ? 'u.signature_text'
                : 'NULL AS signature_text';
            $stmt = $pdo->prepare('SELECT u.id, u.username, u.name, u.email, '.$contactIdSelect.', '.$signatureSelect.'
                FROM offers o
                JOIN users u ON u.id=o.created_by
                WHERE o.id=:offer_id
                LIMIT 1');
            $stmt->execute([':offer_id' => $offerId]);
            $author = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$author) {
                return $result(null);
            }

            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) {
                $contactId = (int)($author['wenzel_contact_id'] ?? 0);
                $departmentSelect = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_departments')
                    ? 'd.name AS department_name'
                    : "'' AS department_name";
                $departmentJoin = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_departments')
                    ? ' LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id'
                    : '';

                if ($contactId > 0) {
                    $stmt = $pdo->prepare('SELECT wc.*, '.$departmentSelect.' FROM wenzel_contacts wc'.$departmentJoin.' WHERE wc.id=:id LIMIT 1');
                    $stmt->execute([':id' => $contactId]);
                    $contact = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
                    if ($contact) {
                        return $result($contact);
                    }
                }

                $authorEmail = trim((string)($author['email'] ?? ''));
                if ($authorEmail !== '') {
                    $stmt = $pdo->prepare('SELECT wc.*, '.$departmentSelect.' FROM wenzel_contacts wc'.$departmentJoin.'
                        WHERE LOWER(TRIM(wc.email))=LOWER(TRIM(:email))
                        ORDER BY wc.is_active DESC, wc.sort_order, wc.name
                        LIMIT 1');
                    $stmt->execute([':email' => $authorEmail]);
                    $contact = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
                    if ($contact) {
                        return $result($contact);
                    }
                }
            }

            $authorName = trim((string)($author['name'] ?? ''));
            if ($authorName === '') { $authorName = trim((string)($author['username'] ?? '')); }
            if ($authorName === '') { $authorName = trim((string)($author['email'] ?? '')); }
            if ($authorName === '') {
                return $result(null);
            }

            return $result([
                'id' => 0,
                'name' => $authorName,
                'role_title' => '',
                'department_name' => '',
                'email' => trim((string)($author['email'] ?? '')),
                'phone' => '',
                'mobile' => '',
                'signature_text' => (string)($author['signature_text'] ?? ''),
            ]);
        } catch (Throwable $e) {
            error_log('Offer author contact resolution failed: '.$e->getMessage());
            return $result(null);
        }
    }

    public static function customerDefaultLabels(PDO $pdo, array $customer): array {
        $processorId = (int)($customer['default_processor_contact_id'] ?? 0);
        $salesId = (int)($customer['default_sales_contact_id'] ?? 0);
        $labels = ['processor' => '—', 'sales' => '—'];
        if (($processorId > 0 || $salesId > 0) && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) {
            $ids = array_values(array_filter([$processorId, $salesId]));
            if ($ids) {
                $ph = implode(',', array_fill(0, count($ids), '?'));
                try {
                    $stmt = $pdo->prepare('SELECT id, name, email, phone, mobile, role_title FROM wenzel_contacts WHERE id IN ('.$ph.')');
                    $stmt->execute($ids);
                    foreach ($stmt->fetchAll() as $row) {
                        $line = trim((string)($row['name'] ?? ''));
                        $sub = trim((string)(($row['email'] ?? '') ?: (($row['phone'] ?? '') ?: ($row['mobile'] ?? ''))));
                        if ($sub !== '') { $line .= ' · '.$sub; }
                        if ((int)$row['id'] === $processorId) { $labels['processor'] = $line ?: ('Kontakt #'.$processorId); }
                        if ((int)$row['id'] === $salesId) { $labels['sales'] = $line ?: ('Kontakt #'.$salesId); }
                    }
                } catch (Throwable) {}
            }
        }
        return $labels;
    }
}
