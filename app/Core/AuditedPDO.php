<?php
namespace App\Core;

use PDO;
use PDOStatement;
use Throwable;

final class AuditedPDO extends PDO
{
    private bool $auditEnabled = true;

    public function __construct(string $dsn, ?string $username = null, ?string $password = null, ?array $options = null)
    {
        parent::__construct($dsn, $username ?? '', $password ?? '', $options ?? []);
        $this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [AuditedPDOStatement::class, [$this]]);
    }

    public function auditEnabled(): bool
    {
        return $this->auditEnabled;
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
        if (!$this->auditEnabled || !Audit::isSqlMutation($statement)) {
            return parent::exec($statement);
        }
        $ctx = Audit::captureSqlMutationBefore($this, $statement, []);
        $result = parent::exec($statement);
        Audit::finalizeSqlMutationAfter($this, $statement, [], $ctx, $result !== false ? (int)$result : 0);
        return $result;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (!$this->auditEnabled || !Audit::isSqlMutation($query)) {
            if ($fetchMode === null) { return parent::query($query); }
            return parent::query($query, $fetchMode, ...$fetchModeArgs);
        }
        $ctx = Audit::captureSqlMutationBefore($this, $query, []);
        if ($fetchMode === null) { $stmt = parent::query($query); }
        else { $stmt = parent::query($query, $fetchMode, ...$fetchModeArgs); }
        Audit::finalizeSqlMutationAfter($this, $query, [], $ctx, $stmt instanceof PDOStatement ? $stmt->rowCount() : 0);
        return $stmt;
    }
}
