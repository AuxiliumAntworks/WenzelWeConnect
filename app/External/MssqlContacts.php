<?php
namespace App\External;

use App\Core\Env;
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

        return new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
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
