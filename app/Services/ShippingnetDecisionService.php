<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

/** Server-owned, reviewable decisions. Registry data never comes from the browser. */
final class ShippingnetDecisionService
{
    public const ACTIONS=[
        'new_vies'=>'Neuen Kunden aus VIES anlegen, mit Shipping.net ergänzen',
        'correct_vies'=>'WeConnect mit VIES korrigieren, mit Shipping.net ergänzen',
        'preserve_vies'=>'Mit VIES korrigieren, bisherige WeConnect-Adresse als Niederlassung erhalten',
        'new_branch'=>'WeConnect beibehalten, Shipping.net als Niederlassung übernehmen',
        'assign'=>'Vorhandener Hauptadresse / Niederlassung zuordnen',
    ];
    public function __construct(private readonly PDO $pdo,private readonly ?string $queueDirectory=null,private readonly ?string $sourceDirectory=null) {}

    private function row(array $input): array
    {
        $line=(int)($input['line'] ?? 0);$job=(string)($input['job_id'] ?? '');$run=(int)($input['run_id'] ?? 0);
        if ($line<2 || ($job!=='')===($run>0)) throw new RuntimeException('Eindeutige Importquelle fehlt.');
        if ($job!=='') return (new ShippingnetAddressQueue($this->pdo,$this->queueDirectory,$this->sourceDirectory))->previewRow($job,$line);
        $repo=new ShippingnetAddressRepository($this->pdo);
        if ($run!==$repo->latestRunId()) throw new RuntimeException('Bitte den neuesten Importbericht verwenden.');
        $report=$repo->run($run);
        foreach (json_decode($report['result_json'],true,512,JSON_THROW_ON_ERROR)['rows'] as $row) if ((int)$row['line']===$line) return $row;
        throw new RuntimeException('Importzeile nicht gefunden.');
    }
    private function state(bool $lock=false): array
    {
        $suffix=$lock && $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql' ? ' FOR UPDATE' : '';
        $state=[];
        foreach (['customers','customer_addresses','customer_external_ids'] as $table) $state[$table]=$this->pdo->query('SELECT * FROM '.$table.' ORDER BY id'.$suffix)->fetchAll(PDO::FETCH_ASSOC);
        return $state;
    }
    private static function hash(array $value): string {return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));}
    private static function uid(string $value): string {return (string)VatNumberService::normalize($value)['display'];}
    private static function addressKey(array $value): string
    {
        $fields=ShippingnetAddressFormatService::fields($value);
        if ($fields['error']!=='') throw new RuntimeException($fields['error']);
        $parts=[];
        foreach (['street','zip','city','country_code'] as $key) {
            if ($fields[$key]==='') throw new RuntimeException('Vollständige Adresse mit Straße, PLZ, Ort und Land erforderlich.');
            $parts[]=ShippingnetTextNormalizer::key($fields[$key],$key);
        }
        return implode('|',$parts);
    }
    private static function sameAddress(array $left,array $right): bool
    {
        try {return self::addressKey($left)===self::addressKey($right);} catch (RuntimeException) {return false;}
    }
    public function preview(array $input,?callable $http=null): array
    {
        $input=array_intersect_key($input,array_flip(['job_id','run_id','line','decision','customer_id','address_id']));
        $row=$this->row($input);
        $vies=in_array($input['decision'] ?? '',['new_vies','correct_vies','preserve_vies'],true) ? ShippingnetViesService::checkRow($row,$http) : [];
        $state=$this->state();$plan=self::plan($row,$input,$state,$vies);
        return ['input'=>$input,'source_hash'=>self::hash($row),'state_hash'=>self::hash($state),'vies'=>$vies,'plan'=>$plan,'expires'=>time()+900];
    }
    public static function plan(array $row,array $input,array $state,array $vies): array
    {
        $action=(string)($input['decision'] ?? '');
        if (!isset(self::ACTIONS[$action]) || !in_array($row['status'],['matched','manual','branch'],true)) throw new RuntimeException('Keine zulässige Entscheidung für diese Importzeile.');
        $source=ShippingnetAddressComparisonService::source($row['data']);
        $source=array_replace($source,array_intersect_key(ShippingnetAddressFormatService::fields($source),$source));
        $sourceKey=self::addressKey($source);$uid=self::uid($source['uid_number']);
        $id=$action==='new_vies' ? 0 : (int)($input['customer_id'] ?? 0);
        $customers=array_column($state['customers'],null,'id');$customer=$customers[$id] ?? null;
        if ($action!=='new_vies' && !$customer) throw new RuntimeException('Bitte das bestehende Unternehmen auswählen.');
        if ($customer && $uid!=='' && !empty($customer['uid_number']) && self::uid($customer['uid_number'])!==$uid) throw new RuntimeException('Die UID des gewählten Unternehmens widerspricht der Import-UID.');
        $registry=in_array($action,['new_vies','correct_vies','preserve_vies'],true);
        if ($registry) {
            if (empty($vies['ok']) || empty($vies['valid']) || $uid==='' || self::uid((string)($vies['uid'] ?? ''))!==$uid) throw new RuntimeException('Eine gültige VIES-Prüfung der Import-UID ist erforderlich.');
            if (!empty($vies['address_format_error']) || empty($vies['address_fields'])) throw new RuntimeException('Die VIES-Adresse ist nicht eindeutig auswertbar. Manuell prüfen.');
            foreach ($customers as $other) if ((int)$other['id']!==$id && !empty($other['uid_number']) && self::uid($other['uid_number'])===$uid) throw new RuntimeException('Diese UID ist bereits bei einem anderen Unternehmen hinterlegt. Bestehenden Kunden prüfen.');
        }
        $ops=[];$notes=[];
        $add=static function(string $table,string $ref,array $values,?array $before=null)use(&$ops):void {$ops[]=['table'=>$table,'ref'=>$ref,'values'=>$values,'before'=>$before];};
        $main=$customer ?: [];
        if ($registry) {
            $main=array_intersect_key($source,array_flip(['name','street','zip','city','country_code','uid_number']));
            foreach (['street','zip','city','country_code'] as $key) if (trim((string)($vies['address_fields'][$key] ?? ''))!=='') $main[$key]=$vies['address_fields'][$key];
            $main['name']=trim((string)($customer['name'] ?? ''))!=='' ? $customer['name'] : $source['name'];
            $main['legal_name']=trim((string)($vies['name'] ?? ''))!=='' ? $vies['name'] : (trim((string)($customer['legal_name'] ?? ''))!=='' ? $customer['legal_name'] : $source['legal_name']);
            $main['uid_number']=$uid;self::addressKey($main);
            if ($customer && ShippingnetAddressFormatService::format($customer)!==ShippingnetAddressFormatService::format($main)) {
                if (array_key_exists('street_addition',$customer)) $main['street_addition']=null;
                if (array_key_exists('region_id',$customer)) $main['region_id']=null;
            }
            // Contacts are filled only when missing; no empty registry value deletes data.
            foreach (['phone'=>'AddressTel1','email'=>'AddressEmail'] as $key=>$column) $main[$key]=trim((string)($customer[$key] ?? ''))!=='' ? $customer[$key] : (string)($row['data'][$column] ?? '');
            $main['name_addition']=trim((string)($customer['name_addition'] ?? ''))!=='' ? $customer['name_addition'] : trim(implode(' ',array_map(static fn($key)=>(string)($row['data'][$key] ?? ''),['AddressName2','AddressName3','AddressName4'])));
        }
        $branches=[];
        foreach ($state['customer_addresses'] as $address) if ((int)$address['customer_id']===$id) $branches[]=$address;
        $branch=static function(array $address)use(&$branches,$add): string {
            $key=self::addressKey($address);$matches=[];
            foreach ($branches as $existing) {
                try {$same=self::addressKey($existing)===$key;} catch (RuntimeException) {$same=false;}
                if ($same) $matches[]=$existing;
            }
            if (count($matches)>1) throw new RuntimeException('Mehrere vorhandene Niederlassungen haben diese Adresse. Bitte zuerst bereinigen.');
            if ($matches) return $matches[0]['_ref'] ?? (string)$matches[0]['id'];
            $ref='branch:'.count($branches);
            $values=array_intersect_key($address,array_flip(['name','street','zip','city','country_code']));
            $notes=[];
            if (!empty($address['name_addition'])) $notes[]='Ergänzender Firmenname: '.$address['name_addition'];
            if (!empty($address['street_addition'])) $notes[]='Adresszusatz: '.$address['street_addition'];
            if ($notes) $values['note']=implode("\n",$notes);
            $values+=['customer_id'=>'@customer','address_type'=>'branch','label'=>mb_substr((string)$address['name'].' · '.(string)$address['city'],0,150)];
            $add('customer_addresses',$ref,$values);$branches[]=$address+['_ref'=>$ref];return $ref;
        };
        $oldBranch=null;
        if ($action==='preserve_vies') {
            if (self::sameAddress($customer,$main)) throw new RuntimeException('Die bisherige Hauptadresse entspricht bereits VIES; keine Niederlassung erforderlich.');
            $oldBranch=$branch($customer);
            $notes[]='Bisherige Hauptadresse als Niederlassung erhalten (vorhandene Adresse wird wiederverwendet).';
        }
        if ($action==='assign') {
            $targetId=(int)($input['address_id'] ?? 0);$target=$targetId ? (array_column($branches,null,'id')[$targetId] ?? null) : $customer;
            if (!$target || ($targetId && (int)$target['customer_id']!==$id)) throw new RuntimeException('Die Zieladresse gehört nicht zum ausgewählten Unternehmen.');
            if (self::addressKey($target)!==$sourceKey) throw new RuntimeException('Shipping.net-Adresse und ausgewählte Adresse stimmen nicht überein. Niederlassung prüfen.');
            $targetRef=$targetId ? (string)$targetId : null;
        } elseif ($action==='new_branch') {
            $targetRef=self::sameAddress($main,$source) ? null : $branch($source);
        } else {
            $targetRef=self::sameAddress($main,$source) ? null : $branch($source);
            if ($targetRef!==null) $notes[]='Abweichende Shipping.net-Adresse wird einer Niederlassung zugeordnet.';
        }
        $mapping=null;
        foreach ($state['customer_external_ids'] as $existing) {
            if ($existing['source']!=='shippingnet' || empty($existing['is_active'])) continue;
            if ((string)$existing['source_customer_number']===(string)$row['number']) {
                if ($mapping || (int)$existing['customer_id']!==$id) throw new RuntimeException('Shipping.net-Nummer ist mehrdeutig oder einem anderen Kunden zugeordnet.');
                $mapping=$existing;continue;
            }
            if ($oldBranch!==null && (int)$existing['customer_id']===$id && empty($existing['customer_address_id'])) {
                $add('customer_external_ids',(string)$existing['id'],['customer_address_id'=>'@'.$oldBranch],$existing);
            } elseif ($registry && $customer && (int)$existing['customer_id']===$id && empty($existing['customer_address_id']) && !self::sameAddress($customer,$main)) {
                throw new RuntimeException('Weitere Shipping.net-Zuordnungen hängen an der bisherigen Hauptadresse. Variante mit Erhalt als Niederlassung wählen.');
            }
        }
        foreach ($customers as $other) if ((string)($other['external_customer_id'] ?? '')===(string)$row['number'] && (int)$other['id']!==$id) throw new RuntimeException('Shipping.net-Nummer ist bereits an einem anderen Kunden hinterlegt.');
        if ($registry) {
            $legacy=(string)($customer['external_customer_id'] ?? '');
            if ($oldBranch!==null && $legacy!=='' && $legacy!==(string)$row['number']) {
                $found=false;
                foreach ($state['customer_external_ids'] as $existing) if ($existing['source']==='shippingnet' && !empty($existing['is_active']) && (string)$existing['source_customer_number']===$legacy) {$found=true;if ((int)$existing['customer_id']!==$id) throw new RuntimeException('Bisherige externe Kundennummer ist widersprüchlich.');}
                if (!$found) $add('customer_external_ids','legacy',['source'=>'shippingnet','customer_id'=>'@customer','customer_address_id'=>'@'.$oldBranch,'source_customer_number'=>$legacy,'source_customer_name'=>$customer['name'],'is_active'=>1]);
            } elseif ($customer && $legacy!=='' && $legacy!==(string)$row['number'] && !self::sameAddress($customer,$main)) throw new RuntimeException('Bisherige Kundennummer benötigt den Erhalt der alten Hauptadresse.');
            $main['external_customer_id']=$targetRef===null ? (string)$row['number'] : ($oldBranch!==null || $legacy===(string)$row['number'] ? null : ($legacy ?: null));
            // Main update must precede branches so a new customer ID is available.
            array_unshift($ops,['table'=>'customers','ref'=>'customer','values'=>$main,'before'=>$customer]);
        } elseif ($customer && $targetRef!==null && (string)($customer['external_customer_id'] ?? '')===(string)$row['number']) {
            $add('customers','customer',['external_customer_id'=>null],$customer);
        }
        $add('customer_external_ids',$mapping ? (string)$mapping['id'] : 'mapping',[
            'source'=>'shippingnet','external_address_id'=>$row['data']['ID'],'customer_id'=>'@customer','customer_address_id'=>$targetRef===null ? null : '@'.$targetRef,
            'source_customer_number'=>$row['number'],'source_customer_name'=>$row['data']['AddressName1'],'is_active'=>1,'is_customer_flag'=>$row['is_customer_flag'] ?? null,
            'shippingnet_missing_since'=>null,'shippingnet_missing_ack_at'=>null,
        ],$mapping);
        return ['decision'=>$action,'label'=>self::ACTIONS[$action],'customer_id'=>$id,'target_ref'=>$targetRef,'operations'=>$ops,'notes'=>$notes,'target_address'=>ShippingnetAddressFormatService::format($targetRef===null ? $main : $source)];
    }
    public function apply(array $preview,int $actor): array
    {
        ShippingnetAddressWriteGate::assert();
        if (($preview['expires'] ?? 0)<time()) throw new RuntimeException('Vorschau abgelaufen. Bitte erneut prüfen.');
        $root=(new ShippingnetAddressImportService($this->pdo,$this->sourceDirectory))->root();
        if (is_link($root.'/.companies.lock')) throw new RuntimeException('Ungültige Import-Sperre.');
        $lock=fopen($root.'/.companies.lock','c');
        if (!$lock) throw new RuntimeException('Import-Sperre nicht verfügbar.');
        try {
            if (!flock($lock,LOCK_EX|LOCK_NB)) throw new RuntimeException('Ein Import läuft. Bitte später erneut prüfen.');
            $row=$this->row($preview['input']);
            if (self::hash($row)!==$preview['source_hash']) throw new RuntimeException('Importquelle geändert. Neue Vorschau erforderlich.');
            $this->pdo->beginTransaction();
            try {
                $state=$this->state(true);
                if (self::hash($state)!==$preview['state_hash']) throw new RuntimeException('Stammdaten wurden inzwischen geändert. Neue Vorschau erforderlich.');
                $plan=self::plan($row,$preview['input'],$state,$preview['vies']);
                $refs=['customer'=>$plan['customer_id']];$now=date('Y-m-d H:i:s');
                foreach ($plan['operations'] as $op) {
                    $values=$op['values'];
                    foreach ($values as $field=>&$value) if (in_array($field,['customer_id','customer_address_id'],true) && is_string($value) && str_starts_with($value,'@')) {
                        $ref=substr($value,1);$value=ctype_digit($ref) ? (int)$ref : ($refs[$ref] ?? throw new RuntimeException('Ungültige Zielreferenz.'));
                    }
                    unset($value);
                    $values+=['updated_by'=>$actor ?: null,'updated_at'=>$now];
                    if ($op['table']==='customer_external_ids') $values['shippingnet_seen_at']=$now;
                    if ($op['before']) {
                        $recordId=(int)$op['before']['id'];
                        if ($op['table']==='customers' && isset($values['country_code']) && ($op['before']['country_code'] ?? '')!==$values['country_code'] && array_key_exists('region_id',$op['before'])) $values['region_id']=null;
                        $this->pdo->prepare('UPDATE '.$op['table'].' SET '.implode(',',array_map(static fn($key)=>$key.'=?',array_keys($values))).' WHERE id=?')->execute([...array_values($values),$recordId]);
                    } else {
                        $values+=['created_by'=>$actor ?: null,'created_at'=>$now];
                        if ($op['table']==='customers') $values+=['main_customer_number'=>CustomerNumberService::reserveUnique($this->pdo),'source'=>'import'];
                        $this->pdo->prepare('INSERT INTO '.$op['table'].' ('.implode(',',array_keys($values)).') VALUES ('.implode(',',array_fill(0,count($values),'?')).')')->execute(array_values($values));
                        $recordId=(int)($this->pdo instanceof \App\Core\AuditedPDO && $this->pdo->auditEnabled() ? $this->pdo->lastInsertIdForTable($op['table']) : $this->pdo->lastInsertId());
                    }
                    $refs[$op['ref']]=$recordId;
                }
                $addressId=$plan['target_ref']===null ? 0 : (ctype_digit($plan['target_ref']) ? (int)$plan['target_ref'] : $refs[$plan['target_ref']]);
                if (!empty($preview['input']['run_id'])) {
                    $repo=new ShippingnetAddressRepository($this->pdo);$run=$repo->run((int)$preview['input']['run_id']);$report=json_decode($run['result_json'],true,512,JSON_THROW_ON_ERROR);
                    foreach ($report['rows'] as &$saved) if ((int)$saved['line']===(int)$row['line']) $saved=array_replace($saved,['status'=>'matched','action'=>'assign','customer_id'=>$refs['customer'],'customer_address_id'=>$addressId ?: null,'message'=>$plan['label'],'resolved_at'=>$now,'resolved_by'=>$actor]);
                    unset($saved);$report['counts']=array_count_values(array_column($report['rows'],'status'));
                    $repo->updateRun((int)$preview['input']['run_id'],['result_json'=>json_encode($report,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
                }
                $this->pdo->commit();return ['customer_id'=>$refs['customer'],'address_id'=>$addressId,'decision'=>$plan['decision']];
            } catch (Throwable $e) {if ($this->pdo->inTransaction()) $this->pdo->rollBack();throw $e;}
        } finally {flock($lock,LOCK_UN);fclose($lock);}
    }
}
