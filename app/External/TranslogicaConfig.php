<?php

declare(strict_types=1);

namespace App\External;

use App\Core\Env;

/**
 * Verbindungsdaten zur Translogica-Datenbank (Microsoft SQL Server) aus der .env.
 *
 * Nutzerauftrag 18.11.2026: Die früheren Schlüssel MSSQL_CONTACTS_* (CAS-CRM) heißen
 * jetzt TRANSLOGICA_*. Das Kennwort wird nie zurückgegeben, nur ob es gesetzt ist.
 */
final class TranslogicaConfig
{
    public static function enabled(): bool
    {
        return (string)Env::get('TRANSLOGICA_ENABLED', '0') === '1';
    }

    /** @return array{enabled:bool,host:string,port:string,database:string,username:string,password_set:bool,encrypt:string,trust_server_certificate:string} */
    public static function config(): array
    {
        return [
            'enabled' => self::enabled(),
            'host' => (string)Env::get('TRANSLOGICA_HOST', ''),
            'port' => (string)Env::get('TRANSLOGICA_PORT', ''),
            'database' => (string)Env::get('TRANSLOGICA_DATABASE', ''),
            'username' => (string)Env::get('TRANSLOGICA_USERNAME', ''),
            'password_set' => (string)Env::get('TRANSLOGICA_PASSWORD', '') !== '',
            'encrypt' => (string)Env::get('TRANSLOGICA_ENCRYPT', 'yes'),
            'trust_server_certificate' => (string)Env::get('TRANSLOGICA_TRUST_SERVER_CERTIFICATE', 'yes'),
        ];
    }

    /**
     * Nur lesende Verbindung (ApplicationIntent=ReadOnly, kurze Sperr- und Abfragezeiten).
     * Wird ausschließlich im Hintergrund-Worker verwendet, nie im HTTP-Request.
     */
    public static function connect(): \PDO
    {
        if (!self::enabled()) {
            throw new \RuntimeException('Translogica ist nicht aktiviert (TRANSLOGICA_ENABLED).');
        }
        if (!in_array('sqlsrv', \PDO::getAvailableDrivers(), true)) {
            throw new \RuntimeException('PHP-Treiber pdo_sqlsrv fehlt. Den Worker mit Plesk-PHP 8.5 ausführen.');
        }
        $cfg = self::config();
        if ($cfg['host'] === '' || $cfg['database'] === '' || $cfg['username'] === '') {
            throw new \RuntimeException('Translogica-Zugangsdaten in der .env unvollständig.');
        }
        $server = $cfg['host'].($cfg['port'] !== '' ? ','.$cfg['port'] : '');
        $dsn = 'sqlsrv:Server='.$server.';Database='.$cfg['database'].';LoginTimeout=15'
            .';Encrypt='.($cfg['encrypt'] !== '' ? $cfg['encrypt'] : 'yes')
            .';TrustServerCertificate='.($cfg['trust_server_certificate'] !== '' ? $cfg['trust_server_certificate'] : 'yes')
            .';ApplicationIntent=ReadOnly';
        $pdo = new \PDO($dsn, $cfg['username'], (string)Env::get('TRANSLOGICA_PASSWORD', ''), [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::SQLSRV_ATTR_QUERY_TIMEOUT => 120,
        ]);
        $pdo->exec('SET LOCK_TIMEOUT 5000; SET TRANSACTION ISOLATION LEVEL READ UNCOMMITTED');
        return $pdo;
    }
}
