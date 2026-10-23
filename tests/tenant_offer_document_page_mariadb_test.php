<?php
declare(strict_types=1);
define('TENANT_OFFER_DOCUMENT_PAGE_TEST', true);
final class OfferDocumentPageTestPdo extends PDO
{
    public bool $record=false;
    public array $statements=[];
    public mixed $beforePanel=null;
    public string $panelSql='';
    private function note(string $sql): void {if($this->record)$this->statements[]=$sql;}
    public function exec(string $sql): int|false {$this->note($sql);return parent::exec($sql);}
    public function prepare(string $sql,array $options=[]): PDOStatement|false {
        $this->note($sql);
        if(str_starts_with($sql,'SELECT d.*,cc.salutation'))$this->panelSql=$sql;
        if($this->beforePanel && str_starts_with($sql,'SELECT d.*,cc.salutation')) {$hook=$this->beforePanel;$this->beforePanel=null;$hook();}
        return parent::prepare($sql,$options);
    }
    public function query(string $sql,?int $mode=null,mixed ...$args): PDOStatement|false {
        $this->note($sql);return $mode===null?parent::query($sql):parent::query($sql,$mode,...$args);
    }
}
require __DIR__.'/tenant_offer_workflow_mariadb_test.php';
