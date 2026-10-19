<?php
declare(strict_types=1);
define('DOCUMENT_AUDITED_DATABASE_TEST',true);
define('TENANT_CUSTOMER_DOCUMENT_COMPLETION_TEST',true);
define('TENANT_OFFER_CUSTOMER_DOCUMENT_DETAIL_TEST',true);
define('TENANT_OFFER_CUSTOMER_DOCUMENT_NOTIFICATION_TEST',true);
final class DocumentDetailTestPdo extends PDO
{
    public bool $record=false;
    public array $statements=[];
    public mixed $beforePrepare=null;
    public function exec(string $sql): int|false { if($this->record)$this->statements[]=$sql;return parent::exec($sql); }
    public function prepare(string $sql,array $options=[]): PDOStatement|false {
        if($this->record)$this->statements[]=$sql;
        if($this->beforePrepare)($this->beforePrepare)($sql);
        return parent::prepare($sql,$options);
    }
    public function query(string $sql,?int $mode=null,mixed ...$args): PDOStatement|false {
        if($this->record)$this->statements[]=$sql;
        return $mode===null?parent::query($sql):parent::query($sql,$mode,...$args);
    }
}
require __DIR__.'/tenant_offer_workflow_mariadb_test.php';
