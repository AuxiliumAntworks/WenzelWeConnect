<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class VatCheckStore
{
    public static function store(?int $actorId, PDO $pdo, int $customerId, string $uidInput, array $result, array $comparison = [], string $checkSource = 'manual', ?int $sourceImportId = null, ?int $checkedBy = null): void {
        \App\Services\VatCheckSchemaService::ensure($pdo);
        if (!DatabaseSchema::tableExists($pdo, 'customer_vat_checks')) { return; }

        $normalized = $result['normalized'] ?? [];
        $uidChecked = (string)($result['uid'] ?? ($normalized['display'] ?? ''));
        $countryCode = (string)($result['country_code'] ?? ($normalized['country_code'] ?? ''));
        $vatNumber = (string)($result['vat_number'] ?? ($normalized['vat_number'] ?? ''));

        // Schutz gegen doppelte Client-Auslösung / Doppelklick:
        // identische UID-Prüfungen desselben Kunden und Users innerhalb von 15 Sekunden werden nicht nochmals gespeichert.
        try {
            $dupeStmt = $pdo->prepare('SELECT id FROM customer_vat_checks
                WHERE COALESCE(customer_id,0)=COALESCE(:customer_id,0)
                  AND COALESCE(checked_by,0)=COALESCE(:checked_by,0)
                  AND COALESCE(uid_checked,"")=COALESCE(:uid_checked,"")
                  AND COALESCE(uid_input,"")=COALESCE(:uid_input,"")
                  AND checked_at >= (NOW() - INTERVAL 15 SECOND)
                ORDER BY id DESC
                LIMIT 1');
            $dupeStmt->execute([
                ':customer_id' => $customerId > 0 ? $customerId : null,
                ':checked_by' => $checkedBy !== null ? ($checkedBy > 0 ? $checkedBy : null) : ($actorId ?: null),
                ':uid_checked' => $uidChecked,
                ':uid_input' => $uidInput,
            ]);
            if ($dupeStmt->fetchColumn()) { return; }
        } catch (Throwable $e) {
            error_log('customer_vat_checks duplicate guard failed: '.$e->getMessage());
        }

        $stmt = $pdo->prepare('INSERT INTO customer_vat_checks
            (customer_id, uid_input, uid_checked, country_code, vat_number, is_valid, check_ok, message, vies_name, vies_address, request_date, name_match_score, address_match_score, name_match_status, address_match_status, comparison_status, comparison_summary, system_name, system_address, checked_by, checked_at, raw_json, check_source, source_import_id, created_at)
            VALUES
            (:customer_id, :uid_input, :uid_checked, :country_code, :vat_number, :is_valid, :check_ok, :message, :vies_name, :vies_address, :request_date, :name_match_score, :address_match_score, :name_match_status, :address_match_status, :comparison_status, :comparison_summary, :system_name, :system_address, :checked_by, NOW(), :raw_json, :check_source, :source_import_id, NOW())');
        $stmt->execute([
            ':customer_id' => $customerId > 0 ? $customerId : null,
            ':uid_input' => $uidInput,
            ':uid_checked' => $uidChecked !== '' ? $uidChecked : null,
            ':country_code' => $countryCode !== '' ? substr($countryCode, 0, 2) : null,
            ':vat_number' => $vatNumber !== '' ? $vatNumber : null,
            ':is_valid' => !empty($result['valid']) ? 1 : 0,
            ':check_ok' => !empty($result['ok']) ? 1 : 0,
            ':message' => substr((string)($result['message'] ?? ''), 0, 255),
            ':vies_name' => (string)($result['name'] ?? '') !== '' ? (string)$result['name'] : null,
            ':vies_address' => (string)($result['address'] ?? '') !== '' ? (string)$result['address'] : null,
            ':request_date' => (string)($result['request_date'] ?? '') !== '' ? (string)$result['request_date'] : null,
            ':name_match_score' => array_key_exists('name_match_score', $comparison) ? (int)$comparison['name_match_score'] : null,
            ':address_match_score' => array_key_exists('address_match_score', $comparison) ? (int)$comparison['address_match_score'] : null,
            ':name_match_status' => (string)($comparison['name_match_status'] ?? '') !== '' ? (string)$comparison['name_match_status'] : null,
            ':address_match_status' => (string)($comparison['address_match_status'] ?? '') !== '' ? (string)$comparison['address_match_status'] : null,
            ':comparison_status' => (string)($comparison['comparison_status'] ?? '') !== '' ? (string)$comparison['comparison_status'] : null,
            ':comparison_summary' => (string)($comparison['comparison_summary'] ?? '') !== '' ? substr((string)$comparison['comparison_summary'], 0, 500) : null,
            ':system_name' => (string)($comparison['system_name'] ?? '') !== '' ? (string)$comparison['system_name'] : null,
            ':system_address' => (string)($comparison['system_address'] ?? '') !== '' ? (string)$comparison['system_address'] : null,
            ':checked_by' => $checkedBy !== null ? ($checkedBy > 0 ? $checkedBy : null) : ($actorId ?: null),
            ':raw_json' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':check_source' => substr(trim($checkSource) !== '' ? trim($checkSource) : 'manual', 0, 40),
            ':source_import_id' => $sourceImportId !== null && $sourceImportId > 0 ? $sourceImportId : null,
        ]);
    }
}
