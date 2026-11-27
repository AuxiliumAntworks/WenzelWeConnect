<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use RuntimeException;

final class ShippingnetAddressRepository
{
    public function __construct(private readonly PDO $pdo) {}

    public function snapshot(bool $lock = false): array
    {
        $suffix=$lock && $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        return [
            'customers'=>$this->pdo->query('SELECT id,main_customer_number,external_customer_id,name,legal_name,zip,city,country_code,street,uid_number FROM customers'.$suffix)->fetchAll(PDO::FETCH_ASSOC),
            'addresses'=>$this->pdo->query('SELECT id,customer_id,label,name,street,zip,city,country_code FROM customer_addresses'.$suffix)->fetchAll(PDO::FETCH_ASSOC),
            'mappings'=>$this->pdo->query("SELECT * FROM customer_external_ids WHERE source='shippingnet' AND is_active=1".$suffix)->fetchAll(PDO::FETCH_ASSOC),
            // Branches kept by the leading system decide between identical branches (user decision 21.11.2026).
            'leading_branches'=>ShippingnetLeadingSourceLinks::branchIds($this->pdo),
        ];
    }

    public function persist(array $plan, string $filename, string $hash, int $mtime, int $actor): array
    {
        if (!$this->pdo->inTransaction()) throw new RuntimeException('Adressabgleich benötigt eine Transaktion.');
        $now=date('Y-m-d H:i:s');
        $plan=$this->applyRows($plan,$actor);
        foreach ($plan['missing'] as $missing) if ($missing['new_missing']) {
            $this->update('customer_external_ids', (int)$missing['id'], ['shippingnet_missing_since'=>$now,'shippingnet_missing_ack_at'=>null,'updated_at'=>$now]);
        }
        // Any readable returning number clears the absence warning, even if its current row is invalid/excluded.
        foreach ($this->snapshot()['mappings'] as $mapping) if (!empty($mapping['shippingnet_missing_since']) && in_array('#'.$mapping['source_customer_number'], $plan['seen'], true)) {
            $this->update('customer_external_ids',(int)$mapping['id'],['shippingnet_missing_since'=>null,'shippingnet_missing_ack_at'=>null,'updated_at'=>$now]);
        }
        $plan['simulation']=false;
        $plan['counts']=array_count_values(array_column($plan['rows'],'status'));
        $id=$this->insert('shippingnet_address_runs',['filename'=>$filename,'sha256'=>$hash,'source_mtime'=>$mtime,'status'=>'completed','result_json'=>json_encode($plan,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'notification_status'=>'pending','created_by'=>$actor ?: null,'created_at'=>$now]);
        return $plan + ['id'=>$id];
    }

    public function applyRows(array $plan, int $actor): array
    {
        if (!$this->pdo->inTransaction()) throw new RuntimeException('Zuordnung benötigt eine Transaktion.');
        $now=date('Y-m-d H:i:s');$createdBranches=[];
        foreach ($plan['rows'] as &$row) {
            if ($row['action'] === '') continue;
            $data=$row['data'];
            $customerId=(int)$row['customer_id']; $addressId=$row['customer_address_id'] ? (int)$row['customer_address_id'] : null;
            $values=['name'=>$data['AddressName1'],'street'=>$data['AddressLine1'],'zip'=>$data['AddressPostalCode'],'city'=>$data['AddressCity'],'country_code'=>$data['AddressCountryID'],'updated_by'=>$actor ?: null,'updated_at'=>$now];
            if ($row['action'] === 'new_customer') {
                $number=CustomerNumberService::reserveUnique($this->pdo);
                $customerId=$this->insert('customers', $values + ['legal_name'=>$data['AddressName1'],'main_customer_number'=>$number,'external_customer_id'=>$row['number'],'uid_number'=>($data['_uid'] ?? '') ?: null,'name_addition'=>mb_substr(trim(implode(' ',[$data['AddressName2'],$data['AddressName3'],$data['AddressName4']])),0,255),'phone'=>$data['AddressTel1'],'email'=>$data['AddressEmail'],'source'=>'import','created_by'=>$actor ?: null,'created_at'=>$now]);
            } elseif (in_array($row['action'],['new_branch','auto_branch','move_new_branch'],true) && ($row['branch_key'] ?? '')!=='' && isset($createdBranches[$row['branch_key']])) {
                // Several numbers of one company with the same new address share one branch (user decision 21.11.2026).
                $addressId=$createdBranches[$row['branch_key']];
            } elseif (in_array($row['action'],['new_branch','auto_branch','move_new_branch'],true)) {
                $addressId=$this->insert('customer_addresses', $values + ['customer_id'=>$customerId,'address_type'=>'branch','label'=>mb_substr($data['AddressName1'].' · '.$row['number'],0,150),'created_by'=>$actor ?: null,'created_at'=>$now]);
                if (($row['branch_key'] ?? '')!=='') $createdBranches[$row['branch_key']]=$addressId;
            } elseif ($row['action'] === 'sync' && empty($row['link_only'])) {
                if ($addressId) $this->update('customer_addresses', $addressId, $values);
                else {
                    if (($data['_uid'] ?? '') !== '') $values['uid_number']=$data['_uid'];
                    $current=$this->comparisonCustomers([$customerId])[$customerId];
                    $updates=$values + ['legal_name'=>$data['AddressName1'],'name_addition'=>mb_substr(trim(implode(' ',[$data['AddressName2'],$data['AddressName3'],$data['AddressName4']])),0,255),'phone'=>$data['AddressTel1'],'email'=>$data['AddressEmail']];
                    foreach (array_keys($updates) as $field) if (!in_array($field,['updated_by','updated_at'],true) && trim((string)($current[$field] ?? ''))!=='') unset($updates[$field]);
                    $this->update('customers', $customerId, $updates);
                }
            }
            // Manual and identity-based assignments only link; existing data syncs on the next run.
            $mapping=['source'=>'shippingnet','external_address_id'=>$data['ID'],'customer_id'=>$customerId,'customer_address_id'=>$addressId,'source_customer_number'=>$row['number'],'source_customer_name'=>$data['AddressName1'],'is_active'=>1,'is_customer_flag'=>$row['is_customer_flag'],'shippingnet_seen_at'=>$now,'shippingnet_missing_since'=>null,'shippingnet_missing_ack_at'=>null,'updated_by'=>$actor ?: null,'updated_at'=>$now];
            if ($row['mapping_id']) $this->update('customer_external_ids', (int)$row['mapping_id'], $mapping);
            else $row['mapping_id']=$this->insert('customer_external_ids', $mapping + ['created_by'=>$actor ?: null,'created_at'=>$now]);
            $row['customer_id']=$customerId; $row['customer_address_id']=$addressId;
            $row['message']=match($row['action']) {
                'sync'=>'Automatisch zugeordnet und abgeglichen.',
                'auto_assign'=>'Automatisch über gleiche UID und Adresse zugeordnet. Shipping.net-Kundennummer ergänzt.',
                'auto_branch'=>'Automatisch über gleiche UID zugeordnet; Niederlassung angelegt und Shipping.net-Kundennummer verknüpft.',
                'move_branch'=>'Shipping.net-Adresse ist eine Niederlassung; Shipping.net-Kundennummer von der Hauptadresse an die Niederlassung umgehängt.',
                'move_new_branch'=>'Shipping.net-Adresse als Niederlassung angelegt; Shipping.net-Kundennummer von der Hauptadresse dorthin umgehängt.',
                default=>'Manuelle Entscheidung gespeichert.',
            };
            $row['status']='matched';
        }
        unset($row);
        return $plan;
    }

    public function latestRunId(): int
    {
        return (int)$this->pdo->query("SELECT MAX(id) FROM shippingnet_address_runs WHERE status='completed'")->fetchColumn();
    }

    public function failed(string $filename, string $hash, int $mtime, string $error, int $actor): array
    {
        $plan=['simulation'=>false,'rows'=>[],'missing'=>[],'error'=>$error];
        $id=$this->insert('shippingnet_address_runs',['filename'=>$filename,'sha256'=>$hash,'source_mtime'=>$mtime,'status'=>'invalid','result_json'=>json_encode($plan,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'notification_status'=>'pending','created_by'=>$actor ?: null,'created_at'=>date('Y-m-d H:i:s')]);
        return $plan + ['id'=>$id];
    }

    public function run(int $id): ?array
    {
        $stmt=$this->pdo->prepare('SELECT * FROM shippingnet_address_runs WHERE id=?'); $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    public function runPage(int $id, int $page, string $category = ''): array
    {
        $category=ShippingnetAddressResultService::category($category);
        $length=$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite' ? "json_array_length(result_json,'$.rows')" : "JSON_LENGTH(result_json,'$.rows')";
        $stmt=$this->pdo->prepare("SELECT id,filename,created_at,status,notification_status,notification_error,JSON_REMOVE(result_json,'$.rows') AS metadata,".$length.' AS total FROM shippingnet_address_runs WHERE id=?');
        $stmt->execute([$id]);$run=$stmt->fetch(PDO::FETCH_ASSOC);
        if (!$run) throw new RuntimeException('Importlauf nicht gefunden.');
        $plan=json_decode($run['metadata'],true,512,JSON_THROW_ON_ERROR);
        $plan['total_rows']=(int)$run['total'];$plan['category']=$category;
        if (!isset($plan['counts'])) {
            $plan['counts']=[];
            foreach (array_keys(ShippingnetAddressResultService::LABELS) as $status) $plan['counts'][$status]=count($this->categoryIndices($id,$status));
        }
        $indices=$category!=='' ? $this->categoryIndices($id,$category) : ($plan['total_rows'] ? range(0,$plan['total_rows']-1) : []);
        $selection=ShippingnetAddressResultService::page($indices,$page);
        $plan=array_replace($plan,array_diff_key($selection,['indices'=>true]));
        $fields=[];
        foreach ($selection['indices'] as $i) $fields[]="JSON_EXTRACT(result_json,'$.rows[".$i."]') AS row_".$i;
        $plan['rows']=[];
        if ($fields) {
            $stmt=$this->pdo->prepare('SELECT '.implode(',',$fields).' FROM shippingnet_address_runs WHERE id=?');$stmt->execute([$id]);
            foreach ($stmt->fetch(PDO::FETCH_ASSOC) as $json) if ($json !== null) $plan['rows'][]=json_decode($json,true,512,JSON_THROW_ON_ERROR);
        }
        unset($run['metadata'],$run['total']);return ['run'=>$run,'plan'=>$plan];
    }
    private function categoryIndices(int $id,string $category): array
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite') {
            $stmt=$this->pdo->prepare("SELECT CAST(j.key AS INTEGER) FROM shippingnet_address_runs r, json_each(r.result_json,'$.rows') j WHERE r.id=? AND json_extract(j.value,'$.status')=? ORDER BY CAST(j.key AS INTEGER)");
            $stmt->execute([$id,$category]);return array_map('intval',$stmt->fetchAll(PDO::FETCH_COLUMN));
        }
        $stmt=$this->pdo->prepare("SELECT JSON_SEARCH(result_json,'all',?,NULL,'$.rows[*].status') FROM shippingnet_address_runs WHERE id=?");
        $stmt->execute([$category,$id]);$paths=json_decode((string)$stmt->fetchColumn(),true);
        $indices=[];
        foreach ((array)$paths as $path) if (preg_match('/^\\$\\.rows\\[(\\d+)\\]\\.status$/D',$path,$match)) $indices[]=(int)$match[1];
        sort($indices,SORT_NUMERIC);return $indices;
    }
    public function comparisonCustomers(array $ids): array
    {
        $ids=array_values(array_unique(array_filter(array_map('intval',$ids),static fn($id)=>$id>0)));
        if (!$ids) return [];
        $stmt=$this->pdo->prepare('SELECT id,main_customer_number,external_customer_id,name,legal_name,name_addition,street,zip,city,country_code,uid_number,phone,email FROM customers WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).')');
        $stmt->execute($ids);$customers=array_column($stmt->fetchAll(PDO::FETCH_ASSOC),null,'id');
        $stmt=$this->pdo->prepare("SELECT customer_id,customer_address_id,source_customer_number FROM customer_external_ids WHERE source='shippingnet' AND is_active=1 AND customer_id IN (".implode(',',array_fill(0,count($ids),'?')).') ORDER BY id');
        $stmt->execute($ids);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $mapping) {
            $id=(int)$mapping['customer_id'];
            if (isset($customers[$id])) $customers[$id]['shippingnet_numbers'][(int)($mapping['customer_address_id'] ?? 0)][]=(string)$mapping['source_customer_number'];
        }
        $checks=$this->latestVatChecks(array_keys($customers));
        foreach ($customers as $id=>&$customer) $customer['latest_vat_check']=$checks[$id] ?? null;
        unset($customer);
        return $customers;
    }
    private function latestVatChecks(array $ids): array
    {
        if (!$ids || !\App\Core\DatabaseSchema::tableExists($this->pdo,'customer_vat_checks')) return [];
        // Latest attempt, including failures; never silently reuse an older successful result.
        $stmt=$this->pdo->prepare('SELECT v.customer_id,v.uid_checked,v.uid_input,v.checked_at,v.check_ok,v.is_valid,v.message,
            v.name_match_score,v.address_match_score,v.name_match_status,v.address_match_status,
            v.vies_name,v.vies_address,v.system_name,v.system_address,v.comparison_summary
            FROM customer_vat_checks v WHERE v.customer_id IN ('.implode(',',array_fill(0,count($ids),'?')).')
            AND v.id=(SELECT latest.id FROM customer_vat_checks latest WHERE latest.customer_id=v.customer_id ORDER BY latest.checked_at DESC,latest.id DESC LIMIT 1)');
        $stmt->execute($ids);return array_column($stmt->fetchAll(PDO::FETCH_ASSOC),null,'customer_id');
    }
    public function comparisonAddresses(array $ids): array
    {
        $ids=array_values(array_unique(array_filter(array_map('intval',$ids),static fn($id)=>$id>0)));
        if (!$ids) return [];
        $stmt=$this->pdo->prepare('SELECT id,customer_id,label,name,street,zip,city,country_code FROM customer_addresses WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).')');
        $stmt->execute($ids);return array_column($stmt->fetchAll(PDO::FETCH_ASSOC),null,'id');
    }
    public function existing(string $file, string $hash): ?array
    {
        $stmt=$this->pdo->prepare('SELECT * FROM shippingnet_address_runs WHERE filename=? AND sha256=?'); $stmt->execute([$file,$hash]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    public function runs(): array { return $this->pdo->query('SELECT id,filename,status,created_at,notification_status,notification_error FROM shippingnet_address_runs ORDER BY id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC); }
    public function latestMtime(): int { return (int)$this->pdo->query("SELECT MAX(source_mtime) FROM shippingnet_address_runs WHERE status='completed'")->fetchColumn(); }
    public function updateRun(int $id, array $values): void { $this->update('shippingnet_address_runs',$id,$values); }
    public function acknowledge(int $id): void
    {
        $stmt=$this->pdo->prepare("UPDATE customer_external_ids SET shippingnet_missing_ack_at=? WHERE id=? AND source='shippingnet' AND shippingnet_missing_since IS NOT NULL");
        $stmt->execute([date('Y-m-d H:i:s'),$id]);
    }
    public function customerStatus(int $customerId): array
    {
        $stmt=$this->pdo->prepare("SELECT source_customer_number,is_customer_flag,shippingnet_seen_at,shippingnet_missing_since,shippingnet_missing_ack_at FROM customer_external_ids WHERE customer_id=? AND source='shippingnet' AND is_active=1");
        $stmt->execute([$customerId]); return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    public function search(string $query): array
    {
        $query=trim($query);
        if ($query === '') return [];
        $stmt=$this->pdo->prepare('SELECT id,name,main_customer_number,zip,city FROM customers WHERE name LIKE ? OR main_customer_number LIKE ? OR external_customer_id LIKE ? OR city LIKE ? ORDER BY name,id LIMIT 30');
        $stmt->execute(array_fill(0,4,'%'.$query.'%')); return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    public function addresses(int $customerId): array
    {
        $stmt=$this->pdo->prepare('SELECT id,customer_id,label,name,street,zip,city,country_code FROM customer_addresses WHERE customer_id=? ORDER BY label,name,id');
        $stmt->execute([$customerId]); return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    private function insert(string $table, array $values): int
    {
        $this->pdo->prepare('INSERT INTO '.$table.' ('.implode(',',array_keys($values)).') VALUES ('.implode(',',array_fill(0,count($values),'?')).')')->execute(array_values($values));
        $id=$this->pdo instanceof \App\Core\AuditedPDO && $this->pdo->auditEnabled() ? $this->pdo->lastInsertIdForTable($table) : $this->pdo->lastInsertId();
        if (!(int)$id) throw new RuntimeException('Neue Datensatz-ID konnte nicht ermittelt werden.');
        return (int)$id;
    }
    private function update(string $table, int $id, array $values): void
    {
        $sets=array_map(static fn($key) => $key.'=?',array_keys($values));
        $this->pdo->prepare('UPDATE '.$table.' SET '.implode(',',$sets).' WHERE id=?')->execute([...array_values($values),$id]);
    }
}
