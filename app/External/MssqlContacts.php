<?php
namespace App\External;

use App\Core\Env;
use App\Support\CountryNormalizer;
use PDO;
use Throwable;
use RuntimeException;

final class MssqlContacts
{
    public static function enabled(): bool
    {
        return (string)Env::get('MSSQL_CONTACTS_ENABLED', '0') === '1';
    }

    public static function mode(): string
    {
        $mode = strtolower(trim((string)Env::get('MSSQL_CONTACTS_MODE', 'sqlsrv')));
        return in_array($mode, ['sqlsrv','http'], true) ? $mode : 'sqlsrv';
    }

    public static function config(): array
    {
        return [
            'enabled' => self::enabled(),
            'mode' => self::mode(),
            'host' => (string)Env::get('MSSQL_CONTACTS_HOST', ''),
            'port' => (string)Env::get('MSSQL_CONTACTS_PORT', '1433'),
            'database' => (string)Env::get('MSSQL_CONTACTS_DATABASE', ''),
            'username' => (string)Env::get('MSSQL_CONTACTS_USERNAME', ''),
            'password_set' => (string)Env::get('MSSQL_CONTACTS_PASSWORD', '') !== '',
            'encrypt' => (string)Env::get('MSSQL_CONTACTS_ENCRYPT', 'yes'),
            'trust_server_certificate' => (string)Env::get('MSSQL_CONTACTS_TRUST_SERVER_CERTIFICATE', 'yes'),
            'table' => (string)Env::get('MSSQL_CONTACTS_TABLE', ''),
            'limit' => max(1, min(500, (int)Env::get('MSSQL_CONTACTS_LIMIT', '100'))),
            'http_url' => (string)Env::get('MSSQL_CONTACTS_HTTP_URL', ''),
            'http_token_set' => (string)Env::get('MSSQL_CONTACTS_HTTP_TOKEN', '') !== '',
        ];
    }

    public static function pdo(): PDO
    {
        static $connection = null;
        if ($connection instanceof PDO) { return $connection; }
        if (!extension_loaded('pdo_sqlsrv')) {
            throw new RuntimeException('PHP-Erweiterung pdo_sqlsrv ist nicht aktiv. Composer kann diese native Erweiterung nicht installieren. Bitte MSSQL_CONTACTS_MODE=http verwenden oder die Erweiterung serverseitig/Plesk-seitig aktivieren lassen.');
        }

        $host = (string)Env::get('MSSQL_CONTACTS_HOST', '');
        $port = (string)Env::get('MSSQL_CONTACTS_PORT', '1433');
        $db = (string)Env::get('MSSQL_CONTACTS_DATABASE', '');
        $user = (string)Env::get('MSSQL_CONTACTS_USERNAME', '');
        $pass = (string)Env::get('MSSQL_CONTACTS_PASSWORD', '');
        $encrypt = (string)Env::get('MSSQL_CONTACTS_ENCRYPT', 'yes');
        $trust = (string)Env::get('MSSQL_CONTACTS_TRUST_SERVER_CERTIFICATE', 'yes');

        if ($host === '' || $db === '' || $user === '') {
            throw new RuntimeException('MSSQL-Zugangsdaten sind unvollständig. Bitte .env prüfen.');
        }

        $server = $host . ($port !== '' ? ','.$port : '');
        $dsn = 'sqlsrv:Server='.$server.';Database='.$db.';Encrypt='.$encrypt.';TrustServerCertificate='.$trust;

        $connection = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        return $connection;
    }

    public static function test(): array
    {
        $started = microtime(true);
        try {
            if (self::mode() === 'http') {
                $rows = self::contacts(1, '');
                return [
                    'ok' => true,
                    'message' => 'HTTP-Connector erfolgreich. Kontakte abrufbar: '.count($rows),
                    'duration_ms' => (int)round((microtime(true) - $started) * 1000),
                    'row' => $rows[0] ?? null,
                ];
            }
            $pdo = self::pdo();
            $row = $pdo->query('SELECT 1 AS ok')->fetch();
            return [
                'ok' => true,
                'message' => 'SQLSRV-Verbindung erfolgreich.',
                'duration_ms' => (int)round((microtime(true) - $started) * 1000),
                'row' => $row,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'message' => $e->getMessage(),
                'duration_ms' => (int)round((microtime(true) - $started) * 1000),
            ];
        }
    }

