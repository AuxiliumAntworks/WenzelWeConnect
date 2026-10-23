<?php
namespace App\Core;

use PDOStatement;
use Throwable;

final class AuditedPDOStatement extends PDOStatement
{
    private AuditedPDO $pdo;

    protected function __construct(AuditedPDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function execute(?array $params = null): bool
    {
        if (!DatabaseSchema::changesSchema((string)$this->queryString)) { return $this->auditedExecute($params); }
        try { return $this->auditedExecute($params); }
        finally { DatabaseSchema::forgetAfter($this->pdo, (string)$this->queryString); }
    }

    private function auditedExecute(?array $params): bool
    {
        $sql = (string)$this->queryString;
        if (!$this->pdo->auditEnabled() || !Audit::isSqlMutation($sql)) {
            return parent::execute($params);
        }

        $params = $params ?? [];
        $ctx = Audit::captureSqlMutationBefore($this->pdo, $sql, $params);
        $ok = parent::execute($params);
        $insertId = ($ctx['type'] ?? null) === 'INSERT' ? $this->pdo->lastInsertId() : false;
        if ($insertId !== false && $insertId !== '0' && $insertId !== '') { $ctx['insert_id'] = $insertId; }
        Audit::finalizeSqlMutationAfter($this->pdo, $sql, $params, $ctx, $this->rowCount());
        if ($insertId !== false) { $this->pdo->rememberLastInsertIdForTable((string)($ctx['table'] ?? ''), $insertId); }
        return $ok;
    }
}
