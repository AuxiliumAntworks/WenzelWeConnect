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
        $sql = (string)$this->queryString;
        if (!$this->pdo->auditEnabled() || !Audit::isSqlMutation($sql)) {
            return parent::execute($params);
        }

        $params = $params ?? [];
        $ctx = Audit::captureSqlMutationBefore($this->pdo, $sql, $params);
        $ok = parent::execute($params);
        Audit::finalizeSqlMutationAfter($this->pdo, $sql, $params, $ctx, $this->rowCount());
        return $ok;
    }
}
