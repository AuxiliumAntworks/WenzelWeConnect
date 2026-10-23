<?php
declare(strict_types=1);
define('TENANT_ADDRESS_MAP_WRITER_TEST',true);
final class AddressMapWriterTestPdo extends PDO
{
    public mixed $beforeWrite=null;
    public mixed $afterCapture=null;
    public bool $loseCommit=false;
    public int $queries=0;
    public bool $record=false;
    public function prepare(string $sql,array $options=[]): PDOStatement|false
    {
        if($this->record)++$this->queries;
        if($this->beforeWrite&&(str_starts_with($sql,'UPDATE customer_address_maps SET title=')||str_starts_with($sql,'INSERT INTO customer_address_maps(tenant_id')||str_starts_with($sql,'DELETE FROM customer_address_maps WHERE id='))){$hook=$this->beforeWrite;$this->beforeWrite=null;$hook();}
        return parent::prepare($sql,$options);
    }
    public function query(string $sql,?int $mode=null,mixed ...$args): PDOStatement|false
    {
        if($this->record)++$this->queries;
        return $mode===null?parent::query($sql):parent::query($sql,$mode,...$args);
    }
    public function commit(): bool
    {
        $result=parent::commit();
        if($this->loseCommit){$this->loseCommit=false;throw new RuntimeException('Synthetic lost commit response');}
        return $result;
    }
}
final class AddressMapWriterTestStatement extends PDOStatement
{
    protected function __construct(private AddressMapWriterTestPdo $owner) {}
    public function execute(?array $params=null): bool
    {
        $result=parent::execute($params);
        if($this->owner->afterCapture&&str_contains($this->queryString,'LOCK IN SHARE MODE')){$hook=$this->owner->afterCapture;$this->owner->afterCapture=null;$hook();}
        return $result;
    }
}
require __DIR__.'/tenant_offer_workflow_mariadb_test.php';
