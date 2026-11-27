<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

/** Explicit single-field adoption from a server-owned preview/report. */
final class ShippingnetAddressFieldService
{
    public function __construct(private readonly PDO $pdo,private readonly ?string $queueDirectory=null,private readonly ?string $sourceDirectory=null) {}
    public function apply(array $input,int $actor): array
    {
        ShippingnetAddressWriteGate::assert();
        $field=(string)($input['field'] ?? '');
        if (!array_key_exists($field,ShippingnetAddressComparisonService::FIELDS)) throw new RuntimeException('Dieses Feld kann nicht übernommen werden.');
        $customerId=(int)($input['customer_id'] ?? 0);$addressId=(int)($input['address_id'] ?? 0);$line=(int)($input['line'] ?? 0);
        if ($customerId<1 || $addressId<0 || $line<2 || !array_key_exists('expected',$input)) throw new RuntimeException('Unternehmen, Adresse oder Vergleichswert fehlt.');
        $root=(new ShippingnetAddressImportService($this->pdo,$this->sourceDirectory))->root();
        if (is_link($root.'/.companies.lock')) throw new RuntimeException('Ungültige Import-Sperre.');
        $lock=fopen($root.'/.companies.lock','c');
        if (!$lock) throw new RuntimeException('Import-Sperre ist nicht verfügbar.');
        try {
            if (!flock($lock,LOCK_EX|LOCK_NB)) throw new RuntimeException('Ein Abgleich läuft bereits. Bitte nach Abschluss erneut versuchen.');
            $repo=new ShippingnetAddressRepository($this->pdo);
            if (!empty($input['job_id']) && empty($input['run_id'])) {
                $row=(new ShippingnetAddressQueue($this->pdo,$this->queueDirectory,$this->sourceDirectory))->previewRow((string)$input['job_id'],$line);
            } elseif (empty($input['job_id']) && (int)($input['run_id'] ?? 0)>0) {
                if ((int)$input['run_id']!==$repo->latestRunId()) throw new RuntimeException('Bitte den neuesten Abgleich verwenden.');
                $run=$repo->run((int)$input['run_id']);$report=json_decode($run['result_json'],true,512,JSON_THROW_ON_ERROR);$row=null;
                foreach ($report['rows'] as $candidate) if ((int)$candidate['line']===$line) {$row=$candidate;break;}
                if (!$row) throw new RuntimeException('Importzeile nicht gefunden.');
            } else throw new RuntimeException('Eindeutiger Testlauf oder Importbericht fehlt.');
            if (!in_array($row['status'],['matched','manual','branch'],true)) throw new RuntimeException('Fehlerhafte oder ausgeschlossene Zeilen können nicht übernommen werden.');
            $value=ShippingnetAddressComparisonService::source($row['data'])[$field];
            if ($value==='') throw new RuntimeException('Leere Importwerte werden nicht übernommen.');
            $this->pdo->beginTransaction();
            try {
                $snapshot=$repo->snapshot(true);
                $customer=$repo->comparisonCustomers([$customerId])[$customerId] ?? null;
                $address=$addressId ? ($repo->comparisonAddresses([$addressId])[$addressId] ?? null) : null;
                if (!$customer || ($addressId && (!$address || (int)$address['customer_id']!==$customerId))) throw new RuntimeException('Die Zieladresse gehört nicht zum gewählten Unternehmen oder ist nicht mehr vorhanden.');
                $current=ShippingnetAddressComparisonService::target($customer,$address);
                if ($current['fields'][$field] !== (string)$input['expected']) throw new RuntimeException('Der WeConnect-Wert wurde inzwischen geändert. Vergleich neu laden und erneut prüfen.');
                if ($field==='shippingnet_number') {
                    $mappingId=null;$targets=[];
                    foreach ($snapshot['mappings'] as $mapping) {
                        $same=(int)$mapping['customer_id']===$customerId && (int)($mapping['customer_address_id'] ?? 0)===$addressId;
                        if ($same) $targets[]=$mapping;
                        if ((string)$mapping['source_customer_number']===$value && !$same) throw new RuntimeException('Shipping.net-Nummer ist bereits einer anderen Adresse zugeordnet.');
                    }
                    foreach ($snapshot['customers'] as $existing) if ((string)($existing['external_customer_id'] ?? '')===$value && ((int)$existing['id']!==$customerId || $addressId)) throw new RuntimeException('Shipping.net-Nummer ist bereits einer Unternehmenshauptadresse zugeordnet.');
                    if (count($targets)>1 || ($current['fields'][$field]!=='' && $current['fields'][$field]!==$value)) throw new RuntimeException('Die Zieladresse hat bereits eine andere oder mehrdeutige Shipping.net-Zuordnung. Bitte die Nummernverwaltung verwenden.');
                    if (!$addressId && (string)($customer['external_customer_id'] ?? '')!=='' && (string)$customer['external_customer_id']!==$value) throw new RuntimeException('Die bisherige externe Kundennummer widerspricht der Importnummer.');
                    $mappingId=$targets[0]['id'] ?? null;
                    $linked=$repo->applyRows(['rows'=>[array_replace($row,['action'=>'assign','customer_id'=>$customerId,'customer_address_id'=>$addressId ?: null,'mapping_id'=>$mappingId])]],$actor);
                    $before=['shippingnet_number'=>$current['fields'][$field]];$after=['shippingnet_number'=>$value];$table='customer_external_ids';$recordId=$linked['rows'][0]['mapping_id'];
                } else {
                    $table=$addressId && !in_array($field,['uid_number','legal_name','name_addition'],true) ? 'customer_addresses' : 'customers';$recordId=$table==='customers' ? $customerId : $addressId;
                    $stmt=$this->pdo->prepare('SELECT * FROM '.$table.' WHERE id=?');$stmt->execute([$recordId]);$before=$stmt->fetch(PDO::FETCH_ASSOC);
                    $sql='UPDATE '.$table.' SET '.$field.'=?,updated_by=?,updated_at=NOW()';
                    if ($field==='country_code' && $before[$field]!==$value && array_key_exists('region_id',$before)) $sql.=',region_id=NULL';
                    $this->pdo->prepare($sql.' WHERE id=?')->execute([$value,$actor ?: null,$recordId]);
                    $stmt->execute([$recordId]);$after=$stmt->fetch(PDO::FETCH_ASSOC);
                }
                $this->pdo->commit();
                return ['before'=>$before,'after'=>$after,'table'=>$table,'record_id'=>$recordId,'customer_id'=>$customerId,'address_id'=>$addressId,'field'=>$field];
            } catch (Throwable $e) {if ($this->pdo->inTransaction()) $this->pdo->rollBack();throw $e;}
        } finally {flock($lock,LOCK_UN);fclose($lock);}
    }
}
