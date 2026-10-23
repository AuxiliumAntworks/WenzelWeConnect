<?php
declare(strict_types=1);
define('TENANT_OFFER_DOCUMENT_SOURCES_TEST', true);
final class OfferDocumentSourcesTestPdo extends PDO
{
    public bool $record = false;
    public array $statements = [];
    public mixed $beforeSources = null;
    private function note(string $sql): void { if ($this->record) $this->statements[] = $sql; }
    public function exec(string $sql): int|false { $this->note($sql); return parent::exec($sql); }
    public function prepare(string $sql, array $options = []): PDOStatement|false {
        $this->note($sql);
        if ($this->beforeSources && str_starts_with($sql, 'SELECT * FROM offer_documents')) {
            $hook = $this->beforeSources; $this->beforeSources = null; $hook();
        }
        return parent::prepare($sql, $options);
    }
    public function query(string $sql, ?int $mode = null, mixed ...$args): PDOStatement|false {
        $this->note($sql); return $mode === null ? parent::query($sql) : parent::query($sql, $mode, ...$args);
    }
}
require __DIR__.'/tenant_offer_workflow_mariadb_test.php';