    /**
     * Liefert eine rein lesende Übersicht der Tabellen, Views und Beziehungen
     * der verbundenen MSSQL-Datenbank.
     */
    public static function schemaOverview(string $search = ''): array
    {
        if (self::mode() !== 'sqlsrv') {
            throw new RuntimeException('Die Datenbankstruktur kann nur im Modus sqlsrv gelesen werden.');
        }

        $pdo = self::pdo();
        $database = $pdo->query("
            SELECT
                DB_NAME() AS database_name,
                SUSER_SNAME() AS login_name,
                CAST(SERVERPROPERTY('ServerName') AS nvarchar(256)) AS server_name,
                CAST(SERVERPROPERTY('ProductVersion') AS nvarchar(128)) AS product_version,
                CAST(SERVERPROPERTY('Edition') AS nvarchar(256)) AS edition
        ")->fetch() ?: [];

        $counts = $pdo->query("
            SELECT
                SUM(CASE WHEN o.[type] = 'U' THEN 1 ELSE 0 END) AS table_count,
                SUM(CASE WHEN o.[type] = 'V' THEN 1 ELSE 0 END) AS view_count,
                (SELECT COUNT(*) FROM sys.columns c JOIN sys.objects co ON co.object_id = c.object_id WHERE co.[type] IN ('U','V') AND co.is_ms_shipped = 0) AS column_count,
                (SELECT COUNT(*) FROM sys.foreign_keys fk WHERE fk.is_ms_shipped = 0) AS foreign_key_count
            FROM sys.objects o
            WHERE o.[type] IN ('U','V') AND o.is_ms_shipped = 0
        ")->fetch() ?: [];

        $search = trim($search);
        $sql = "
            SELECT TOP (500)
                s.name AS schema_name,
                o.name AS object_name,
                CASE WHEN o.[type] = 'U' THEN 'TABLE' ELSE 'VIEW' END AS object_type,
                (SELECT COUNT(*) FROM sys.columns c WHERE c.object_id = o.object_id) AS column_count,
                CASE WHEN o.[type] = 'U' THEN (
                    SELECT COALESCE(SUM(p.[rows]), 0)
                    FROM sys.partitions p
                    WHERE p.object_id = o.object_id AND p.index_id IN (0,1)
                ) ELSE NULL END AS estimated_rows
            FROM sys.objects o
            JOIN sys.schemas s ON s.schema_id = o.schema_id
            WHERE o.[type] IN ('U','V') AND o.is_ms_shipped = 0
        ";
        $params = [];
        if ($search !== '') {
            $sql .= ' AND (s.name LIKE :schema_search OR o.name LIKE :object_search)';
            $params = [':schema_search' => '%'.$search.'%', ':object_search' => '%'.$search.'%'];
        }
        $sql .= " ORDER BY CASE WHEN s.name = 'dbo' THEN 0 ELSE 1 END, s.name, o.name";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $relationStmt = $pdo->query("
            SELECT TOP (500)
                fk.name AS constraint_name,
                ps.name AS source_schema,
                po.name AS source_object,
                pc.name AS source_column,
                rs.name AS target_schema,
                ro.name AS target_object,
                rc.name AS target_column
            FROM sys.foreign_key_columns fkc
            JOIN sys.foreign_keys fk ON fk.object_id = fkc.constraint_object_id
            JOIN sys.objects po ON po.object_id = fkc.parent_object_id
            JOIN sys.schemas ps ON ps.schema_id = po.schema_id
            JOIN sys.columns pc ON pc.object_id = fkc.parent_object_id AND pc.column_id = fkc.parent_column_id
            JOIN sys.objects ro ON ro.object_id = fkc.referenced_object_id
            JOIN sys.schemas rs ON rs.schema_id = ro.schema_id
            JOIN sys.columns rc ON rc.object_id = fkc.referenced_object_id AND rc.column_id = fkc.referenced_column_id
            WHERE fk.is_ms_shipped = 0
            ORDER BY ps.name, po.name, fk.name, fkc.constraint_column_id
        ");

        return [
            'database' => $database,
            'counts' => $counts,
            'objects' => $stmt->fetchAll() ?: [],
            'relations' => $relationStmt ? ($relationStmt->fetchAll() ?: []) : [],
            'object_limit' => 500,
            'relation_limit' => 500,
        ];
    }

    /**
     * Liest Spalten, Primärschlüssel und Fremdschlüssel eines einzelnen Objekts.
     */
    public static function objectStructure(string $schema, string $object): array
    {
        if (self::mode() !== 'sqlsrv') {
            throw new RuntimeException('Die Datenbankstruktur kann nur im Modus sqlsrv gelesen werden.');
        }
        $schema = trim($schema);
        $object = trim($object);
        if ($schema === '' || $object === '' || mb_strlen($schema) > 128 || mb_strlen($object) > 128) {
            throw new RuntimeException('Ungültiger Tabellen- oder Viewname.');
        }

        $pdo = self::pdo();
        $stmt = $pdo->prepare("
            SELECT o.object_id, s.name AS schema_name, o.name AS object_name,
                   CASE WHEN o.[type] = 'U' THEN 'TABLE' ELSE 'VIEW' END AS object_type
            FROM sys.objects o
            JOIN sys.schemas s ON s.schema_id = o.schema_id
            WHERE o.[type] IN ('U','V') AND o.is_ms_shipped = 0
              AND s.name = :schema_name AND o.name = :object_name
        ");
        $stmt->execute([':schema_name' => $schema, ':object_name' => $object]);
        $meta = $stmt->fetch();
        if (!$meta) {
            throw new RuntimeException('Tabelle oder View wurde nicht gefunden.');
        }
        $objectId = (int)$meta['object_id'];

        $columns = $pdo->query("
            SELECT
                c.column_id,
                c.name AS column_name,
                t.name AS data_type,
                c.max_length,
                c.[precision],
                c.scale,
                c.is_nullable,
                c.is_identity,
                dc.definition AS default_definition,
                CASE WHEN pk.column_id IS NULL THEN 0 ELSE 1 END AS is_primary_key
            FROM sys.columns c
            JOIN sys.types t ON t.user_type_id = c.user_type_id
            LEFT JOIN sys.default_constraints dc ON dc.object_id = c.default_object_id
            LEFT JOIN (
                SELECT ic.column_id
                FROM sys.indexes i
                JOIN sys.index_columns ic ON ic.object_id = i.object_id AND ic.index_id = i.index_id
                WHERE i.object_id = {$objectId} AND i.is_primary_key = 1
            ) pk ON pk.column_id = c.column_id
            WHERE c.object_id = {$objectId}
            ORDER BY c.column_id
        ")->fetchAll() ?: [];

        $relations = $pdo->query("
            SELECT
                fk.name AS constraint_name,
                CASE WHEN fkc.parent_object_id = {$objectId} THEN 'outbound' ELSE 'inbound' END AS direction,
                ps.name AS source_schema,
                po.name AS source_object,
                pc.name AS source_column,
                rs.name AS target_schema,
                ro.name AS target_object,
                rc.name AS target_column
            FROM sys.foreign_key_columns fkc
            JOIN sys.foreign_keys fk ON fk.object_id = fkc.constraint_object_id
            JOIN sys.objects po ON po.object_id = fkc.parent_object_id
            JOIN sys.schemas ps ON ps.schema_id = po.schema_id
            JOIN sys.columns pc ON pc.object_id = fkc.parent_object_id AND pc.column_id = fkc.parent_column_id
            JOIN sys.objects ro ON ro.object_id = fkc.referenced_object_id
            JOIN sys.schemas rs ON rs.schema_id = ro.schema_id
            JOIN sys.columns rc ON rc.object_id = fkc.referenced_object_id AND rc.column_id = fkc.referenced_column_id
            WHERE fkc.parent_object_id = {$objectId} OR fkc.referenced_object_id = {$objectId}
            ORDER BY direction DESC, fk.name, fkc.constraint_column_id
        ")->fetchAll() ?: [];

        unset($meta['object_id']);
        return ['meta' => $meta, 'columns' => $columns, 'relations' => $relations];
    }

    /**
     * Prüft die für den WeConnect-Abgleich erwarteten Quellobjekte und Spalten.
     */
    public static function referenceAnalysis(): array
    {
        if (self::mode() !== 'sqlsrv') {
            throw new RuntimeException('Die Referenzanalyse kann nur im Modus sqlsrv ausgeführt werden.');
        }

        $definitions = [
            'companies' => [
                'title' => 'Unternehmen',
                'object' => 'ADDRESS0',
                'target' => 'customers',
                'key' => 'TURNOVERTAXID → customers.uid_number; danach externe Kundennummern',
                'columns' => ['GWISCOMPANY','COMPNAME','TURNOVERTAXID','STREET1','COUNTRY1','ZIP1','TOWN1','S_SHIPPINGNET_KDNR','S_ID_SHIPPINGNET','S_TRANSLOG_KDNR','S_ID_TRANSLOGICA'],
            ],
            'contacts' => [
                'title' => 'Ansprechpartner',
                'object' => 'ADDRESS0',
                'target' => 'customer_contacts',
                'key' => 'Unternehmen + stabile externe Kontakt-ID; E-Mail nur als Prüfkriterium',
                'columns' => ['GWISCONTACT','COMPNAME','NAME','CHRISTIANNAME','MAILFIELDSTR1','PHONEFIELDSTR1','TURNOVERTAXID'],
            ],
            'revenues' => [
                'title' => 'Umsätze',
                'object' => 'S_UMSATZ0',
                'target' => 'revenue_facts über customer_external_ids',
                'key' => 'S_SOURCE + S_CUSTOMERNO; externe Adress-ID als zusätzliche Referenz',
                'columns' => ['S_SOURCE','S_CUSTOMERNO','S_KUNDE','S_TOTAL_SALES','S_ID_SHIPPINGNET_ADR','S_ID_TRANSLOGICA_ADR'],
            ],
        ];

        $pdo = self::pdo();
        $stmt = $pdo->query("
            SELECT s.name AS schema_name, o.name AS object_name, c.name AS column_name
            FROM sys.objects o
            JOIN sys.schemas s ON s.schema_id = o.schema_id
            JOIN sys.columns c ON c.object_id = o.object_id
            WHERE o.[type] IN ('U','V') AND o.is_ms_shipped = 0
              AND UPPER(o.name) IN ('ADDRESS0','S_UMSATZ0')
            ORDER BY CASE WHEN s.name = 'dbo' THEN 0 ELSE 1 END, s.name, o.name, c.column_id
        ");
        $objects = [];
        foreach (($stmt ? $stmt->fetchAll() : []) ?: [] as $row) {
            $key = strtoupper((string)$row['object_name']);
            if (!isset($objects[$key])) {
                $objects[$key] = [
                    'schema_name' => (string)$row['schema_name'],
                    'object_name' => (string)$row['object_name'],
                    'columns' => [],
                ];
            }
            if ($objects[$key]['schema_name'] !== (string)$row['schema_name']
                || $objects[$key]['object_name'] !== (string)$row['object_name']) {
                continue;
            }
            $objects[$key]['columns'][strtoupper((string)$row['column_name'])] = (string)$row['column_name'];
        }

        $result = [];
        foreach ($definitions as $code => $definition) {
            $source = $objects[strtoupper($definition['object'])] ?? null;
            $missing = [];
            $present = [];
            foreach ($definition['columns'] as $column) {
                if ($source !== null && isset($source['columns'][$column])) { $present[] = $column; }
                else { $missing[] = $column; }
            }
            $result[] = [
                'code' => $code,
                'title' => $definition['title'],
                'expected_object' => $definition['object'],
                'schema_name' => $source['schema_name'] ?? '',
                'object_name' => $source['object_name'] ?? '',
                'target' => $definition['target'],
                'key' => $definition['key'],
                'present_columns' => $present,
                'missing_columns' => $missing,
                'complete' => $source !== null && $missing === [],
            ];
        }
        return $result;
    }

    /**
     * Rein lesende Einzelkontrolle eines Unternehmens in MSSQL und WeConnect.
     * Gesucht wird in beiden Systemen; es werden keine Zuordnungen oder
     * technischen Prüfabschlüsse gespeichert.
     */
    public static function lookupCompanyComparison(PDO $localPdo, string $search, int $limit = 25): array
    {
        if (self::mode() !== 'sqlsrv') {
            throw new RuntimeException('Die Firmenkontrolle ist nur mit der direkten MSSQL-Verbindung (sqlsrv) verfügbar.');
        }
        $search = trim($search);
        if (mb_strlen($search, 'UTF-8') < 2) {
            throw new RuntimeException('Bitte mindestens zwei Zeichen eingeben.');
        }
        $limit = max(1, min(50, $limit));

        $customers = [];
        $uidMap = [];
        $nameMap = [];
        $externalMap = [];
        $localSearchIds = [];
        $numberNeedle = self::comparisonNumber($search);

        $customerStmt = $localPdo->query('SELECT id,main_customer_number,name,legal_name,uid_number,street,zip,city,country_code FROM customers ORDER BY name,id');
        foreach (($customerStmt ? $customerStmt->fetchAll() : []) ?: [] as $row) {
            $id = (int)($row['id'] ?? 0);
            if ($id < 1) { continue; }
            $customers[$id] = [
                'id'=>$id,
                'customer_number'=>(string)($row['main_customer_number'] ?? ''),
                'name'=>(string)($row['name'] ?? ''),
                'legal_name'=>(string)($row['legal_name'] ?? ''),
                'uid'=>(string)($row['uid_number'] ?? ''),
                'street'=>(string)($row['street'] ?? ''),
                'zip'=>(string)($row['zip'] ?? ''),
                'city'=>(string)($row['city'] ?? ''),
                'country'=>(string)($row['country_code'] ?? ''),
                'external'=>['shippingnet'=>[], 'translogica'=>[]],
            ];
            $uid = self::comparisonUid((string)($row['uid_number'] ?? ''));
            if ($uid !== '') { $uidMap[$uid][$id] = true; }
            foreach ([(string)($row['name'] ?? ''), (string)($row['legal_name'] ?? '')] as $name) {
                $nameKey = self::comparisonName($name);
                if ($nameKey !== '') { $nameMap[$nameKey][$id] = true; }
            }
            foreach (['main_customer_number','name','legal_name','uid_number'] as $field) {
                if (mb_stripos((string)($row[$field] ?? ''), $search, 0, 'UTF-8') !== false) {
                    $localSearchIds[$id] = true;
                    break;
                }
            }
        }

        try {
            $externalStmt = $localPdo->query("SELECT e.customer_id,e.source,e.source_customer_number,e.external_address_id,e.customer_address_id,COALESCE(NULLIF(a.label,''),NULLIF(a.name,''),'Hauptadresse') AS address_label FROM customer_external_ids e LEFT JOIN customer_addresses a ON a.id=e.customer_address_id WHERE e.is_active=1 AND e.source IN ('shippingnet','translogica') ORDER BY e.customer_id,e.source,e.id");
            foreach (($externalStmt ? $externalStmt->fetchAll() : []) ?: [] as $row) {
                $id = (int)($row['customer_id'] ?? 0);
                $source = strtolower((string)($row['source'] ?? ''));
                if (!isset($customers[$id]) || !isset($customers[$id]['external'][$source])) { continue; }
                $pair = [
                    'customer_number'=>trim((string)($row['source_customer_number'] ?? '')),
                    'address_id'=>trim((string)($row['external_address_id'] ?? '')),
                    'address_label'=>(string)($row['address_label'] ?? 'Hauptadresse'),
                ];
                $customers[$id]['external'][$source][] = $pair;
                foreach (['customer_number','address_id'] as $field) {
                    $number = self::comparisonNumber((string)$pair[$field]);
                    if ($number !== '') { $externalMap[$source][$field][$number][$id] = true; }
                    if ($numberNeedle !== '' && str_contains($number, $numberNeedle)) { $localSearchIds[$id] = true; }
                }
            }
        } catch (Throwable) {
            // Auch ältere Stände ohne externe ID-Tabelle bleiben nach UID/Name prüfbar.
        }

        $sourcePdo = self::pdo();
        $sourceObject = self::address0Metadata($sourcePdo);
        $quotedSchema = self::quoteSqlServerIdentifier((string)$sourceObject['schema_name']);
        $quotedObject = self::quoteSqlServerIdentifier((string)$sourceObject['object_name']);
        $like = '%'.$search.'%';
        $params = [
            ':company_search'=>$like, ':uid_search'=>$like,
            ':sn_customer_search'=>$like, ':sn_address_search'=>$like,
            ':tl_customer_search'=>$like, ':tl_address_search'=>$like,
        ];
        $sourcePredicates = [
            'COMPNAME LIKE :company_search',
            'TURNOVERTAXID LIKE :uid_search',
            'CONVERT(nvarchar(255),S_SHIPPINGNET_KDNR) LIKE :sn_customer_search',
            'CONVERT(nvarchar(255),S_ID_SHIPPINGNET) LIKE :sn_address_search',
            'CONVERT(nvarchar(255),S_TRANSLOG_KDNR) LIKE :tl_customer_search',
            'CONVERT(nvarchar(255),S_ID_TRANSLOGICA) LIKE :tl_address_search',
        ];
        $localLookupValues = [
            'company'=>[], 'uid'=>[], 'sn_customer'=>[], 'sn_address'=>[],
            'tl_customer'=>[], 'tl_address'=>[],
        ];
        foreach (array_slice(array_keys($localSearchIds), 0, 10) as $localId) {
            $localCustomer = $customers[(int)$localId] ?? null;
            if (!$localCustomer) { continue; }
            foreach (['name','legal_name'] as $field) {
                $value = trim((string)($localCustomer[$field] ?? ''));
                if ($value !== '') { $localLookupValues['company'][$value] = true; }
            }
            $uid = trim((string)($localCustomer['uid'] ?? ''));
            if ($uid !== '') { $localLookupValues['uid'][$uid] = true; }
            foreach ([
                ['shippingnet','sn_customer','customer_number'], ['shippingnet','sn_address','address_id'],
                ['translogica','tl_customer','customer_number'], ['translogica','tl_address','address_id'],
            ] as [$externalSource,$bucket,$field]) {
                foreach (($localCustomer['external'][$externalSource] ?? []) as $pair) {
                    $value = trim((string)($pair[$field] ?? ''));
                    if ($value !== '') { $localLookupValues[$bucket][$value] = true; }
                }
            }
        }
        foreach ([
            ['company','COMPNAME'], ['uid','TURNOVERTAXID'],
            ['sn_customer','CONVERT(nvarchar(255),S_SHIPPINGNET_KDNR)'],
            ['sn_address','CONVERT(nvarchar(255),S_ID_SHIPPINGNET)'],
            ['tl_customer','CONVERT(nvarchar(255),S_TRANSLOG_KDNR)'],
            ['tl_address','CONVERT(nvarchar(255),S_ID_TRANSLOGICA)'],
        ] as [$bucket,$column]) {
            $placeholders = [];
            foreach (array_slice(array_keys($localLookupValues[$bucket]), 0, 20) as $index => $value) {
                $placeholder = ':local_'.$bucket.'_'.$index;
                $placeholders[] = $placeholder;
                $params[$placeholder] = $value;
            }
            if ($placeholders) { $sourcePredicates[] = $column.' IN ('.implode(',', $placeholders).')'; }
        }
        $sql = "SELECT TOP ({$limit}) COMPNAME,TURNOVERTAXID,STREET1,COUNTRY1,ZIP1,TOWN1,
                    S_SHIPPINGNET_KDNR,S_ID_SHIPPINGNET,S_TRANSLOG_KDNR,S_ID_TRANSLOGICA
                FROM {$quotedSchema}.{$quotedObject}
                WHERE GWISCOMPANY=1 AND (".implode(' OR ', $sourcePredicates).")
                ORDER BY COMPNAME,TURNOVERTAXID";
        $sourceStmt = $sourcePdo->prepare($sql);
        $sourceStmt->execute($params);

        $rows = [];
        $matchedLocalIds = [];
        foreach (($sourceStmt->fetchAll() ?: []) as $sourceRow) {
            $candidateIds = [];
            $methods = [];
            foreach ([
                ['shippingnet','customer_number','S_SHIPPINGNET_KDNR','SN-Kundennummer'],
                ['shippingnet','address_id','S_ID_SHIPPINGNET','SN-Adressnummer'],
                ['translogica','customer_number','S_TRANSLOG_KDNR','TL-Kundennummer'],
                ['translogica','address_id','S_ID_TRANSLOGICA','TL-Adressnummer'],
            ] as [$source, $field, $sourceField, $label]) {
                $number = self::comparisonNumber((string)($sourceRow[$sourceField] ?? ''));
                if ($number === '') { continue; }
                foreach (array_keys($externalMap[$source][$field][$number] ?? []) as $id) {
                    $candidateIds[(int)$id] = true;
                    $methods[$label] = true;
                }
            }
            if (!$candidateIds) {
                $uid = self::comparisonUid((string)($sourceRow['TURNOVERTAXID'] ?? ''));
                foreach (array_keys($uidMap[$uid] ?? []) as $id) { $candidateIds[(int)$id] = true; }
                if ($candidateIds) { $methods['UID'] = true; }
            }
            if (!$candidateIds) {
                $name = self::comparisonName((string)($sourceRow['COMPNAME'] ?? ''));
                foreach (array_keys($nameMap[$name] ?? []) as $id) { $candidateIds[(int)$id] = true; }
                if ($candidateIds) { $methods['Firmenname'] = true; }
            }
            $targets = [];
            foreach (array_keys($candidateIds) as $id) {
                if (isset($customers[$id])) { $targets[] = $customers[$id]; $matchedLocalIds[$id] = true; }
            }
            $rows[] = [
                'status'=>count($targets) === 1 ? 'matched' : (count($targets) > 1 ? 'ambiguous' : 'mssql_only'),
                'match_method'=>implode(', ', array_keys($methods)),
                'mssql'=>[
                    'name'=>(string)($sourceRow['COMPNAME'] ?? ''),
                    'uid'=>(string)($sourceRow['TURNOVERTAXID'] ?? ''),
                    'street'=>(string)($sourceRow['STREET1'] ?? ''),
                    'zip'=>(string)($sourceRow['ZIP1'] ?? ''),
                    'city'=>(string)($sourceRow['TOWN1'] ?? ''),
                    'country'=>(string)($sourceRow['COUNTRY1'] ?? ''),
                    'sn_customer'=>(string)($sourceRow['S_SHIPPINGNET_KDNR'] ?? ''),
                    'sn_address'=>(string)($sourceRow['S_ID_SHIPPINGNET'] ?? ''),
                    'tl_customer'=>(string)($sourceRow['S_TRANSLOG_KDNR'] ?? ''),
                    'tl_address'=>(string)($sourceRow['S_ID_TRANSLOGICA'] ?? ''),
                ],
                'weconnect'=>$targets,
            ];
        }
        foreach (array_keys($localSearchIds) as $id) {
            if (isset($matchedLocalIds[$id]) || !isset($customers[$id]) || count($rows) >= $limit) { continue; }
            $rows[] = ['status'=>'weconnect_only','match_method'=>'Suche in WeConnect','mssql'=>null,'weconnect'=>[$customers[$id]]];
        }

        return [
            'search'=>$search,
            'source_object'=>(string)$sourceObject['schema_name'].'.'.(string)$sourceObject['object_name'],
            'rows'=>$rows,
            'limit'=>$limit,
        ];
    }

    /**
     * Vergleicht CAS-Firmenadressen aus ADDRESS0 mit den WeConnect-Stammdaten und
     * speichert für vollständig geprüfte Zuordnungen einen technischen Abschluss.
     */
    public static function compareAddresses(PDO $localPdo, int $limit = 250, string $search = '', string $status = 'all', bool $includeUnassigned = true): array
    {
        if (self::mode() !== 'sqlsrv') {
            throw new RuntimeException('Der Adress-Abgleich kann nur im Modus sqlsrv ausgeführt werden.');
        }
        $limit = max(25, min(2500, $limit));
        $search = trim($search);
        $allowedStatuses = ['all','exact','deviation','not_found','missing_uid','ambiguous'];
        $status = in_array($status, $allowedStatuses, true) ? $status : 'all';

        self::ensureAddressCompletionSchema($localPdo);
        self::ensureAddressNumberErrorSchema($localPdo);
        $completedSourceRecords = [];
        $completionStmt = $localPdo->query('SELECT source_record_key,customer_id,source_snapshot_hash FROM mssql_address_completions');
        foreach (($completionStmt ? $completionStmt->fetchAll() : []) ?: [] as $completionRow) {
            $completionKey = trim((string)($completionRow['source_record_key'] ?? ''));
            if ($completionKey === '') { continue; }
            $completedSourceRecords[$completionKey] = [
                'customer_id'=>(int)($completionRow['customer_id'] ?? 0),
                'source_snapshot_hash'=>(string)($completionRow['source_snapshot_hash'] ?? ''),
            ];
        }

        $localCustomers = [];
        $localByUid = [];
        $localByUidCore = [];
        $stmt = $localPdo->query('SELECT id,name,uid_number,street,zip,city,country_code,parent_customer_id FROM customers ORDER BY id');
        foreach (($stmt ? $stmt->fetchAll() : []) ?: [] as $row) {
            $customerId = (int)($row['id'] ?? 0);
            if ($customerId < 1) { continue; }
            $entry = [
                'id' => $customerId,
                'name' => (string)($row['name'] ?? ''),
                'uid' => self::comparisonUid((string)($row['uid_number'] ?? '')),
                'parent_customer_id' => (int)($row['parent_customer_id'] ?? 0),
                'addresses' => [[
                    'id' => null,
                    'label' => 'Hauptadresse',
                    'street' => (string)($row['street'] ?? ''),
                    'zip' => (string)($row['zip'] ?? ''),
                    'city' => (string)($row['city'] ?? ''),
                    'country' => (string)($row['country_code'] ?? ''),
                ]],
            ];
            $localCustomers[$customerId] = $entry;
            if ($entry['uid'] !== '') {
                $localByUid[$entry['uid']][] = $customerId;
                $uidCore = self::comparisonUidCore((string)($row['uid_number'] ?? ''));
                if ($uidCore !== '') { $localByUidCore[$uidCore][$customerId] = true; }
            }
        }

        try {
            $addressStmt = $localPdo->query('SELECT id,customer_id,label,name,street,zip,city,country_code FROM customer_addresses ORDER BY customer_id,id');
            foreach (($addressStmt ? $addressStmt->fetchAll() : []) ?: [] as $row) {
                $customerId = (int)($row['customer_id'] ?? 0);
                if (!isset($localCustomers[$customerId])) { continue; }
                $localCustomers[$customerId]['addresses'][] = [
                    'id' => (int)($row['id'] ?? 0),
                    'label' => trim((string)($row['label'] ?? '')) ?: (trim((string)($row['name'] ?? '')) ?: 'Weitere Adresse'),
                    'street' => (string)($row['street'] ?? ''),
                    'zip' => (string)($row['zip'] ?? ''),
                    'city' => (string)($row['city'] ?? ''),
                    'country' => (string)($row['country_code'] ?? ''),
                ];
            }
        } catch (Throwable) {
            // Ältere Datenbankstände ohne customer_addresses bleiben prüfbar.
        }

        $localByFingerprint = [];
        foreach ($localCustomers as $customerId => $customer) {
            $nameKey = self::comparisonName((string)($customer['name'] ?? ''));
            if ($nameKey === '') { continue; }
            foreach (($customer['addresses'] ?? []) as $address) {
                $addressKey = self::comparisonAddressKey($address);
                if ($addressKey !== '') { $localByFingerprint[$nameKey.'|'.$addressKey][(int)$customerId] = true; }
            }
        }

        $externalMap = [];
        $externalFieldMap = [];
        $localExternalByCustomer = [];
        $localExternalByAddress = [];
        $casRecordMap = [];
        try {
            $externalStmt = $localPdo->query("SELECT source,source_customer_number,external_address_id,customer_id,customer_address_id FROM customer_external_ids WHERE is_active=1 AND source IN ('shippingnet','translogica','cas_address0')");
            foreach (($externalStmt ? $externalStmt->fetchAll() : []) ?: [] as $row) {
                $source = strtolower(trim((string)($row['source'] ?? '')));
                $customerId = (int)($row['customer_id'] ?? 0);
                if (!isset($localCustomers[$customerId])) { continue; }
                if ($source === 'cas_address0') {
                    $recordKey = trim((string)($row['external_address_id'] ?? ''));
                    if ($recordKey !== '') { $casRecordMap[$recordKey][$customerId] = true; }
                    continue;
                }
                foreach (['source_customer_number','external_address_id'] as $field) {
                    $rawNumber = trim((string)($row[$field] ?? ''));
                    $number = self::comparisonNumber($rawNumber);
                    if ($number !== '') {
                        $externalMap[$source][$number][$customerId] = true;
                        $externalFieldMap[$source][$field][$number][$customerId] = true;
                        $bucket = $field === 'source_customer_number' ? 'customer_numbers' : 'address_ids';
                        $localExternalByCustomer[$customerId][$source][$bucket][$number] = $rawNumber;
                        $addressBucket = $row['customer_address_id'] !== null ? 'id:'.(int)$row['customer_address_id'] : 'main';
                        $localExternalByAddress[$customerId][$addressBucket][$source][$bucket][$number] = $rawNumber;
                    }
                }
                if (in_array($source, ['shippingnet','translogica'], true)) {
                    $addressBucket = $row['customer_address_id'] !== null ? 'id:'.(int)$row['customer_address_id'] : 'main';
                    $localExternalByAddress[$customerId][$addressBucket][$source]['pairs'][] = [
                        'customer_number'=>trim((string)($row['source_customer_number'] ?? '')),
                        'address_id'=>trim((string)($row['external_address_id'] ?? '')),
                    ];
                }
            }
        } catch (Throwable) {
            // Der UID-Abgleich funktioniert auch ohne externe Zuordnungstabelle.
        }

        $sourcePdo = self::pdo();
        $sourceObject = self::address0Metadata($sourcePdo);
        $quotedSchema = self::quoteSqlServerIdentifier((string)$sourceObject['schema_name']);
        $quotedObject = self::quoteSqlServerIdentifier((string)$sourceObject['object_name']);
        $pkSelect = ($sourceObject['primary_key_column'] ?? '') !== ''
            ? ',CONVERT(varchar(190),CONVERT(varbinary(95),'.self::quoteSqlServerIdentifier((string)$sourceObject['primary_key_column']).'),2) AS __SOURCE_RECORD_ID'
            : ',CAST(NULL AS nvarchar(1)) AS __SOURCE_RECORD_ID';

        $sql = "SELECT
                    COMPNAME,TURNOVERTAXID,STREET1,COUNTRY1,ZIP1,TOWN1,
                    S_SHIPPINGNET_KDNR,S_ID_SHIPPINGNET,S_TRANSLOG_KDNR,S_ID_TRANSLOGICA{$pkSelect}
                FROM {$quotedSchema}.{$quotedObject}
                WHERE GWISCOMPANY = 1";
        $params = [];
        if ($search !== '') {
            $sql .= ' AND (COMPNAME LIKE :company_search OR TURNOVERTAXID LIKE :uid_search)';
            $params = [':company_search' => '%'.$search.'%', ':uid_search' => '%'.$search.'%'];
        }
        $sql .= ' ORDER BY COMPNAME, TURNOVERTAXID';
        $sourceStmt = $sourcePdo->prepare($sql);
        $sourceStmt->execute($params);

        $summary = ['scanned'=>0, 'checked'=>0, 'exact'=>0, 'deviation'=>0, 'not_found'=>0, 'missing_uid'=>0, 'ambiguous'=>0];
        $rows = [];
        while (($sourceRow = $sourceStmt->fetch()) !== false) {
            $summary['scanned']++;
            $uid = self::comparisonUid((string)($sourceRow['TURNOVERTAXID'] ?? ''));
            $sourceAddress = [
                'street' => (string)($sourceRow['STREET1'] ?? ''),
                'zip' => (string)($sourceRow['ZIP1'] ?? ''),
                'city' => (string)($sourceRow['TOWN1'] ?? ''),
                'country' => (string)($sourceRow['COUNTRY1'] ?? ''),
            ];
            $sourceRecordKey = self::address0RecordKey($sourceRow, (string)($sourceObject['primary_key_column'] ?? ''), $uid, $sourceAddress);
            $sourceSnapshotHash = self::addressCompletionSnapshotHash($uid, $sourceAddress, $sourceRow);
            $completedSourceRecord = $completedSourceRecords[$sourceRecordKey] ?? null;
            if (is_array($completedSourceRecord)
                && (int)($completedSourceRecord['customer_id'] ?? 0) > 0
                && hash_equals((string)($completedSourceRecord['source_snapshot_hash'] ?? ''), $sourceSnapshotHash)) {
                $summary['checked']++;
                continue;
            }
            $candidateIds = array_keys($casRecordMap[$sourceRecordKey] ?? []);
            $matchMethod = $candidateIds ? 'gespeicherte MSSQL-Zuordnung' : '';

            if (!$candidateIds) {
                $candidateIds = $uid !== '' ? array_values(array_unique($localByUid[$uid] ?? [])) : [];
                if ($candidateIds) { $matchMethod = 'UID'; }
            }

            if (!$candidateIds) {
                $uidCore = self::comparisonUidCore((string)($sourceRow['TURNOVERTAXID'] ?? ''));
                $coreCandidateIds = $uidCore !== '' ? array_keys($localByUidCore[$uidCore] ?? []) : [];
                if (count($coreCandidateIds) === 1) {
                    $candidateIds = $coreCandidateIds;
                    $matchMethod = 'UID-Zahlenteil';
                }
            }

            if (!$candidateIds) {
                $fingerprint = self::comparisonName((string)($sourceRow['COMPNAME'] ?? '')).'|'.self::comparisonAddressKey($sourceAddress);
                $fingerprintCandidateIds = !str_ends_with($fingerprint, '|') ? array_keys($localByFingerprint[$fingerprint] ?? []) : [];
                if (count($fingerprintCandidateIds) === 1) {
                    $candidateIds = $fingerprintCandidateIds;
                    $matchMethod = 'Firmenname + Adresse';
                }
            }

            if (!$candidateIds) {
                $externalIds = [];
                foreach ([
                    ['shippingnet','S_SHIPPINGNET_KDNR'], ['shippingnet','S_ID_SHIPPINGNET'],
                    ['translogica','S_TRANSLOG_KDNR'], ['translogica','S_ID_TRANSLOGICA'],
                ] as [$source, $field]) {
                    $number = self::comparisonNumber((string)($sourceRow[$field] ?? ''));
                    foreach (array_keys($externalMap[$source][$number] ?? []) as $customerId) { $externalIds[(int)$customerId] = true; }
                }
                $candidateIds = array_keys($externalIds);
                if ($candidateIds) { $matchMethod = 'externe Nummer'; }
            }

            $rowStatus = 'not_found';
            $target = null;
            $matchedAddress = null;
            $differences = [];
            if (!$candidateIds) {
                $rowStatus = $uid === '' ? 'missing_uid' : 'not_found';
            } elseif (count($candidateIds) > 1) {
                $rowStatus = 'ambiguous';
            } else {
                $target = $localCustomers[(int)$candidateIds[0]] ?? null;
                if ($target === null) {
                    $rowStatus = 'not_found';
                } else {
                    $sourceAddressKey = self::comparisonAddressKey($sourceAddress);
                    foreach ($target['addresses'] as $targetAddress) {
                        if ($sourceAddressKey !== '' && self::comparisonAddressKey($targetAddress) === $sourceAddressKey) {
                            $matchedAddress = $targetAddress;
                            break;
                        }
                    }
                    if ($matchedAddress !== null) {
                        $rowStatus = 'exact';
                    } else {
                        $rowStatus = 'deviation';
                        $comparisonAddress = $target['addresses'][0] ?? [];
                        foreach ([
                            'street' => 'Straße', 'zip' => 'PLZ', 'city' => 'Ort', 'country' => 'Land',
                        ] as $field => $label) {
                            if (self::comparisonAddressPart($field, (string)($sourceAddress[$field] ?? ''))
                                !== self::comparisonAddressPart($field, (string)($comparisonAddress[$field] ?? ''))) {
                                $differences[] = $label;
                            }
                        }
                    }
                }
            }

            $targetAddress = $matchedAddress ?? ($target['addresses'][0] ?? null);
            $mainAddress = $target['addresses'][0] ?? null;
            $targetCustomerId = (int)($target['id'] ?? 0);
            $sourceAddressKey = self::comparisonAddressKey($sourceAddress);
            $mainAddressKey = is_array($mainAddress) ? self::comparisonAddressKey($mainAddress) : '';
            $branchCandidate = $target !== null
                && $matchedAddress === null
                && $sourceAddressKey !== ''
                && $mainAddressKey !== ''
                && $sourceAddressKey !== $mainAddressKey;
            $targetAddressBucket = null;
            if ($matchedAddress !== null) {
                $targetAddressBucket = !empty($matchedAddress['id']) ? 'id:'.(int)$matchedAddress['id'] : 'main';
            }
            $targetExternalValues = $targetAddressBucket !== null
                ? ($localExternalByAddress[$targetCustomerId][$targetAddressBucket] ?? [])
                : [];
            $translogicaSourceAddressId = trim((string)($sourceRow['S_ID_TRANSLOGICA'] ?? ''));
            $translogicaSourceAddressKey = self::comparisonNumber($translogicaSourceAddressId);
            $translogicaMatchingPairs = $translogicaSourceAddressKey !== ''
                ? array_values(array_filter($targetExternalValues['translogica']['pairs'] ?? [], static fn(array $pair): bool =>
                    self::comparisonNumber((string)($pair['address_id'] ?? '')) === $translogicaSourceAddressKey
                ))
                : [];
            $translogicaCustomerNumbersForComparison = $translogicaSourceAddressKey !== ''
                ? array_values(array_filter(array_map(static fn(array $pair): string => (string)($pair['customer_number'] ?? ''), $translogicaMatchingPairs), static fn(string $value): bool => trim($value) !== ''))
                : array_values($targetExternalValues['translogica']['customer_numbers'] ?? []);
            $translogicaAddressIdsForComparison = $translogicaSourceAddressKey !== '' && !$translogicaMatchingPairs
                ? []
                : array_values($targetExternalValues['translogica']['address_ids'] ?? []);
            $externalComparisons = [
                self::comparisonExternalValue('Shipping.net Kundennummer', (string)($sourceRow['S_SHIPPINGNET_KDNR'] ?? ''), array_values($targetExternalValues['shippingnet']['customer_numbers'] ?? []), $targetCustomerId > 0),
                self::comparisonExternalValue('Shipping.net Adress-ID', (string)($sourceRow['S_ID_SHIPPINGNET'] ?? ''), array_values($targetExternalValues['shippingnet']['address_ids'] ?? []), $targetCustomerId > 0),
                self::comparisonExternalValue('Translogica Kundennummer', (string)($sourceRow['S_TRANSLOG_KDNR'] ?? ''), $translogicaCustomerNumbersForComparison, $targetCustomerId > 0),
                self::comparisonExternalValue('Translogica Adress-ID', $translogicaSourceAddressId, $translogicaAddressIdsForComparison, $targetCustomerId > 0),
            ];
            $externalOwnerDefinitions = [
                ['shippingnet', 'source_customer_number', 'S_SHIPPINGNET_KDNR'],
                ['shippingnet', 'external_address_id', 'S_ID_SHIPPINGNET'],
                ['translogica', 'source_customer_number', 'S_TRANSLOG_KDNR'],
                ['translogica', 'external_address_id', 'S_ID_TRANSLOGICA'],
            ];
            foreach ($externalOwnerDefinitions as $externalIndex => [$externalSource, $targetExternalField, $externalField]) {
                $externalNumber = self::comparisonNumber((string)($sourceRow[$externalField] ?? ''));
                $conflictingCustomers = [];
                foreach (array_keys($externalFieldMap[$externalSource][$targetExternalField][$externalNumber] ?? []) as $ownerCustomerId) {
                    $ownerCustomerId = (int)$ownerCustomerId;
                    if ($ownerCustomerId < 1 || $ownerCustomerId === $targetCustomerId) { continue; }
                    $conflictingCustomers[] = [
                        'id' => $ownerCustomerId,
                        'name' => (string)($localCustomers[$ownerCustomerId]['name'] ?? ('Kunde #'.$ownerCustomerId)),
                    ];
                }
                $externalComparisons[$externalIndex]['conflicting_customers'] = $conflictingCustomers;
            }

            if ($targetCustomerId > 0 && $matchedAddress !== null) {
                self::syncAddressNumberError(
                    $localPdo,
                    $sourceRecordKey,
                    'shippingnet',
                    $targetCustomerId,
                    !empty($matchedAddress['id']) ? (int)$matchedAddress['id'] : null,
                    (string)($sourceRow['COMPNAME'] ?? ''),
                    $externalComparisons[0]
                );
                self::syncAddressNumberError(
                    $localPdo,
                    $sourceRecordKey,
                    'translogica',
                    $targetCustomerId,
                    !empty($matchedAddress['id']) ? (int)$matchedAddress['id'] : null,
                    (string)($sourceRow['COMPNAME'] ?? ''),
                    $externalComparisons[2]
                );
            }

            // Eine bewusst gespeicherte CAS-Zuordnung gilt als abschliessend geprueft,
            // sobald fuer jedes in MSSQL belegte relevante Feld auch in WeConnect ein
            // Wert vorhanden ist. Abweichende, aber bereits vorhandene Werte werden
            // nicht ueberschrieben und muessen danach nicht wiederholt angezeigt werden.
            $mappingSaved = $target !== null && isset($casRecordMap[$sourceRecordKey][(int)$target['id']]);
            $allRelevantFieldsPresent = $mappingSaved && $matchedAddress !== null;
            if ($allRelevantFieldsPresent && $uid !== '' && trim((string)($target['uid'] ?? '')) === '') {
                $allRelevantFieldsPresent = false;
            }
            if ($allRelevantFieldsPresent) {
                foreach (['street','zip','city','country'] as $field) {
                    if (trim((string)($sourceAddress[$field] ?? '')) !== ''
                        && trim((string)($targetAddress[$field] ?? '')) === '') {
                        $allRelevantFieldsPresent = false;
                        break;
                    }
                }
            }
            if ($allRelevantFieldsPresent) {
                foreach ($externalComparisons as $externalComparison) {
                    if (in_array(($externalComparison['status'] ?? ''), ['missing_in_weconnect','different'], true)) {
                        $allRelevantFieldsPresent = false;
                        break;
                    }
                }
            }
            if ($allRelevantFieldsPresent) {
                self::markAddressCompleted($localPdo, $sourceRecordKey, (int)$target['id'], $sourceSnapshotHash);
                $summary['checked']++;
                continue;
            }

            $summary[$rowStatus]++;
            if ($status !== 'all' && $status !== $rowStatus) { continue; }
            if (!$includeUnassigned && $targetCustomerId < 1) { continue; }
            $fillableFields = [];
            $blockedFields = [];
            if ($branchCandidate) { $fillableFields[] = 'Niederlassungsadresse'; }
            if ($target !== null
                && $uid !== ''
                && self::comparisonUid((string)($target['uid'] ?? '')) === $uid
                && ($matchedAddress === null || empty($matchedAddress['id']))
                && is_array($mainAddress)) {
                foreach (['street'=>'Straße','zip'=>'PLZ','city'=>'Ort','country'=>'Land'] as $field => $label) {
                    if (trim((string)($mainAddress[$field] ?? '')) === '' && trim((string)($sourceAddress[$field] ?? '')) !== '') {
                        $fillableFields[] = $label;
                    }
                }
            }
            if ($target !== null && in_array($matchMethod, ['gespeicherte MSSQL-Zuordnung','UID','UID-Zahlenteil','Firmenname + Adresse','externe Nummer'], true)) {
                foreach ($externalComparisons as $externalComparison) {
                    if (($externalComparison['status'] ?? '') === 'missing_in_weconnect') {
                        if (!empty($externalComparison['conflicting_customers'])) {
                            $blockedFields[] = (string)$externalComparison['label'];
                        } else {
                            $fillableFields[] = (string)$externalComparison['label'];
                        }
                    }
                }
            }
            $rows[] = [
                'status' => $rowStatus,
                'source_name' => (string)($sourceRow['COMPNAME'] ?? ''),
                'source_company_raw' => (string)($sourceRow['COMPNAME'] ?? ''),
                'source_record_key' => $sourceRecordKey,
                'source_record_key_type' => ($sourceObject['primary_key_column'] ?? '') !== '' ? 'Primärschlüssel' : 'Datensatz-Fingerabdruck',
                'mapping_saved' => $mappingSaved,
                'source_uid' => $uid,
                'source_uid_raw' => (string)($sourceRow['TURNOVERTAXID'] ?? ''),
                'source_address_hash' => self::comparisonSourceAddressHash($uid, $sourceAddress),
                'source_address' => self::comparisonAddressLabel($sourceAddress),
                'shippingnet_customer_number' => trim((string)($sourceRow['S_SHIPPINGNET_KDNR'] ?? '')),
                'shippingnet_address_id' => trim((string)($sourceRow['S_ID_SHIPPINGNET'] ?? '')),
                'translogica_customer_number' => trim((string)($sourceRow['S_TRANSLOG_KDNR'] ?? '')),
                'translogica_address_id' => trim((string)($sourceRow['S_ID_TRANSLOGICA'] ?? '')),
                'external_comparisons' => $externalComparisons,
                'customer_id' => (int)($target['id'] ?? 0),
                'customer_name' => (string)($target['name'] ?? ''),
                'customer_parent_id' => (int)($target['parent_customer_id'] ?? 0),
                'customer_address_id' => !empty($targetAddress['id']) ? (int)$targetAddress['id'] : null,
                'target_address' => is_array($targetAddress) ? self::comparisonAddressLabel($targetAddress) : '',
                'target_address_label' => (string)($targetAddress['label'] ?? ''),
                'match_method' => $matchMethod,
                'name_matches' => $target !== null && self::comparisonName((string)($sourceRow['COMPNAME'] ?? '')) === self::comparisonName((string)($target['name'] ?? '')),
                'differences' => $differences,
                'candidate_count' => count($candidateIds),
                'fillable_fields' => $fillableFields,
                'blocked_fields' => $blockedFields,
                'branch_candidate' => $branchCandidate,
            ];
            if (count($rows) >= $limit) { break; }
        }

        return [
            'summary' => $summary,
            'rows' => $rows,
            'limit' => $limit,
            'search' => $search,
            'status' => $status,
            'source_object' => (string)$sourceObject['schema_name'].'.'.(string)$sourceObject['object_name'],
        ];
    }

    private static function ensureAddressCompletionSchema(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS mssql_address_completions (
            source_record_key VARCHAR(190) NOT NULL,
            customer_id BIGINT UNSIGNED NOT NULL,
            source_snapshot_hash CHAR(64) NOT NULL,
            completed_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (source_record_key),
            KEY idx_mssql_address_completions_customer (customer_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    private static function ensureAddressNumberErrorSchema(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS mssql_address_number_errors (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            source_record_key VARCHAR(190) NOT NULL,
            source VARCHAR(30) NOT NULL,
            customer_id BIGINT UNSIGNED NOT NULL,
            customer_address_id BIGINT UNSIGNED NULL,
            source_customer_name VARCHAR(255) NULL,
            mssql_customer_number VARCHAR(190) NOT NULL,
            weconnect_customer_numbers TEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'open',
            first_detected_at DATETIME NOT NULL,
            last_detected_at DATETIME NOT NULL,
            resolved_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_mssql_address_number_error (source_record_key,source),
            KEY idx_mssql_address_number_error_status (status,last_detected_at),
            KEY idx_mssql_address_number_error_customer (customer_id,customer_address_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    private static function syncAddressNumberError(PDO $pdo, string $recordKey, string $source, int $customerId, ?int $customerAddressId, string $sourceCustomerName, array $comparison): void
    {
        if ($recordKey === '' || $customerId < 1 || !in_array($source, ['shippingnet','translogica'], true)) { return; }
        if (($comparison['status'] ?? '') === 'different') {
            $stmt = $pdo->prepare("INSERT INTO mssql_address_number_errors
                (source_record_key,source,customer_id,customer_address_id,source_customer_name,mssql_customer_number,weconnect_customer_numbers,status,first_detected_at,last_detected_at,resolved_at)
                VALUES (:source_record_key,:source,:customer_id,:customer_address_id,:source_customer_name,:mssql_customer_number,:weconnect_customer_numbers,'open',NOW(),NOW(),NULL)
                ON DUPLICATE KEY UPDATE customer_id=VALUES(customer_id),customer_address_id=VALUES(customer_address_id),source_customer_name=VALUES(source_customer_name),mssql_customer_number=VALUES(mssql_customer_number),weconnect_customer_numbers=VALUES(weconnect_customer_numbers),status='open',last_detected_at=NOW(),resolved_at=NULL");
            $stmt->execute([
                ':source_record_key'=>$recordKey,
                ':source'=>$source,
                ':customer_id'=>$customerId,
                ':customer_address_id'=>$customerAddressId,
                ':source_customer_name'=>trim($sourceCustomerName) !== '' ? trim($sourceCustomerName) : null,
                ':mssql_customer_number'=>(string)($comparison['source_value'] ?? ''),
                ':weconnect_customer_numbers'=>implode(', ', array_map('strval', $comparison['weconnect_values'] ?? [])),
            ]);
            return;
        }
        $stmt = $pdo->prepare("UPDATE mssql_address_number_errors SET status='resolved',resolved_at=NOW(),last_detected_at=NOW() WHERE source_record_key=:source_record_key AND source=:source AND status='open'");
        $stmt->execute([':source_record_key'=>$recordKey, ':source'=>$source]);
    }

    public static function recentAddressNumberErrors(PDO $pdo, int $limit = 100): array
    {
        self::ensureAddressNumberErrorSchema($pdo);
        $limit = max(1, min(500, $limit));
        $stmt = $pdo->query("SELECT e.*,c.name AS customer_name,ca.label AS address_label,ca.name AS address_name
            FROM mssql_address_number_errors e
            LEFT JOIN customers c ON c.id=e.customer_id
            LEFT JOIN customer_addresses ca ON ca.id=e.customer_address_id
            ORDER BY (e.status='open') DESC,e.last_detected_at DESC,e.id DESC LIMIT ".$limit);
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }

    private static function addressCompletionSnapshotHash(string $uid, array $address, array $sourceRow): string
    {
        $snapshot = [
            'uid'=>self::comparisonUid($uid),
            'street'=>self::comparisonAddressPart('street', (string)($address['street'] ?? '')),
            'zip'=>self::comparisonAddressPart('zip', (string)($address['zip'] ?? '')),
            'city'=>self::comparisonAddressPart('city', (string)($address['city'] ?? '')),
            'country'=>self::comparisonAddressPart('country', (string)($address['country'] ?? '')),
            'shippingnet_customer_number'=>self::comparisonNumber((string)($sourceRow['S_SHIPPINGNET_KDNR'] ?? '')),
            'shippingnet_address_id'=>self::comparisonNumber((string)($sourceRow['S_ID_SHIPPINGNET'] ?? '')),
            'translogica_customer_number'=>self::comparisonNumber((string)($sourceRow['S_TRANSLOG_KDNR'] ?? '')),
            'translogica_address_id'=>self::comparisonNumber((string)($sourceRow['S_ID_TRANSLOGICA'] ?? '')),
        ];
        return hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: serialize($snapshot));
    }

    private static function markAddressCompleted(PDO $pdo, string $recordKey, int $customerId, string $snapshotHash): void
    {
        if ($recordKey === '' || $customerId < 1 || !preg_match('/^[a-f0-9]{64}$/', $snapshotHash)) { return; }
        $stmt = $pdo->prepare("INSERT INTO mssql_address_completions (source_record_key,customer_id,source_snapshot_hash,completed_at,updated_at) VALUES (:source_record_key,:customer_id,:source_snapshot_hash,NOW(),NOW()) ON DUPLICATE KEY UPDATE customer_id=VALUES(customer_id),source_snapshot_hash=VALUES(source_snapshot_hash),completed_at=NOW(),updated_at=NOW()");
        $stmt->execute([':source_record_key'=>$recordKey,':customer_id'=>$customerId,':source_snapshot_hash'=>$snapshotHash]);
    }

    /**
     * Ergänzt ausschließlich leere Hauptadressfelder eines eindeutig per UID
     * zugeordneten WeConnect-Kunden. Vorhandene Inhalte werden nicht ersetzt.
     */
    public static function fillMissingAddressData(PDO $localPdo, int $customerId, string $sourceCompanyRaw, string $sourceUidRaw, string $sourceAddressHash, string $sourceRecordKey, int $userId, bool $mappingOnly = false): array
    {
        if (self::mode() !== 'sqlsrv') {
            throw new RuntimeException('Die Datenübernahme kann nur im Modus sqlsrv ausgeführt werden.');
        }
        $sourceCompanyRaw = (string)$sourceCompanyRaw;
        $sourceUidRaw = trim($sourceUidRaw);
        $sourceUid = self::comparisonUid($sourceUidRaw);
        if ($customerId < 1 || trim($sourceCompanyRaw) === '' || !preg_match('/^[a-f0-9]{64}$/', $sourceAddressHash)
            || !preg_match('/^(pk|fp):[a-f0-9]{64}$/', $sourceRecordKey)) {
            throw new RuntimeException('Die ausgewählte MSSQL-Adresse ist ungültig.');
        }

        $sourcePdo = self::pdo();
        $sourceObject = self::address0Metadata($sourcePdo);
        $quotedSchema = self::quoteSqlServerIdentifier((string)$sourceObject['schema_name']);
        $quotedObject = self::quoteSqlServerIdentifier((string)$sourceObject['object_name']);
        $pkSelect = ($sourceObject['primary_key_column'] ?? '') !== ''
            ? ',CONVERT(varchar(190),CONVERT(varbinary(95),'.self::quoteSqlServerIdentifier((string)$sourceObject['primary_key_column']).'),2) AS __SOURCE_RECORD_ID'
            : ',CAST(NULL AS nvarchar(1)) AS __SOURCE_RECORD_ID';
        $sourceStmt = $sourcePdo->prepare("SELECT COMPNAME,TURNOVERTAXID,STREET1,COUNTRY1,ZIP1,TOWN1,S_SHIPPINGNET_KDNR,S_ID_SHIPPINGNET,S_TRANSLOG_KDNR,S_ID_TRANSLOGICA{$pkSelect} FROM {$quotedSchema}.{$quotedObject} WHERE GWISCOMPANY = 1 AND COMPNAME = :source_company ORDER BY TURNOVERTAXID");
        $sourceStmt->execute([':source_company' => $sourceCompanyRaw]);
        $selectedSource = null;
        $selectedSourceFallback = null;
        foreach (($sourceStmt->fetchAll() ?: []) as $sourceRow) {
            $address = [
                'street' => (string)($sourceRow['STREET1'] ?? ''),
                'zip' => (string)($sourceRow['ZIP1'] ?? ''),
                'city' => (string)($sourceRow['TOWN1'] ?? ''),
                'country' => (string)($sourceRow['COUNTRY1'] ?? ''),
            ];
            $rowUid = self::comparisonUid((string)($sourceRow['TURNOVERTAXID'] ?? ''));
            $addressMatches = hash_equals($sourceAddressHash, self::comparisonSourceAddressHash($rowUid, $address));
            $recordMatches = hash_equals($sourceRecordKey, self::address0RecordKey($sourceRow, (string)($sourceObject['primary_key_column'] ?? ''), $rowUid, $address));
            if (self::comparisonName((string)($sourceRow['COMPNAME'] ?? '')) !== self::comparisonName($sourceCompanyRaw)) {
                continue;
            }
            if ($recordMatches) {
                $selectedSource = ['row' => $sourceRow, 'address' => $address, 'uid' => $rowUid];
                break;
            }
            if ($addressMatches && $selectedSourceFallback === null) {
                $selectedSourceFallback = ['row' => $sourceRow, 'address' => $address, 'uid' => $rowUid];
            }
        }
        $selectedSource ??= $selectedSourceFallback;
        if ($selectedSource === null) {
            throw new RuntimeException('Die ausgewählte Adresse wurde in MSSQL nicht mehr unverändert gefunden. Bitte den Test neu ausführen.');
        }
        $sourceUid = (string)($selectedSource['uid'] ?? $sourceUid);

        $localPdo->beginTransaction();
        try {
            $customerStmt = $localPdo->prepare('SELECT id,name,uid_number,street,zip,city,country_code FROM customers WHERE id=:id FOR UPDATE');
            $customerStmt->execute([':id' => $customerId]);
            $before = $customerStmt->fetch();
            if (!$before) { throw new RuntimeException('Der WeConnect-Kunde wurde nicht gefunden.'); }
            $uidStmt = $localPdo->query("SELECT id,uid_number FROM customers WHERE uid_number IS NOT NULL AND TRIM(uid_number)<>''");
            $uidCustomerIds = [];
            $uidCoreCustomerIds = [];
            foreach (($uidStmt ? $uidStmt->fetchAll() : []) ?: [] as $uidRow) {
                if (self::comparisonUid((string)($uidRow['uid_number'] ?? '')) === $sourceUid) {
                    $uidCustomerIds[(int)$uidRow['id']] = true;
                }
                $rowUidCore = self::comparisonUidCore((string)($uidRow['uid_number'] ?? ''));
                $sourceUidCore = self::comparisonUidCore($sourceUidRaw);
                if ($sourceUidCore !== '' && $rowUidCore === $sourceUidCore) {
                    $uidCoreCustomerIds[(int)$uidRow['id']] = true;
                }
            }
            $matchedByUid = $sourceUid !== '' && count($uidCustomerIds) === 1 && isset($uidCustomerIds[$customerId]);
            $matchedByUidCore = !$matchedByUid && count($uidCoreCustomerIds) === 1 && isset($uidCoreCustomerIds[$customerId]);
            $fingerprintMatches = self::localFingerprintMatches($localPdo, (string)($selectedSource['row']['COMPNAME'] ?? ''), $selectedSource['address']);
            $matchedByFingerprint = count($fingerprintMatches) === 1 && array_key_exists($customerId, $fingerprintMatches);

            // Der Testlauf darf eine Firma auch ueber bereits in WeConnect gespeicherte
            // Shipping.net-/Translogica-Nummern eindeutig zuordnen. Dieselbe kontrollierte
            // Zuordnung muss beim Speichern erneut validiert werden, sonst wird ein im
            // Test eindeutiger Treffer faelschlich als mehrdeutig abgewiesen.
            $externalCustomerIds = [];
            $externalIdentityStmt = $localPdo->query("SELECT customer_id,source,source_customer_number,external_address_id FROM customer_external_ids WHERE is_active=1 AND source IN ('shippingnet','translogica')");
            foreach (($externalIdentityStmt ? $externalIdentityStmt->fetchAll() : []) ?: [] as $externalIdentity) {
                $externalSource = strtolower(trim((string)($externalIdentity['source'] ?? '')));
                $sourceCustomerField = $externalSource === 'shippingnet' ? 'S_SHIPPINGNET_KDNR' : 'S_TRANSLOG_KDNR';
                $sourceAddressField = $externalSource === 'shippingnet' ? 'S_ID_SHIPPINGNET' : 'S_ID_TRANSLOGICA';
                $sourceCustomerNumber = self::comparisonNumber((string)($selectedSource['row'][$sourceCustomerField] ?? ''));
                $sourceAddressId = self::comparisonNumber((string)($selectedSource['row'][$sourceAddressField] ?? ''));
                $customerNumberMatches = $sourceCustomerNumber !== ''
                    && self::comparisonNumber((string)($externalIdentity['source_customer_number'] ?? '')) === $sourceCustomerNumber;
                $addressIdMatches = $sourceAddressId !== ''
                    && self::comparisonNumber((string)($externalIdentity['external_address_id'] ?? '')) === $sourceAddressId;
                if ($customerNumberMatches || $addressIdMatches) {
                    $externalCustomerIds[(int)($externalIdentity['customer_id'] ?? 0)] = true;
                }
            }
            unset($externalCustomerIds[0]);
            $matchedByExternal = count($externalCustomerIds) === 1 && isset($externalCustomerIds[$customerId]);
            if (!$matchedByUid && !$matchedByUidCore && !$matchedByFingerprint && !$matchedByExternal) {
                throw new RuntimeException('Die Firmenzuordnung ist nicht mehr eindeutig. Es wurden keine Daten übernommen.');
            }
            $sourceAddress = $selectedSource['address'];
            $sourceValues = [
                'street' => trim((string)($sourceAddress['street'] ?? '')),
                'zip' => trim((string)($sourceAddress['zip'] ?? '')),
                'city' => trim((string)($sourceAddress['city'] ?? '')),
                'country_code' => self::comparisonAddressPart('country', (string)($sourceAddress['country'] ?? '')),
            ];
            if (strlen($sourceValues['country_code']) !== 2) { $sourceValues['country_code'] = ''; }

            $matchedAddressExists = array_key_exists($customerId, $fingerprintMatches);
            $matchedAddressId = $matchedAddressExists ? $fingerprintMatches[$customerId] : null;
            if (!$matchedAddressExists) {
                // Bei Sammelaktionen kann innerhalb derselben Anfrage bereits eine
                // Niederlassung angelegt worden sein. Deshalb vor dem Anlegen noch
                // einmal direkt und ohne den Vergleichs-Cache pruefen.
                $addressStmt = $localPdo->prepare('SELECT id,street,zip,city,country_code FROM customer_addresses WHERE customer_id=:customer_id ORDER BY id');
                $addressStmt->execute([':customer_id'=>$customerId]);
                foreach (($addressStmt->fetchAll() ?: []) as $existingAddress) {
                    if (self::comparisonAddressKey([
                        'street'=>(string)($existingAddress['street'] ?? ''),
                        'zip'=>(string)($existingAddress['zip'] ?? ''),
                        'city'=>(string)($existingAddress['city'] ?? ''),
                        'country'=>(string)($existingAddress['country_code'] ?? ''),
                    ]) === self::comparisonAddressKey($sourceAddress)) {
                        $matchedAddressExists = true;
                        $matchedAddressId = (int)$existingAddress['id'];
                        break;
                    }
                }
            }

            $createdBranch = false;
            $mainAddressKey = self::comparisonAddressKey([
                'street'=>(string)($before['street'] ?? ''),
                'zip'=>(string)($before['zip'] ?? ''),
                'city'=>(string)($before['city'] ?? ''),
                'country'=>(string)($before['country_code'] ?? ''),
            ]);
            $sourceAddressKey = self::comparisonAddressKey($sourceAddress);
            if (!$mappingOnly && !$matchedAddressExists && $mainAddressKey !== '' && $sourceAddressKey !== '' && $mainAddressKey !== $sourceAddressKey
                && ($sourceValues['street'] !== '' || $sourceValues['city'] !== '')) {
                $branchLabel = 'Niederlassung'.($sourceValues['city'] !== '' ? ' '.$sourceValues['city'] : '');
                $branchName = trim((string)($before['name'] ?? '').($sourceValues['city'] !== '' ? ' – '.$sourceValues['city'] : ''));
                $insertBranch = $localPdo->prepare("INSERT INTO customer_addresses (customer_id,address_type,label,name,street,zip,city,country_code,region_id,is_default,note,created_by,updated_by,created_at,updated_at) VALUES (:customer_id,'branch',:label,:name,:street,:zip,:city,:country_code,NULL,0,:note,:created_by,:updated_by,NOW(),NOW())");
                $insertBranch->execute([
                    ':customer_id'=>$customerId,
                    ':label'=>$branchLabel,
                    ':name'=>$branchName,
                    ':street'=>$sourceValues['street'],
                    ':zip'=>$sourceValues['zip'],
                    ':city'=>$sourceValues['city'],
                    ':country_code'=>$sourceValues['country_code'],
                    ':note'=>'Aus MSSQL ADDRESS0 als Niederlassung übernommen.',
                    ':created_by'=>$userId > 0 ? $userId : null,
                    ':updated_by'=>$userId > 0 ? $userId : null,
                ]);
                // AuditedPDO protokolliert schreibende Abfragen global. Dadurch kann
                // lastInsertId() bereits die ID des nachfolgenden Audit-Eintrags liefern.
                // Die neue Kundenadresse deshalb anhand ihrer vollstaendigen Daten aus
                // der Zieltabelle zuruecklesen.
                $createdBranchStmt = $localPdo->prepare('SELECT id FROM customer_addresses WHERE customer_id=:customer_id AND address_type=\'branch\' AND label=:label AND street=:street AND zip=:zip AND city=:city AND country_code=:country_code ORDER BY id DESC LIMIT 1');
                $createdBranchStmt->execute([
                    ':customer_id'=>$customerId,
                    ':label'=>$branchLabel,
                    ':street'=>$sourceValues['street'],
                    ':zip'=>$sourceValues['zip'],
                    ':city'=>$sourceValues['city'],
                    ':country_code'=>$sourceValues['country_code'],
                ]);
                $matchedAddressId = (int)($createdBranchStmt->fetchColumn() ?: 0);
                if ($matchedAddressId < 1) { throw new RuntimeException('Die Niederlassungsadresse konnte nicht angelegt werden.'); }
                $matchedAddressExists = true;
                $createdBranch = true;
            }

            $casMappingChanged = self::upsertCasAddressMapping($localPdo, $customerId, $matchedAddressId, $sourceRecordKey, $sourceUid, (string)($before['name'] ?? ''), $userId);

            $changes = [];
            if (!$mappingOnly && $matchedByUid) {
                foreach ($sourceValues as $field => $sourceValue) {
                    if (trim((string)($before[$field] ?? '')) === '' && $sourceValue !== '') {
                        $changes[$field] = $sourceValue;
                    }
                }
            }

            if ($changes) {
                $set = [];
                $params = [':id' => $customerId, ':updated_by' => $userId > 0 ? $userId : null];
                foreach ($changes as $field => $value) {
                    $set[] = '`'.$field.'`=:'.$field;
                    $params[':'.$field] = $value;
                }
                $set[] = 'updated_by=:updated_by';
                $set[] = 'updated_at=NOW()';
                $updateStmt = $localPdo->prepare('UPDATE customers SET '.implode(',', $set).' WHERE id=:id');
                $updateStmt->execute($params);
            }

            $externalBlocked = [];
            $externalChanges = $mappingOnly ? [] : self::fillMissingExternalNumbers(
                    $localPdo,
                    $customerId,
                    $matchedAddressId,
                    (string)($before['name'] ?? ''),
                    $selectedSource['row'],
                    $userId,
                    $externalBlocked
                );

            $afterStmt = $localPdo->prepare('SELECT id,name,uid_number,street,zip,city,country_code FROM customers WHERE id=:id');
            $afterStmt->execute([':id'=>$customerId]);
            $after = $afterStmt->fetch() ?: $before;
            $localPdo->commit();
            return [
                'customer_id' => $customerId,
                'customer_name' => (string)$before['name'],
                'changed' => array_keys($changes),
                'external_changed' => $externalChanges,
                'external_blocked' => $externalBlocked,
                'created_branch' => $createdBranch,
                'mapping_saved' => true,
                'mapping_changed' => $casMappingChanged,
                'before' => $before,
                'after' => $after,
                'source' => [
                    'object' => (string)$sourceObject['schema_name'].'.'.(string)$sourceObject['object_name'],
                    'uid' => $sourceUid,
                    'company' => (string)($selectedSource['row']['COMPNAME'] ?? ''),
                ],
            ];
        } catch (Throwable $e) {
            if ($localPdo->inTransaction()) { $localPdo->rollBack(); }
            throw $e;
        }
    }

    private static function localFingerprintMatches(PDO $pdo, string $companyName, array $sourceAddress): array
    {
        $fingerprint = self::comparisonName($companyName).'|'.self::comparisonAddressKey($sourceAddress);
        if (str_ends_with($fingerprint, '|')) { return []; }
        static $fingerprintsByPdo = [];
        $cacheKey = spl_object_id($pdo);
        if (!isset($fingerprintsByPdo[$cacheKey])) {
            $fingerprintsByPdo[$cacheKey] = [];
            $stmt = $pdo->query("
                SELECT id AS customer_id,NULL AS address_id,name,street,zip,city,country_code FROM customers
                UNION ALL
                SELECT c.id AS customer_id,ca.id AS address_id,c.name,ca.street,ca.zip,ca.city,ca.country_code
                FROM customer_addresses ca JOIN customers c ON c.id=ca.customer_id
            ");
            foreach (($stmt ? $stmt->fetchAll() : []) ?: [] as $row) {
                $rowFingerprint = self::comparisonName((string)($row['name'] ?? '')).'|'.self::comparisonAddressKey([
                    'street'=>(string)($row['street'] ?? ''),
                    'zip'=>(string)($row['zip'] ?? ''),
                    'city'=>(string)($row['city'] ?? ''),
                    'country'=>(string)($row['country_code'] ?? ''),
                ]);
                if (str_ends_with($rowFingerprint, '|')) { continue; }
                $customerId = (int)($row['customer_id'] ?? 0);
                if ($customerId < 1) { continue; }
                $addressId = $row['address_id'] !== null ? (int)$row['address_id'] : null;
                if (!array_key_exists($customerId, $fingerprintsByPdo[$cacheKey][$rowFingerprint] ?? []) || $addressId === null) {
                    $fingerprintsByPdo[$cacheKey][$rowFingerprint][$customerId] = $addressId;
                }
            }
        }
        return $fingerprintsByPdo[$cacheKey][$fingerprint] ?? [];
    }

    private static function address0Metadata(PDO $pdo): array
    {
        $stmt = $pdo->query("
            SELECT TOP (1) o.object_id,s.name AS schema_name,o.name AS object_name
            FROM sys.objects o
            JOIN sys.schemas s ON s.schema_id=o.schema_id
            WHERE o.[type] IN ('U','V') AND o.is_ms_shipped=0 AND UPPER(o.name)='ADDRESS0'
            ORDER BY CASE WHEN s.name='dbo' THEN 0 ELSE 1 END,s.name
        ");
        $object = $stmt ? $stmt->fetch() : false;
        if (!$object) { throw new RuntimeException('Die Tabelle oder View ADDRESS0 wurde nicht gefunden.'); }
        $objectId = (int)$object['object_id'];
        $pkStmt = $pdo->query("
            SELECT c.name AS column_name
            FROM sys.indexes i
            JOIN sys.index_columns ic ON ic.object_id=i.object_id AND ic.index_id=i.index_id
            JOIN sys.columns c ON c.object_id=ic.object_id AND c.column_id=ic.column_id
            WHERE i.object_id={$objectId} AND i.is_primary_key=1
            ORDER BY ic.key_ordinal
        ");
        $pkColumns = array_values(array_filter(array_map(
            static fn(array $row): string => (string)($row['column_name'] ?? ''),
            ($pkStmt ? $pkStmt->fetchAll() : []) ?: []
        )));
        return [
            'schema_name'=>(string)$object['schema_name'],
            'object_name'=>(string)$object['object_name'],
            'primary_key_column'=>count($pkColumns) === 1 ? $pkColumns[0] : '',
        ];
    }

    private static function quoteSqlServerIdentifier(string $identifier): string
    {
        return '['.str_replace(']', ']]', $identifier).']';
    }

    private static function address0RecordKey(array $sourceRow, string $primaryKeyColumn, string $uid, array $address): string
    {
        $recordId = trim((string)($sourceRow['__SOURCE_RECORD_ID'] ?? ''));
        if ($primaryKeyColumn !== '' && $recordId !== '') {
            return 'pk:'.hash('sha256', strtoupper($primaryKeyColumn).'|'.$recordId);
        }
        return 'fp:'.hash('sha256', self::comparisonName((string)($sourceRow['COMPNAME'] ?? '')).'|'.self::comparisonAddressKey($address));
    }

    private static function upsertCasAddressMapping(PDO $pdo, int $customerId, ?int $customerAddressId, string $recordKey, string $sourceUid, string $customerName, int $userId): bool
    {
        $stmt = $pdo->prepare("SELECT * FROM customer_external_ids WHERE source='cas_address0' AND external_address_id=:record_key AND is_active=1 ORDER BY id DESC FOR UPDATE");
        $stmt->execute([':record_key'=>$recordKey]);
        $rows = $stmt->fetchAll() ?: [];
        foreach ($rows as $row) {
            if ((int)($row['customer_id'] ?? 0) !== $customerId) {
                throw new RuntimeException('Dieser MSSQL-Datensatz ist bereits einem anderen WeConnect-Kunden zugeordnet.');
            }
            $currentAddressId = $row['customer_address_id'] !== null ? (int)$row['customer_address_id'] : null;
            if ($customerAddressId !== null && $currentAddressId !== $customerAddressId) {
                $update = $pdo->prepare('UPDATE customer_external_ids SET customer_address_id=:customer_address_id,updated_by=:updated_by,updated_at=NOW() WHERE id=:id');
                $update->execute([
                    ':customer_address_id'=>$customerAddressId,
                    ':updated_by'=>$userId > 0 ? $userId : null,
                    ':id'=>(int)$row['id'],
                ]);
                return true;
            }
            return false;
        }
        $insert = $pdo->prepare("INSERT INTO customer_external_ids (source,external_address_id,customer_id,customer_address_id,source_customer_number,source_customer_name,is_active,created_by,updated_by,created_at,updated_at) VALUES ('cas_address0',:record_key,:customer_id,:customer_address_id,:source_uid,:source_customer_name,1,:created_by,:updated_by,NOW(),NOW())");
        $insert->execute([
            ':record_key'=>$recordKey,
            ':customer_id'=>$customerId,
            ':customer_address_id'=>$customerAddressId,
            ':source_uid'=>$sourceUid !== '' ? $sourceUid : null,
            ':source_customer_name'=>$customerName,
            ':created_by'=>$userId > 0 ? $userId : null,
            ':updated_by'=>$userId > 0 ? $userId : null,
        ]);
        return true;
    }

    private static function fillMissingExternalNumbers(PDO $pdo, int $customerId, ?int $customerAddressId, string $customerName, array $sourceRow, int $userId, array &$blockedLabels): array
    {
        $definitions = [
            'shippingnet' => [
                'source_customer_number' => ['source_field'=>'S_SHIPPINGNET_KDNR', 'label'=>'Shipping.net Kundennummer'],
                'external_address_id' => ['source_field'=>'S_ID_SHIPPINGNET', 'label'=>'Shipping.net Adress-ID'],
            ],
            'translogica' => [
                'source_customer_number' => ['source_field'=>'S_TRANSLOG_KDNR', 'label'=>'Translogica Kundennummer'],
                'external_address_id' => ['source_field'=>'S_ID_TRANSLOGICA', 'label'=>'Translogica Adress-ID'],
            ],
        ];
        $changedLabels = [];
        $blockedLabels = [];
        foreach ($definitions as $source => $fields) {
            $sourceValues = [];
            foreach ($fields as $column => $definition) {
                $sourceValues[$column] = trim((string)($sourceRow[$definition['source_field']] ?? ''));
            }
            if ($sourceValues['source_customer_number'] === '' && $sourceValues['external_address_id'] === '') { continue; }

            $stmt = $pdo->prepare('SELECT * FROM customer_external_ids WHERE source=:source ORDER BY is_active DESC,id DESC FOR UPDATE');
            $stmt->execute([':source'=>$source]);
            $rows = $stmt->fetchAll() ?: [];
            $targetRow = null;
            $isPairedTranslogica = $source === 'translogica' && $sourceValues['external_address_id'] !== '';
            $sourceAddressKey = self::comparisonNumber($sourceValues['external_address_id']);
            foreach ($rows as $row) {
                if (empty($row['is_active'])) { continue; }
                if ((int)($row['customer_id'] ?? 0) !== $customerId) { continue; }
                $rowAddressId = $row['customer_address_id'] !== null ? (int)$row['customer_address_id'] : null;
                if ($rowAddressId !== $customerAddressId) { continue; }
                if ($isPairedTranslogica
                    && self::comparisonNumber((string)($row['external_address_id'] ?? '')) !== $sourceAddressKey) { continue; }
                $targetRow = $row;
                break;
            }
            if ($targetRow === null && $sourceValues['external_address_id'] !== '') {
                foreach ($rows as $row) {
                    if (empty($row['is_active']) || (int)($row['customer_id'] ?? 0) !== $customerId) { continue; }
                    if (self::comparisonNumber((string)($row['external_address_id'] ?? '')) === self::comparisonNumber($sourceValues['external_address_id'])) {
                        $targetRow = $row;
                        break;
                    }
                }
            }
            if ($targetRow === null) {
                // Eine inaktive Altzuordnung mit derselben externen Nummer muss
                // wiederverwendet werden. Andernfalls kann ein noch vorhandener
                // Unique-Index das korrekte Neuanlegen der Nummer blockieren.
                foreach ($rows as $row) {
                    if (!empty($row['is_active'])) { continue; }
                    $addressMatches = $sourceValues['external_address_id'] !== ''
                        && self::comparisonNumber((string)($row['external_address_id'] ?? '')) === self::comparisonNumber($sourceValues['external_address_id']);
                    $customerNumberMatches = $sourceValues['source_customer_number'] !== ''
                        && self::comparisonNumber((string)($row['source_customer_number'] ?? '')) === self::comparisonNumber($sourceValues['source_customer_number']);
                    if ($isPairedTranslogica ? $addressMatches : ($addressMatches || $customerNumberMatches)) { $targetRow = $row; break; }
                }
            }
            $targetAddressNeedsUpdate = false;
            if ($targetRow !== null && !empty($targetRow['is_active'])
                && (int)($targetRow['customer_id'] ?? 0) === $customerId
                && $sourceValues['external_address_id'] !== ''
                && self::comparisonNumber((string)($targetRow['external_address_id'] ?? '')) === self::comparisonNumber($sourceValues['external_address_id'])) {
                $currentTargetAddressId = $targetRow['customer_address_id'] !== null ? (int)$targetRow['customer_address_id'] : null;
                $targetAddressNeedsUpdate = $currentTargetAddressId !== $customerAddressId;
            }

            $toWrite = [];
            foreach ($fields as $column => $definition) {
                $sourceValue = $sourceValues[$column];
                if ($sourceValue === '') { continue; }
                $sourceKey = self::comparisonNumber($sourceValue);
                $alreadyAtCustomer = false;
                $assignedToOtherCustomer = false;
                $otherCustomerId = 0;
                $otherCustomerName = '';
                foreach ($rows as $row) {
                    if (empty($row['is_active'])) { continue; }
                    $existingValue = trim((string)($row[$column] ?? ''));
                    if ($existingValue === '' || self::comparisonNumber($existingValue) !== $sourceKey) { continue; }
                    if ((int)($row['customer_id'] ?? 0) !== $customerId) {
                        $assignedToOtherCustomer = true;
                        $otherCustomerId = (int)($row['customer_id'] ?? 0);
                        break;
                    }
                    $rowAddressId = $row['customer_address_id'] !== null ? (int)$row['customer_address_id'] : null;
                    $samePair = !$isPairedTranslogica
                        || self::comparisonNumber((string)($row['external_address_id'] ?? '')) === $sourceAddressKey;
                    if ($rowAddressId === $customerAddressId && $samePair) { $alreadyAtCustomer = true; }
                }
                if ($assignedToOtherCustomer) {
                    $ownerStmt = $pdo->prepare('SELECT name FROM customers WHERE id=:id');
                    $ownerStmt->execute([':id'=>$otherCustomerId]);
                    $otherCustomerName = trim((string)($ownerStmt->fetchColumn() ?: ''));
                    $ownerLabel = $otherCustomerName !== '' ? $otherCustomerName : ('Kunde #'.$otherCustomerId);
                    $blockedLabels[] = $definition['label'].' ist bereits '.$ownerLabel.' zugeordnet.';
                    continue;
                }
                if ($alreadyAtCustomer) { continue; }
                $targetValue = trim((string)($targetRow[$column] ?? ''));
                if ($targetValue === ''
                    || ($targetRow && empty($targetRow['is_active']) && self::comparisonNumber($targetValue) === $sourceKey)) {
                    $toWrite[$column] = $sourceValue;
                }
                // Abweichende vorhandene Werte werden bewusst nicht überschrieben.
            }
            if (!$toWrite && !$targetAddressNeedsUpdate) { continue; }

            if ($targetRow) {
                $set = [];
                $params = [':id'=>(int)$targetRow['id'], ':updated_by'=>$userId > 0 ? $userId : null];
                foreach ($toWrite as $column => $value) {
                    $set[] = '`'.$column.'`=:'.$column;
                    $params[':'.$column] = $value;
                    $changedLabels[] = $fields[$column]['label'];
                }
                $set[] = 'source_customer_name=:source_customer_name';
                $params[':source_customer_name'] = $customerName;
                $set[] = 'customer_id=:customer_id';
                $params[':customer_id'] = $customerId;
                $set[] = 'customer_address_id=:customer_address_id';
                $params[':customer_address_id'] = $customerAddressId;
                $set[] = 'is_active=1';
                $set[] = 'updated_by=:updated_by';
                $set[] = 'updated_at=NOW()';
                $update = $pdo->prepare('UPDATE customer_external_ids SET '.implode(',', $set).' WHERE id=:id');
                $update->execute($params);
                if ($targetAddressNeedsUpdate && !$toWrite) {
                    $changedLabels[] = ucfirst($source).' Adresszuordnung';
                }
            } else {
                $insert = $pdo->prepare('INSERT INTO customer_external_ids (source,external_address_id,customer_id,customer_address_id,source_customer_number,source_customer_name,is_active,created_by,updated_by,created_at,updated_at) VALUES (:source,:external_address_id,:customer_id,:customer_address_id,:source_customer_number,:source_customer_name,1,:created_by,:updated_by,NOW(),NOW())');
                $insert->execute([
                    ':source'=>$source,
                    ':external_address_id'=>$toWrite['external_address_id'] ?? null,
                    ':customer_id'=>$customerId,
                    ':customer_address_id'=>$customerAddressId,
                    ':source_customer_number'=>$toWrite['source_customer_number'] ?? null,
                    ':source_customer_name'=>$customerName,
                    ':created_by'=>$userId > 0 ? $userId : null,
                    ':updated_by'=>$userId > 0 ? $userId : null,
                ]);
                foreach (array_keys($toWrite) as $column) { $changedLabels[] = $fields[$column]['label']; }
            }
        }
        $blockedLabels = array_values(array_unique($blockedLabels));
        return array_values(array_unique($changedLabels));
    }

    private static function comparisonUid(string $value): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($value))) ?? '';
    }

    private static function comparisonUidCore(string $value): string
    {
        $digits = preg_replace('/[^0-9]/', '', $value) ?? '';
        return strlen($digits) >= 6 ? ltrim($digits, '0') : '';
    }

    private static function comparisonNumber(string $value): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($value))) ?? '';
    }

    private static function comparisonExternalValue(string $label, string $sourceValue, array $targetValues, bool $hasTarget): array
    {
        $sourceValue = trim($sourceValue);
        $sourceKey = self::comparisonNumber($sourceValue);
        $targetValues = array_values(array_unique(array_filter(array_map('strval', $targetValues), static fn(string $value): bool => trim($value) !== '')));
        $targetKeys = array_map([self::class, 'comparisonNumber'], $targetValues);
        if ($sourceKey === '') { $status = 'source_missing'; }
        elseif (!$hasTarget) { $status = 'unassigned'; }
        elseif (in_array($sourceKey, $targetKeys, true)) { $status = 'present'; }
        elseif (!$targetValues) { $status = 'missing_in_weconnect'; }
        else { $status = 'different'; }
        return [
            'label' => $label,
            'source_value' => $sourceValue,
            'weconnect_values' => $targetValues,
            'status' => $status,
        ];
    }

    private static function comparisonName(string $value): string
    {
        $value = mb_strtoupper(trim($value), 'UTF-8');
        $value = strtr($value, ['Ä'=>'AE','Ö'=>'OE','Ü'=>'UE','ẞ'=>'SS','ß'=>'SS','&'=>' UND ']);
        $value = preg_replace('/\b(GESELLSCHAFT\s+M\.?B\.?H\.?|GESMBH|G\.?M\.?B\.?H\.?|MBH)\b/u', 'GMBH', $value) ?: $value;
        return preg_replace('/[^A-Z0-9]+/u', '', $value) ?? '';
    }

    private static function comparisonAddressPart(string $field, string $value): string
    {
        if ($field === 'country') { return CountryNormalizer::normalize($value); }
        $value = mb_strtoupper(trim($value), 'UTF-8');
        $value = strtr($value, ['Ä'=>'AE','Ö'=>'OE','Ü'=>'UE','ẞ'=>'SS','ß'=>'SS']);
        if ($field === 'street') {
            $value = str_replace(
                ['STRASSE','STR.','GASSE','G.','PLATZ','PL.'],
                ['STR','STR','G','G','PL','PL'],
                $value
            );
        } elseif ($field === 'city') {
            $value = preg_replace('/\b(SANKT|SAINT|ST\.)\s*/u', 'ST ', $value) ?: $value;
            $value = str_replace('/', ' ', $value);
            $value = preg_replace('/\b(AM|AN|DER)\b/u', ' ', $value) ?: $value;
            $value = preg_replace('/\bA\.\s*(D\.)?\s*/u', ' ', $value) ?: $value;
        }
        return preg_replace('/[^A-Z0-9]/', '', $value) ?? '';
    }

    private static function comparisonAddressKey(array $address): string
    {
        $parts = [];
        foreach (['street','zip','city','country'] as $field) {
            $parts[] = self::comparisonAddressPart($field, (string)($address[$field] ?? ''));
        }
        return implode('', $parts) === '' ? '' : implode('|', $parts);
    }

    private static function comparisonSourceAddressHash(string $uid, array $address): string
    {
        return hash('sha256', self::comparisonUid($uid).'|'.self::comparisonAddressKey($address));
    }

    private static function comparisonAddressLabel(array $address): string
    {
        $city = trim((string)($address['zip'] ?? '').' '.(string)($address['city'] ?? ''));
        return implode(', ', array_filter([
            trim((string)($address['street'] ?? '')),
            $city,
            trim((string)($address['country'] ?? '')),
        ], static fn(string $part): bool => $part !== ''));
    }

    public static function contacts(int $limit = 100, string $search = ''): array
    {
        return self::mode() === 'http'
            ? self::contactsViaHttp($limit, $search)
            : self::contactsViaSqlsrv($limit, $search);
    }

    private static function contactsViaHttp(int $limit = 100, string $search = ''): array
    {
        $url = trim((string)Env::get('MSSQL_CONTACTS_HTTP_URL', ''));
        $token = (string)Env::get('MSSQL_CONTACTS_HTTP_TOKEN', '');
        if ($url === '') {
            throw new RuntimeException('MSSQL_CONTACTS_HTTP_URL fehlt in .env.');
        }
        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP-cURL ist nicht aktiv. HTTP-Connector kann nicht verwendet werden.');
        }

        $limit = max(1, min(500, $limit));
        $query = http_build_query(['limit'=>$limit, 'q'=>trim($search)]);
        $separator = str_contains($url, '?') ? '&' : '?';
        $requestUrl = $url . $separator . $query;

        $ch = curl_init($requestUrl);
        $headers = ['Accept: application/json'];
        if ($token !== '') { $headers[] = 'Authorization: Bearer '.$token; }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => $headers,
        ]);

        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($body === false || $error !== '') {
            throw new RuntimeException('HTTP-Connector Fehler: '.$error);
        }
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('HTTP-Connector lieferte Status '.$status.'.');
        }

        $json = json_decode((string)$body, true);
        if (!is_array($json)) {
            throw new RuntimeException('HTTP-Connector lieferte kein gültiges JSON.');
        }

        $rows = $json['contacts'] ?? $json['data'] ?? $json;
        if (!is_array($rows)) { return []; }

        return array_values(array_map(static function($r): array {
            $r = is_array($r) ? $r : [];
            return [
                'id' => (string)($r['id'] ?? $r['ContactID'] ?? ''),
                'company' => (string)($r['company'] ?? $r['CompanyName'] ?? ''),
                'salutation' => (string)($r['salutation'] ?? $r['Salutation'] ?? ''),
                'first_name' => (string)($r['first_name'] ?? $r['FirstName'] ?? ''),
                'last_name' => (string)($r['last_name'] ?? $r['LastName'] ?? ''),
                'email' => (string)($r['email'] ?? $r['Email'] ?? ''),
                'phone' => (string)($r['phone'] ?? $r['Phone'] ?? ''),
                'mobile' => (string)($r['mobile'] ?? $r['Mobile'] ?? ''),
                'department' => (string)($r['department'] ?? $r['Department'] ?? ''),
                'position' => (string)($r['position'] ?? $r['Position'] ?? ''),
            ];
        }, $rows));
    }

    private static function contactsViaSqlsrv(int $limit = 100, string $search = ''): array
    {
        $pdo = self::pdo();
        $table = trim((string)Env::get('MSSQL_CONTACTS_TABLE', ''));
        if ($table === '') {
            throw new RuntimeException('MSSQL_CONTACTS_TABLE fehlt in .env.');
        }
        if (!preg_match('/^[A-Za-z0-9_\.\[\]]+$/', $table)) {
            throw new RuntimeException('MSSQL_CONTACTS_TABLE enthält ungültige Zeichen.');
        }

        $limit = max(1, min(500, $limit));
        $search = trim($search);

        $cols = [
            'id' => (string)Env::get('MSSQL_CONTACTS_COL_ID', 'id'),
            'company' => (string)Env::get('MSSQL_CONTACTS_COL_COMPANY', 'company'),
            'salutation' => (string)Env::get('MSSQL_CONTACTS_COL_SALUTATION', 'salutation'),
            'first_name' => (string)Env::get('MSSQL_CONTACTS_COL_FIRST_NAME', 'first_name'),
            'last_name' => (string)Env::get('MSSQL_CONTACTS_COL_LAST_NAME', 'last_name'),
            'email' => (string)Env::get('MSSQL_CONTACTS_COL_EMAIL', 'email'),
            'phone' => (string)Env::get('MSSQL_CONTACTS_COL_PHONE', 'phone'),
            'mobile' => (string)Env::get('MSSQL_CONTACTS_COL_MOBILE', 'mobile'),
            'department' => (string)Env::get('MSSQL_CONTACTS_COL_DEPARTMENT', 'department'),
            'position' => (string)Env::get('MSSQL_CONTACTS_COL_POSITION', 'position'),
        ];

        foreach ($cols as $key => $col) {
            if ($col !== '' && !preg_match('/^[A-Za-z0-9_\[\]]+$/', $col)) {
                throw new RuntimeException('Ungültiger Spaltenname in .env: '.$key);
            }
        }

        $select = [];
        foreach ($cols as $alias => $col) {
            if ($col !== '') { $select[] = $col.' AS '.$alias; }
        }
        if (!$select) { throw new RuntimeException('Keine Kontaktspalten konfiguriert.'); }

        $where = '';
        $params = [];
        if ($search !== '') {
            $likeCols = array_filter([$cols['company'] ?? '', $cols['first_name'] ?? '', $cols['last_name'] ?? '', $cols['email'] ?? '']);
            $parts = [];
            foreach ($likeCols as $i => $col) {
                if ($col === '') { continue; }
                $parts[] = $col.' LIKE :q'.$i;
                $params[':q'.$i] = '%'.$search.'%';
            }
            if ($parts) { $where = ' WHERE '.implode(' OR ', $parts); }
        }

        $sql = 'SELECT TOP ('.$limit.') '.implode(', ', $select).' FROM '.$table.$where.' ORDER BY '.$cols['company'].', '.$cols['last_name'].', '.$cols['first_name'];
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll() ?: [];
    }
}
