<?php
declare(strict_types=1);
define('TENANT_OFFER_CUSTOMER_DOCUMENT_DETAIL_TEST', true);
final class DocumentDetailTestPdo extends PDO
{
    public bool $record = false;
    public array $statements = [];
    public mixed $beforeDocumentRead = null;
    private function note(string $sql): void { if ($this->record) $this->statements[]=$sql; }
    public function exec(string $sql): int|false { $this->note($sql);return parent::exec($sql); }
    public function prepare(string $sql, array $options=[]): PDOStatement|false {
        $this->note($sql);
        if ($this->beforeDocumentRead && str_starts_with($sql, 'SELECT d.* FROM customer_documents d')) {
            $hook=$this->beforeDocumentRead;$this->beforeDocumentRead=null;$hook();
        }
        return parent::prepare($sql,$options);
    }
    public function query(string $sql, ?int $mode=null, mixed ...$args): PDOStatement|false {
        $this->note($sql);return $mode===null?parent::query($sql):parent::query($sql,$mode,...$args);
    }
}
require __DIR__.'/tenant_offer_workflow_mariadb_test.php';
