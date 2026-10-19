<?php
declare(strict_types=1);
define('TENANT_OFFER_CUSTOMER_LETTER_PDF_TEST', true);
final class LetterPdfTestPdo extends PDO
{
    public bool $record = false;
    public array $statements = [];
    private function note(string $sql): void { if ($this->record) $this->statements[]=$sql; }
    public function exec(string $statement): int|false { $this->note($statement);return parent::exec($statement); }
    public function prepare(string $query, array $options=[]): PDOStatement|false { $this->note($query);return parent::prepare($query,$options); }
    public function query(string $query, ?int $fetchMode=null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $this->note($query);return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$fetchModeArgs);
    }
}
require __DIR__.'/tenant_offer_workflow_mariadb_test.php';
