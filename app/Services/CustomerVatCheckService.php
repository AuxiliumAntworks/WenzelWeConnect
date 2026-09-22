<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;
use App\Core\Audit;
final class CustomerVatCheckService
{
    public static function check(PDO $pdo, array $input, ?int $actorId): array
    {
    $uid = trim((string)($input['uid_number'] ?? ''));
    $country = \App\Services\VatNumberService::countryCodeNormalize((string)($input['country_code'] ?? ''));
    $customerIdForVatCheck = (int)($input['customer_id'] ?? 0);

    try {
        $syntaxCheck = \App\Services\VatNumberService::syntaxCheck($uid, $country);
        if (empty($syntaxCheck['valid'])) {
            return [
                'ok' => false,
                'valid' => false,
                'syntax_invalid' => true,
                'uid' => (string)($syntaxCheck['uid'] ?? $uid),
                'message' => (string)($syntaxCheck['message'] ?? 'UID-Nummer kann formal nicht stimmen.'),
            ];
        }
        $duplicateCustomer = \App\Services\VatNumberService::duplicate($pdo, $uid, $country, $customerIdForVatCheck > 0 ? $customerIdForVatCheck : null);
        if ($duplicateCustomer) {
            $duplicateId = (int)($duplicateCustomer['id'] ?? 0);
            $duplicateName = trim((string)($duplicateCustomer['name'] ?? ''));
            $duplicateNumber = trim((string)($duplicateCustomer['main_customer_number'] ?? ''));
            $duplicateUid = trim((string)($duplicateCustomer['uid_normalized'] ?? $duplicateCustomer['uid_number'] ?? $uid));
            return [
                'ok' => false,
                'valid' => false,
                'duplicate' => true,
                'message' => 'UID bereits vorhanden. Firmendaten wurden nicht übernommen.',
                'uid' => $duplicateUid,
                'duplicate_customer' => [
                    'id' => $duplicateId,
                    'name' => $duplicateName,
                    'main_customer_number' => $duplicateNumber,
                    'uid_number' => (string)($duplicateCustomer['uid_number'] ?? ''),
                    'uid_normalized' => $duplicateUid,
                    'url' => $duplicateId > 0 ? '/system/customers/show?id='.$duplicateId : '',
                ],
            ];
        }
    } catch (Throwable $e) {
        error_log('Customer VAT duplicate lookup during registry check failed: '.$e->getMessage());
    }

    $customerForVatCompare = [];
    if ($customerIdForVatCheck > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'customers')) {
        $customerStmt = $pdo->prepare('SELECT * FROM customers WHERE id=:id');
        $customerStmt->execute([':id'=>$customerIdForVatCheck]);
        $customerForVatCompare = $customerStmt->fetch() ?: [];
    }
    if (!$customerForVatCompare) {
        $customerForVatCompare = [
            'name' => trim((string)($input['customer_name'] ?? '')),
            'legal_name' => trim((string)($input['legal_name'] ?? '')),
            'street' => trim((string)($input['street'] ?? '')),
            'zip' => trim((string)($input['zip'] ?? '')),
            'city' => trim((string)($input['city'] ?? '')),
            'country_code' => $country,
        ];
    }

    $result = \App\Services\VatRegistryService::check($pdo, $uid, $country);
    if (!empty($result['address'])) {
        $result['parsed_address'] = \App\Services\PublicRequestFormatter::parseViesAddress((string)$result['address'], (string)($result['country_code'] ?? $country));
    }
    $comparison = \App\Services\VatComparisonService::compareCustomerWithVies($customerForVatCompare, $result);
    $result['comparison'] = $comparison;

    try {
        \App\Services\VatCheckStore::store($actorId, $pdo, $customerIdForVatCheck, $uid, $result, $comparison);
    } catch (Throwable $e) {
        error_log('VAT registry check store failed: '.$e->getMessage());
    }

    try {
        Audit::log('customer.vat_checked', $actorId, 'customer', (string)$customerIdForVatCheck, [
            'uid' => $result['uid'] ?? ($result['normalized']['display'] ?? $uid),
            'valid' => $result['valid'] ?? false,
            'ok' => $result['ok'] ?? false,
            'message' => $result['message'] ?? '',
        ]);
    } catch (Throwable $e) {
        error_log('VAT registry audit failed: '.$e->getMessage());
    }

    return $result;

    }
}
