<?php
declare(strict_types=1);
define('TENANT_ADDRESS_MAP_OWNERSHIP_TEST',true);
final class AddressMapOwnershipTestPdo extends PDO
{
    public mixed $beforeUpdate=null;
    public bool $loseCommit=false;
    public bool $record=false;
    public int $queries=0;
    public function prepare(string $sql,array $options=[]):PDOStatement|false
    {
        if($this->record)++$this->queries;
        if($this->beforeUpdate&&str_starts_with($sql,'UPDATE customer_address_maps SET tenant_id=')){$hook=$this->beforeUpdate;$this->beforeUpdate=null;$hook();}
        return parent::prepare($sql,$options);
    }
    public function query(string $sql,?int $mode=null,mixed ...$args):PDOStatement|false
    {
        if($this->record)++$this->queries;
        return $mode===null?parent::query($sql):parent::query($sql,$mode,...$args);
    }
    public function commit():bool
    {
        $result=parent::commit();
        if($this->loseCommit){$this->loseCommit=false;throw new RuntimeException('Synthetic lost commit response');}
        return $result;
    }
}
require __DIR__.'/tenant_offer_workflow_mariadb_test.php';
