<?php
namespace App\Core;

use PDO;
use PDOStatement;
use Throwable;

final class AuditedPDO extends PDO
{
    private bool $auditEnabled = true;
    /** @var array<string, string> */
    private array $lastInsertIdsByTable = [];
    /**
     * Insert-ID der letzten auditierten Fachanweisung und der Rohwert der Verbindung direkt nach deren Audit.
     * Das Audit schreibt auf derselben Verbindung in change_logs; ohne diesen Merker lieferte lastInsertId()
     * danach die change_logs-ID statt der Fach-ID (Gesamtprüfung 23.11.2026).
     */
    private ?string $businessInsertId = null;
    private ?string $rawInsertIdAfterAudit = null;

    public function __construct(string $dsn, ?string $username = null, #[\SensitiveParameter] ?string $password = null, ?array $options = null)
    {
        parent::__construct($dsn, $username ?? '', $password ?? '', $options ?? []);
        $this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [AuditedPDOStatement::class, [$this]]);
    }

    public function auditEnabled(): bool
    {
        return $this->auditEnabled;
    }

    public function rememberLastInsertIdForTable(string $table, int|string $id): void
    {
        $table = strtolower(trim($table, " `\t\n\r\0\x0B"));
        if ($table !== '' && (string)$id !== '' && (string)$id !== '0') {
            $this->lastInsertIdsByTable[$table] = (string)$id;
        }
    }

    /**
     * Liefert dieselbe Insert-ID wie eine Verbindung ohne Audit: Nach einer auditierten Anweisung die Fach-ID,
     * solange die Verbindung seither keine andere Insert-ID erzeugt hat; sonst den Rohwert der Verbindung.
     */
    public function lastInsertId(?string $name = null): string|false
    {
        $raw = parent::lastInsertId($name);
        if ($name === null && $this->businessInsertId !== null && $raw !== false && (string)$raw === $this->rawInsertIdAfterAudit) {
            return $this->businessInsertId;
        }
        return $raw;
    }

    /** Rohwert der Verbindung ohne Fach-ID-Merker (nur für die Audit-Schicht). */
    public function rawLastInsertId(): string|false
    {
        return parent::lastInsertId();
    }

    /** @internal Merker vor einer neuen Anweisung verwerfen. */
    public function forgetBusinessInsertId(): void
    {
        $this->businessInsertId = null;
        $this->rawInsertIdAfterAudit = null;
    }

    /** @internal Fach-ID nach abgeschlossenem Audit merken. */
    public function rememberBusinessInsertId(string|false $id): void
    {
        if ($id === false) { $this->forgetBusinessInsertId(); return; }
        $after = parent::lastInsertId();
        $this->businessInsertId = (string)$id;
        $this->rawInsertIdAfterAudit = $after === false ? null : (string)$after;
    }

    /** @internal Nicht auditierte INSERT/REPLACE-Anweisungen erzeugen eine neue Roh-ID; der Merker gilt dann nicht mehr. */
    public static function createsInsertId(string $sql): bool
    {
        return (bool)preg_match('/^\s*(INSERT|REPLACE)\b/i', $sql);
    }

    public function lastInsertIdForTable(string $table): string|false
    {
        $table = strtolower(trim($table, " `\t\n\r\0\x0B"));
        return $this->lastInsertIdsByTable[$table] ?? false;
    }

    public function withoutAudit(callable $callback): mixed
    {
        $old = $this->auditEnabled;
        $this->auditEnabled = false;
        try { return $callback($this); }
        finally { $this->auditEnabled = $old; }
    }

    public function exec(string $statement): int|false
    {
        if (!DatabaseSchema::changesSchema($statement)) { return $this->auditedExec($statement); }
        try { return $this->auditedExec($statement); }
        finally { DatabaseSchema::forgetAfter($this, $statement); }
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (!DatabaseSchema::changesSchema($query)) { return $this->auditedQuery($query, $fetchMode, ...$fetchModeArgs); }
        try { return $this->auditedQuery($query, $fetchMode, ...$fetchModeArgs); }
        finally { DatabaseSchema::forgetAfter($this, $query); }
    }

    private function auditedExec(string $statement): int|false
    {
        if (!$this->auditEnabled || !Audit::isSqlMutation($statement)) {
            if (self::createsInsertId($statement)) { $this->forgetBusinessInsertId(); }
            return parent::exec($statement);
        }
        $this->forgetBusinessInsertId();
        $ctx = Audit::captureSqlMutationBefore($this, $statement, []);
        $result = parent::exec($statement);
        $businessRaw = parent::lastInsertId();
        $insertId = ($ctx['type'] ?? null) === 'INSERT' ? $businessRaw : false;
        if ($insertId !== false && $insertId !== '0' && $insertId !== '') { $ctx['insert_id'] = $insertId; }
        Audit::finalizeSqlMutationAfter($this, $statement, [], $ctx, $result !== false ? (int)$result : 0);
        if ($insertId !== false) { $this->rememberLastInsertIdForTable((string)($ctx['table'] ?? ''), $insertId); }
        $this->rememberBusinessInsertId($businessRaw);
        return $result;
    }

    private function auditedQuery(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (!$this->auditEnabled || !Audit::isSqlMutation($query)) {
            if (self::createsInsertId($query)) { $this->forgetBusinessInsertId(); }
            if ($fetchMode === null) { return parent::query($query); }
            return parent::query($query, $fetchMode, ...$fetchModeArgs);
        }
        $this->forgetBusinessInsertId();
        $ctx = Audit::captureSqlMutationBefore($this, $query, []);
        if ($fetchMode === null) { $stmt = parent::query($query); }
        else { $stmt = parent::query($query, $fetchMode, ...$fetchModeArgs); }
        $businessRaw = parent::lastInsertId();
        $insertId = ($ctx['type'] ?? null) === 'INSERT' ? $businessRaw : false;
        if ($insertId !== false && $insertId !== '0' && $insertId !== '') { $ctx['insert_id'] = $insertId; }
        Audit::finalizeSqlMutationAfter($this, $query, [], $ctx, $stmt instanceof PDOStatement ? $stmt->rowCount() : 0);
        if ($insertId !== false) { $this->rememberLastInsertIdForTable((string)($ctx['table'] ?? ''), $insertId); }
        $this->rememberBusinessInsertId($businessRaw);
        return $stmt;
    }
}
