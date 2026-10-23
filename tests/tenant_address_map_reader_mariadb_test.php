<?php
declare(strict_types=1);
define('TENANT_ADDRESS_MAP_READER_TEST', true);
final class AddressMapReaderTestPdo extends PDO
{
    public mixed $beforeMap = null;
    public function prepare(string $sql, array $options = []): PDOStatement|false
    {
        if ($this->beforeMap && str_starts_with($sql, 'SELECT m.*,c.name customer_name')) {
            $hook = $this->beforeMap; $this->beforeMap = null; $hook();
        }
        return parent::prepare($sql, $options);
    }
}
require __DIR__.'/tenant_offer_workflow_mariadb_test.php';
