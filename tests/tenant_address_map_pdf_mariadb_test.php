<?php
declare(strict_types=1);
define('TENANT_ADDRESS_MAP_PDF_TEST',true);
final class AddressMapPdfTestPdo extends PDO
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
final class AddressMapPdfTestStatement extends PDOStatement
{
    protected function __construct(private AddressMapPdfTestPdo $owner) {}
    public function execute(?array $params=null):bool
    {
        $result=parent::execute($params);
        if($this->owner->afterMapLock&&str_contains($this->queryString,'FROM lead_address_maps a')
            &&str_contains($this->queryString,'LOCK IN SHARE MODE')){
            $hook=$this->owner->afterMapLock;$this->owner->afterMapLock=null;$hook();
        }
        return $result;
    }
}
require __DIR__.'/tenant_offer_workflow_mariadb_test.php';
