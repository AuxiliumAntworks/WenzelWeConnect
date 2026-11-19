<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\AuditedPDO;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Throwable;

final class CustomerExternalMappingService
{
    public const SOURCES = ['shippingnet'=>'Shipping.net', 'translogica'=>'Translogica'];

    public static function normalizeSource(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/', '', $value) ?: '';
        if (in_array($value, ['shippingnet','shipping','sn'], true)) { return 'shippingnet'; }
        if (in_array($value, ['translogica','translogic','tl'], true)) { return 'translogica'; }
        return '';
    }

    public static function sourceLabel(string $source): string
    {
        return self::SOURCES[$source] ?? ($source !== '' ? $source : 'Unbekannt');
    }

    private static function normalizeExternalNumber(string $value): string
    {
        $value = trim($value);
        if ($value === '') { return ''; }
        return mb_strtoupper(preg_replace('/\s+/u', '', $value) ?? $value);
    }

    private static function tableExists(PDO $pdo, string $table): bool
    {
        try {
            $stmt = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table));
            return $stmt && (bool)$stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }

    public static function ensureShippingnetAddressSchema(PDO $pdo): void
    {
        static $ensured = [];
        $cacheKey = spl_object_id($pdo);
        if (!empty($ensured[$cacheKey])) { return; }

        if (!self::tableExists($pdo, 'customer_external_ids')) {
            throw new RuntimeException('Die Tabelle customer_external_ids fehlt. Bitte die Umsatzmigrationen ab 164 ausführen.');
        }

        $columns = [];
        $stmt = $pdo->query('SHOW COLUMNS FROM customer_external_ids');
        foreach ($stmt ? ($stmt->fetchAll() ?: []) : [] as $column) {
            $field = (string)($column['Field'] ?? '');
            if ($field !== '') { $columns[$field] = $column; }
        }
        foreach (['source','external_address_id','customer_id','customer_address_id','source_customer_number','source_customer_name','is_active'] as $required) {
            if (!isset($columns[$required])) {
                throw new RuntimeException('Die Umsatz-Zuordnungstabelle ist unvollständig. Fehlende Spalte: '.$required.'.');
            }
        }

        if (strtoupper((string)($columns['external_address_id']['Null'] ?? 'NO')) !== 'YES') {
            $pdo->exec('ALTER TABLE customer_external_ids MODIFY external_address_id VARCHAR(190) NULL');
        }

        $indexes = [];
        $indexStmt = $pdo->query('SHOW INDEX FROM customer_external_ids');
        foreach ($indexStmt ? ($indexStmt->fetchAll() ?: []) : [] as $index) {
            $name = (string)($index['Key_name'] ?? '');
            if ($name !== '') { $indexes[$name] = $index; }
        }
        if (isset($indexes['uq_customer_external_source_address']) && (int)($indexes['uq_customer_external_source_address']['Non_unique'] ?? 1) === 0) {
            $pdo->exec('ALTER TABLE customer_external_ids DROP INDEX uq_customer_external_source_address');
            unset($indexes['uq_customer_external_source_address']);
        }
        if (!isset($indexes['idx_customer_external_source_address'])) {
            $pdo->exec('ALTER TABLE customer_external_ids ADD INDEX idx_customer_external_source_address (source, external_address_id)');
        }

        $ensured[$cacheKey] = true;
    }

    private static function externalAddressNumberAllowsNull(PDO $pdo): bool
    {
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM customer_external_ids LIKE 'external_address_id'");
            $column = $stmt ? $stmt->fetch() : false;
            return is_array($column) && strtoupper((string)($column['Null'] ?? 'NO')) === 'YES';
        } catch (Throwable) {
            return false;
        }
    }

    /** Gleiche externe Nummer (Groß-/Kleinschreibung und Leerzeichen ignoriert). */
    public static function sameNumber(string $a, string $b): bool
    {
        return self::normalizeExternalNumber($a) === self::normalizeExternalNumber($b);
    }

    /**
     * Mandantenfilter für TL-Nummern (Nutzerentscheidung 19.11.2026, Migration 527): nur bei source = translogica,
     * gesetztem Mandanten und vorhandener Spalte. Ohne Mandant bleibt das bisherige Verhalten (alle Mandanten).
     */
    private static function tenantScoped(PDO $pdo, string $source, ?int $tenantId): bool
    {
        return $tenantId !== null && $tenantId > 0 && $source === 'translogica'
            && \App\Core\DatabaseSchema::hasColumn($pdo, 'customer_external_ids', 'tenant_id');
    }

    public static function findMapping(PDO $pdo, string $source, string $externalAddressId): ?array
    {
        $source = self::normalizeSource($source);
        $externalAddressId = trim($externalAddressId);
        if ($source === '' || $externalAddressId === '') { return null; }
        $stmt = $pdo->prepare('SELECT * FROM customer_external_ids WHERE source=:source AND external_address_id=:external_address_id AND is_active=1 ORDER BY id DESC LIMIT 1');
        $stmt->execute([':source'=>$source,':external_address_id'=>$externalAddressId]);
        return $stmt->fetch() ?: null;
    }

    public static function mappingsByCustomerNumber(PDO $pdo, string $source, string $externalCustomerNumber): array
    {
        $source = self::normalizeSource($source);
        $externalCustomerNumber = self::normalizeExternalNumber($externalCustomerNumber);
        if ($source === '' || $externalCustomerNumber === '') { return []; }
        $stmt = $pdo->prepare("SELECT cei.*,c.name AS customer_name,ca.label AS address_label,ca.name AS address_name,ca.zip,ca.city
            FROM customer_external_ids cei
            JOIN customers c ON c.id=cei.customer_id
            LEFT JOIN customer_addresses ca ON ca.id=cei.customer_address_id
            WHERE cei.source=:source AND UPPER(REPLACE(TRIM(cei.source_customer_number),' ',''))=:customer_number AND cei.is_active=1
            ORDER BY c.name,ca.is_default DESC,ca.label,ca.city,cei.id");
        $stmt->execute([':source'=>$source, ':customer_number'=>$externalCustomerNumber]);
        return $stmt->fetchAll() ?: [];
    }

    public static function mappingForRevenue(PDO $pdo, string $source, string $sourceCustomerNumber, string $externalAddressId): ?array
    {
        $source = self::normalizeSource($source);
        if (in_array($source, ['shippingnet','translogica'], true)) {
            $rows = self::mappingsByCustomerNumber($pdo, $source, $sourceCustomerNumber);
            if ($source === 'translogica' && trim($externalAddressId) !== '') {
                $addressKey = self::normalizeExternalNumber($externalAddressId);
                $exactRows = array_values(array_filter($rows, static fn(array $row): bool =>
                    self::normalizeExternalNumber((string)($row['external_address_id'] ?? '')) === $addressKey
                ));
                if (count($exactRows) === 1) { return $exactRows[0]; }
            }
            return count($rows) === 1 ? $rows[0] : null;
        }
        return self::findMapping($pdo, $source, $externalAddressId);
    }

    public static function addressMapping(PDO $pdo, string $source, int $customerId, ?int $customerAddressId, ?int $tenantId = null): ?array
    {
        $source = self::normalizeSource($source);
        if ($source === '' || $customerId <= 0 || !self::tableExists($pdo, 'customer_external_ids')) { return null; }
        $sql = 'SELECT * FROM customer_external_ids WHERE source=:source AND customer_id=:customer_id';
        $params = [':source'=>$source, ':customer_id'=>$customerId];
        if (self::tenantScoped($pdo, $source, $tenantId)) { $sql .= ' AND tenant_id=:tenant_id'; $params[':tenant_id'] = $tenantId; }
        if ($customerAddressId === null) { $sql .= ' AND customer_address_id IS NULL'; }
        else { $sql .= ' AND customer_address_id=:customer_address_id'; $params[':customer_address_id']=$customerAddressId; }
        $sql .= ' ORDER BY is_active DESC,id DESC LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch() ?: null;
    }

    public static function assertSourceCustomerNumberAvailable(PDO $pdo, string $source, string $customerNumber, int $customerId, ?int $customerAddressId, int $excludeMappingId = 0, ?int $tenantId = null): void
    {
        self::ensureShippingnetAddressSchema($pdo);
        $source = self::normalizeSource($source);
        $normalized = self::normalizeExternalNumber($customerNumber);
        if ($source === '' || $normalized === '') { return; }
        // TL-Nummern: Eindeutigkeit je Mandant (Nutzerentscheidung 19.11.2026).
        $scoped = self::tenantScoped($pdo, $source, $tenantId);
        $stmt = $pdo->prepare("SELECT cei.id,cei.customer_id,cei.customer_address_id,c.name AS customer_name,ca.label AS address_label,ca.name AS address_name
            FROM customer_external_ids cei
            JOIN customers c ON c.id=cei.customer_id
            LEFT JOIN customer_addresses ca ON ca.id=cei.customer_address_id
            WHERE cei.source=:source AND cei.is_active=1
              AND UPPER(REPLACE(TRIM(cei.source_customer_number),' ',''))=:customer_number
              AND cei.id<>:exclude_id".($scoped ? ' AND cei.tenant_id=:tenant_id' : '')."
            ORDER BY cei.id DESC LIMIT 1");
        $stmt->execute([':source'=>$source, ':customer_number'=>$normalized, ':exclude_id'=>$excludeMappingId] + ($scoped ? [':tenant_id'=>$tenantId] : []));
        $duplicate = $stmt->fetch();
        if (!$duplicate) { return; }
        $sameAddress = (int)$duplicate['customer_id'] === $customerId
            && (($customerAddressId === null && $duplicate['customer_address_id'] === null)
                || ($customerAddressId !== null && (int)$duplicate['customer_address_id'] === $customerAddressId));
        if ($sameAddress) { return; }
        $addressLabel = trim((string)($duplicate['address_label'] ?: $duplicate['address_name'] ?: 'Hauptadresse'));
        $numberLabel = $source === 'shippingnet' ? 'SN-Kundennummer' : ($source === 'translogica' ? 'TL-Kundennummer' : 'externe Kundennummer');
        throw new RuntimeException('Die '.$numberLabel.' ist bereits bei „'.(string)$duplicate['customer_name'].'“ / „'.$addressLabel.'“ hinterlegt. Als Umsatzschlüssel darf sie nur einmal aktiv vorkommen.');
    }

    public static function assertShippingnetCustomerNumberAvailable(PDO $pdo, string $customerNumber, int $customerId, ?int $customerAddressId, int $excludeMappingId = 0): void
    {
        self::assertSourceCustomerNumberAvailable($pdo, 'shippingnet', $customerNumber, $customerId, $customerAddressId, $excludeMappingId);
    }

    private static function resolveSavedMappingId(
        PDO $pdo,
        int $candidateId,
        string $source,
        int $customerId,
        ?int $customerAddressId,
        string $sourceCustomerNumber,
        string $externalAddressId,
        ?int $tenantId = null
    ): int {
        $addressSql = $customerAddressId === null
            ? 'customer_address_id IS NULL'
            : 'customer_address_id=:customer_address_id';
        $keySql = '';
        $keyParams = [];
        if ($sourceCustomerNumber !== '') {
            $keySql = " AND UPPER(REPLACE(TRIM(source_customer_number),' ',''))=:customer_number";
            $keyParams[':customer_number'] = self::normalizeExternalNumber($sourceCustomerNumber);
            if ($source === 'translogica' && $externalAddressId !== '') {
                $keySql .= ' AND external_address_id=:external_address_id';
                $keyParams[':external_address_id'] = $externalAddressId;
            }
        } elseif ($externalAddressId !== '') {
            $keySql = ' AND external_address_id=:external_address_id';
            $keyParams[':external_address_id'] = $externalAddressId;
        }

        $baseParams = [
            ':source'=>$source,
            ':customer_id'=>$customerId,
        ];
        if ($tenantId !== null) {
            $keySql .= ' AND tenant_id=:tenant_id';
            $keyParams[':tenant_id'] = $tenantId;
        }
        if ($customerAddressId !== null) {
            $baseParams[':customer_address_id'] = $customerAddressId;
        }

        if ($candidateId > 0) {
            $verify = $pdo->prepare('SELECT id FROM customer_external_ids WHERE id=:mapping_id AND source=:source AND customer_id=:customer_id AND '.$addressSql.' AND is_active=1'.$keySql.' LIMIT 1');
            $verify->execute([':mapping_id'=>$candidateId] + $baseParams + $keyParams);
            $verifiedId = (int)($verify->fetchColumn() ?: 0);
            if ($verifiedId > 0) { return $verifiedId; }
        }

        $lookup = $pdo->prepare('SELECT id FROM customer_external_ids WHERE source=:source AND customer_id=:customer_id AND '.$addressSql.' AND is_active=1'.$keySql.' ORDER BY id DESC LIMIT 1');
        $lookup->execute($baseParams + $keyParams);
        $mappingId = (int)($lookup->fetchColumn() ?: 0);
        if ($mappingId <= 0) {
            throw new RuntimeException('Die gespeicherte externe Zuordnung konnte nicht eindeutig verifiziert werden.');
        }
        return $mappingId;
    }

    public static function saveMapping(PDO $pdo, string $source, string $externalAddressId, int $customerId, ?int $customerAddressId, string $sourceCustomerNumber, string $sourceCustomerName, int $userId, bool $preserveEmptyCustomerNumber = true, bool $replaceAddressMapping = false, ?int $tenantId = null): int
    {
        $source = self::normalizeSource($source);
        $scoped = self::tenantScoped($pdo, $source, $tenantId);
        $externalAddressId = trim($externalAddressId);
        $sourceCustomerNumber = trim($sourceCustomerNumber);
        $sourceCustomerName = trim($sourceCustomerName);
        if ($source === '' || $customerId <= 0 || ($externalAddressId === '' && $sourceCustomerNumber === '')) {
            throw new RuntimeException('Mindestens eine externe Kundennummer oder Adressnummer ist erforderlich.');
        }
        if ($externalAddressId === '' && !self::externalAddressNumberAllowsNull($pdo)) {
            throw new RuntimeException('Die Datenbankmigration 166_shippingnet_customer_and_address_numbers.sql muss zuerst ausgeführt werden.');
        }
        if ($customerAddressId) {
            $check = $pdo->prepare('SELECT 1 FROM customer_addresses WHERE id=:id AND customer_id=:customer_id LIMIT 1');
            $check->execute([':id'=>$customerAddressId,':customer_id'=>$customerId]);
            if (!$check->fetchColumn()) { throw new RuntimeException('Die gewählte Adresse gehört nicht zum Unternehmen.'); }
        }

        $existingAtAddress = self::addressMapping($pdo, $source, $customerId, $customerAddressId, $scoped ? $tenantId : null);
        if ($source === 'translogica' && $externalAddressId !== '' && !$replaceAddressMapping) {
            $pairSql = 'SELECT * FROM customer_external_ids WHERE source=:source AND customer_id=:customer_id AND is_active=1 AND external_address_id=:external_address_id'.($scoped ? ' AND tenant_id=:tenant_id' : '');
            $pairParams = [':source'=>$source, ':customer_id'=>$customerId, ':external_address_id'=>$externalAddressId] + ($scoped ? [':tenant_id'=>$tenantId] : []);
            if ($customerAddressId === null) { $pairSql .= ' AND customer_address_id IS NULL'; }
            else { $pairSql .= ' AND customer_address_id=:customer_address_id'; $pairParams[':customer_address_id']=$customerAddressId; }
            $pairSql .= ' ORDER BY id DESC LIMIT 1';
            $pairStmt = $pdo->prepare($pairSql);
            $pairStmt->execute($pairParams);
            $existingAtAddress = $pairStmt->fetch() ?: null;
        }
        $existingId = (int)($existingAtAddress['id'] ?? 0);
        $oldCustomerNumber = trim((string)($existingAtAddress['source_customer_number'] ?? ''));
        $oldAddressNumber = trim((string)($existingAtAddress['external_address_id'] ?? ''));

        if (in_array($source, ['shippingnet','translogica'], true)) {
            self::ensureShippingnetAddressSchema($pdo);
            if ($sourceCustomerNumber === '') {
                throw new RuntimeException(($source === 'shippingnet' ? 'SN-' : 'TL-').'Kundennummer ist für die Umsatzzuordnung erforderlich.');
            }
            self::assertSourceCustomerNumberAvailable($pdo, $source, $sourceCustomerNumber, $customerId, $customerAddressId, $existingId, $scoped ? $tenantId : null);
            $existing = $existingAtAddress;
        } else {
            $existing = $externalAddressId !== '' ? self::findMapping($pdo, $source, $externalAddressId) : $existingAtAddress;
            if ($existing && (int)$existing['customer_id'] !== $customerId) {
                throw new RuntimeException('Diese externe Adressnummer ist bereits einem anderen Unternehmen zugeordnet. Die bestehende Zuordnung muss zuerst deaktiviert werden.');
            }
        }

        if ($existing) {
            $customerNumberValue = $sourceCustomerNumber !== ''
                ? $sourceCustomerNumber
                : ($preserveEmptyCustomerNumber ? ($existing['source_customer_number'] ?? null) : null);
            $customerNameValue = $sourceCustomerName !== '' ? $sourceCustomerName : ($existing['source_customer_name'] ?? null);
            $update = $pdo->prepare('UPDATE customer_external_ids SET external_address_id=:external_address_id,customer_id=:customer_id,customer_address_id=:customer_address_id,source_customer_number=:source_customer_number,source_customer_name=:source_customer_name,is_active=1,updated_by=:updated_by,updated_at=NOW() WHERE id=:mapping_id');
            $update->execute([
                ':external_address_id'=>$externalAddressId !== '' ? $externalAddressId : null,
                ':customer_id'=>$customerId,
                ':customer_address_id'=>$customerAddressId,
                ':source_customer_number'=>$customerNumberValue,
                ':source_customer_name'=>$customerNameValue,
                ':updated_by'=>$userId ?: null,
                ':mapping_id'=>(int)$existing['id'],
            ]);
            $mappingId = (int)$existing['id'];
        } else {
            $insert = $pdo->prepare('INSERT INTO customer_external_ids (source,'.($scoped ? 'tenant_id,' : '').'external_address_id,customer_id,customer_address_id,source_customer_number,source_customer_name,is_active,created_by,updated_by,created_at,updated_at) VALUES (:source,'.($scoped ? ':tenant_id,' : '').':external_address_id,:customer_id,:customer_address_id,:source_customer_number,:source_customer_name,1,:created_by,:updated_by,NOW(),NOW())');
            $insert->execute(($scoped ? [':tenant_id'=>$tenantId] : []) + [
                ':source'=>$source,
                ':external_address_id'=>$externalAddressId !== '' ? $externalAddressId : null,
                ':customer_id'=>$customerId,
                ':customer_address_id'=>$customerAddressId,
                ':source_customer_number'=>$sourceCustomerNumber !== '' ? $sourceCustomerNumber : null,
                ':source_customer_name'=>$sourceCustomerName !== '' ? $sourceCustomerName : null,
                ':created_by'=>$userId ?: null,
                ':updated_by'=>$userId ?: null,
            ]);
            // Nach dem INSERT kann der globale Audit-Layer bereits in change_logs
            // geschrieben haben. lastInsertId() ist deshalb nur ein Kandidat und muss
            // zwingend gegen customer_external_ids verifiziert werden.
            $mappingId = self::resolveSavedMappingId(
                $pdo,
                (int)$pdo->lastInsertId(),
                $source,
                $customerId,
                $customerAddressId,
                $sourceCustomerNumber,
                $externalAddressId,
                $scoped ? $tenantId : null
            );
        }

        return $mappingId;
    }

    public static function clearAddressMapping(PDO $pdo, string $source, int $customerId, ?int $customerAddressId, int $userId, ?int $tenantId = null): void
    {
        if (!self::tableExists($pdo, 'customer_external_ids')) { return; }
        $mapping = self::addressMapping($pdo, $source, $customerId, $customerAddressId, $tenantId);
        if (!$mapping || empty($mapping['is_active'])) { return; }
        self::disableMapping($pdo, (int)$mapping['id'], $customerId, $userId);
    }

    public static function disableMapping(PDO $pdo, int $mappingId, int $customerId, int $userId): void
    {
        if ($mappingId <= 0 || $customerId <= 0) { throw new RuntimeException('Ungültige Zuordnung.'); }
        $stmt = $pdo->prepare('SELECT * FROM customer_external_ids WHERE id=:mapping_id AND customer_id=:customer_id LIMIT 1');
        $stmt->execute([':mapping_id'=>$mappingId, ':customer_id'=>$customerId]);
        $mapping = $stmt->fetch();
        if (!$mapping) { throw new RuntimeException('Zuordnung nicht gefunden.'); }
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) { $pdo->beginTransaction(); }
        try {
            $deactivate = $pdo->prepare('UPDATE customer_external_ids SET is_active=0,updated_by=:updated_by,updated_at=NOW() WHERE id=:mapping_id');
            $deactivate->execute([':updated_by'=>$userId ?: null, ':mapping_id'=>$mappingId]);
            if ($ownsTransaction) { $pdo->commit(); }
        } catch (Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }
}
