<?php
declare(strict_types=1);
define('TENANT_OFFER_ADDRESS_MAP_TEST',true);
final class OfferAddressMapTestPdo extends PDO
{
    public mixed $beforeMap = null;
    public bool $record=false;
    public int $queries=0;
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        if($this->record)++$this->queries;
        if ($this->beforeMap && str_starts_with($sql,'SELECT id FROM customer_address_maps')) {
            $hook=$this->beforeMap;$this->beforeMap=null;$hook();
        }
        return parent::prepare($sql,$options);
    }
    public function query(string $sql,?int $mode=null,mixed ...$args):PDOStatement|false {
        if($this->record)++$this->queries;
        return $mode===null?parent::query($sql):parent::query($sql,$mode,...$args);
    }
}
require __DIR__.'/tenant_offer_workflow_mariadb_test.php';
