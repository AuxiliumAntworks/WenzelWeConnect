<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;
use PDO;
use Throwable;

final class CustomerAddressDeleteService
{
    public function __construct(private readonly PDO $pdo) {}

    /** Delete only an unreferenced additional address; never the company master record. */
    public function delete(int $customerId,int $addressId): array
    {
        if ($customerId<1 || $addressId<1) throw new DomainException('Unternehmen oder Adresse fehlt.');
        if ($this->pdo->inTransaction()) throw new \LogicException('Adresslöschung benötigt eine eigene Transaktion.');
        $this->pdo->beginTransaction();
        try {
            $lock=$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql' ? ' FOR UPDATE' : '';
            $stmt=$this->pdo->prepare('SELECT * FROM customer_addresses WHERE id=? AND customer_id=?'.$lock);
            $stmt->execute([$addressId,$customerId]);$address=$stmt->fetch(PDO::FETCH_ASSOC);
            if (!$address) throw new DomainException('Die Adresse wurde nicht gefunden oder gehört nicht zu diesem Unternehmen.');
            $labels=['offers'=>'Angebote','customer_contacts'=>'Ansprechpartner','leads'=>'Leads','customer_external_ids'=>'Shipping.net-/Systemzuordnungen','customer_routes'=>'Routen','customer_request_access_tokens'=>'Kundenzugänge','revenue_facts'=>'historische Buchungsverknüpfungen','shippingnet_company_import_rows'=>'Importhistorie','shippingnet_orgunit_mappings'=>'Shipping.net-Zuordnungen'];
            $used=[];
            foreach ($this->references() as [$table,$column]) {
                $stmt=$this->pdo->prepare('SELECT 1 FROM '.$this->identifier($table).' WHERE '.$this->identifier($column).'=? LIMIT 1');
                $stmt->execute([$addressId]);
                if ($stmt->fetchColumn()) $used[$table]=$labels[$table] ?? 'weitere verknüpfte Datensätze';
            }
            if ($used) throw new DomainException('Adresse kann nicht gelöscht werden. Sie wird noch verwendet: '.implode(', ',array_unique($used)).'. Bitte die Zuordnungen zuerst prüfen.');
            $addressBefore=\App\Services\CustomerMasterAudit::snapshot($this->pdo,'address',$addressId)??$address;
            $stmt=$this->pdo->prepare('DELETE FROM customer_addresses WHERE id=? AND customer_id=?');
            $stmt->execute([$addressId,$customerId]);
            \App\Services\CustomerMasterAudit::deleted($this->pdo,'address',$addressId,$customerId,function_exists('current_user_id')?\current_user_id():null,$addressBefore);
            $this->pdo->commit();return $address;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Include ON DELETE SET NULL/CASCADE and legacy references without foreign keys. */
    private function references(): array
    {
        $references=[];
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite') {
            $tables=$this->pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tables as $table) {
                foreach ($this->pdo->query('PRAGMA table_info('.$this->identifier($table).')')->fetchAll(PDO::FETCH_ASSOC) as $column) {
                    if ($this->legacyReference($table,$column['name'])) $references[$table.':'.$column['name']]=[$table,$column['name']];
                }
                foreach ($this->pdo->query('PRAGMA foreign_key_list('.$this->identifier($table).')')->fetchAll(PDO::FETCH_ASSOC) as $key) {
                    if ($key['table']==='customer_addresses') $references[$table.':'.$key['from']]=[$table,$key['from']];
                }
            }
        } else {
            $columns=$this->pdo->query("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND (COLUMN_NAME LIKE '%customer_address_id' OR (TABLE_NAME='customer_request_access_tokens' AND COLUMN_NAME IN ('pickup_address_id','delivery_address_id')))")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($columns as $column) if ($this->legacyReference($column['TABLE_NAME'],$column['COLUMN_NAME'])) $references[$column['TABLE_NAME'].':'.$column['COLUMN_NAME']]=[$column['TABLE_NAME'],$column['COLUMN_NAME']];
            $keys=$this->pdo->query("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='customer_addresses'")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($keys as $key) $references[$key['TABLE_NAME'].':'.$key['COLUMN_NAME']]=[$key['TABLE_NAME'],$key['COLUMN_NAME']];
        }
        return array_values($references);
    }
    private function legacyReference(string $table,string $column): bool
    {
        return $column==='customer_address_id' || str_ends_with($column,'_customer_address_id') || ($table==='customer_request_access_tokens' && in_array($column,['pickup_address_id','delivery_address_id'],true));
    }
    private function identifier(string $name): string
    {
        return '`'.str_replace('`','``',$name).'`';
    }
}
