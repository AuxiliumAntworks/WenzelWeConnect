<?php
declare(strict_types=1);
define('TENANT_OFFER_MAP_FILES_TEST',true);
final class OfferMapFilesTestPdo extends PDO
{
    public mixed $afterMapLock=null;
    public bool $record=false;
    public int $queries=0;
    public function prepare(string $sql,array $options=[]):PDOStatement|false
    {
        if($this->record)++$this->queries;
        return parent::prepare($sql,$options);
    }
    public function query(string $sql,?int $mode=null,mixed ...$args):PDOStatement|false
    {
        if($this->record)++$this->queries;
        return $mode===null?parent::query($sql):parent::query($sql,$mode,...$args);
    }
}
final class OfferMapFilesTestStatement extends PDOStatement
{
    protected function __construct(private OfferMapFilesTestPdo $owner) {}
    public function execute(?array $params=null):bool
    {
        $result=parent::execute($params);
        if($this->owner->afterMapLock && str_contains($this->queryString,'FROM offer_address_maps a LEFT JOIN customer_address_maps')
            && str_contains($this->queryString,'LOCK IN SHARE MODE')){
            $hook=$this->owner->afterMapLock;$this->owner->afterMapLock=null;$hook();
        }
        return $result;
    }
}
require __DIR__.'/tenant_offer_workflow_mariadb_test.php';
