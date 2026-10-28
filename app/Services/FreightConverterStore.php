<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\PermissionConflict;
use DomainException;
use PDO;
use Throwable;

/** Durable per-user converter settings and append-only export/activity records. */
final class FreightConverterStore
{
    public const MAX_BODY = 8388608;
    public const MAX_FILE = 26214400;
    private const KEYS = ['wenzelKonverterGP','wenzelKonverterExporte_v1','wenzelKonverterCsvFormat','settings','reviews'];
    public function __construct(private readonly PDO $pdo) {}

    public function scope(int $actor, array &$session, int $owner = 0, bool $lock = false): array
    {
        $scope = (new FreightConverterAccess($this->pdo))->context($actor, $session, $lock);
        $owner = $owner ?: $actor;
        if ($owner < 1 || ($owner !== $actor && !$scope['sysadmin'])) throw new DomainException('Nicht berechtigt.');
        if ($owner !== $actor) {
            $user=$this->pdo->prepare('SELECT id FROM users WHERE id=?');$user->execute([$owner]);
            if (!$user->fetchColumn()) throw new DomainException('Benutzerbezug ungültig.');
        }
        $scope['owner'] = $owner;
        return $scope;
    }

    public function ready(): void
    {
        foreach (['freight_converter_states','freight_converter_events','freight_converter_files'] as $table) {
            if (!DatabaseSchema::tableExists($this->pdo, $table)) throw new \RuntimeException('Frachtdaten-Datenbankspeicherung fehlt. Migration 469 ausführen.');
        }
    }

    public function load(int $actor, array &$session, int $owner = 0): array
    {
        $scope = $this->scope($actor, $session, $owner);
        $this->ready();
        $s = $this->pdo->prepare('SELECT revision,payload_json FROM freight_converter_states WHERE tenant_id=? AND user_id=?');
        $s->execute([$scope['tenant'],$scope['owner']]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        return ['revision'=>(int)($row['revision']??0),'values'=>$row ? json_decode($row['payload_json'],true,32,JSON_THROW_ON_ERROR) : (object)[], 'initials'=>$this->initials($actor), 'templates'=>(new FreightConverterTemplates($this->pdo))->effective($scope['tenant'])];
    }

    public function initials(int $actor): string
    {
        $s=$this->pdo->prepare('SELECT name,username FROM users WHERE id=? AND status=\'active\'');
        $s->execute([$actor]);$u=$s->fetch(PDO::FETCH_ASSOC);
        if (!$u) throw new DomainException('Benutzer nicht aktiv.');
        return PersonNameService::initials(trim((string)($u['name'] ?: $u['username'])));
    }

    public function save(int $actor, array &$session, int $owner, array $input): array
    {
        $this->ready();
        $key=(string)($input['requestId']??'');
        if (!preg_match('/^[a-f0-9]{32}$/D',$key)) throw new \InvalidArgumentException('Ungültige Vorgangskennung.');
        if (!is_int($input['revision']??null) || $input['revision']<0) throw new \InvalidArgumentException('Ungültige Version.');
        $values=$this->validateValues($input['values']??null);
        $export=$input['export']??null;
        if ($export!==null) $export=$this->validateExport($export);
        $hash=hash('sha256',json_encode([$owner,$input['revision'],$values,$export],JSON_THROW_ON_ERROR));
        $this->pdo->beginTransaction();
        try {
            $scope=$this->scope($actor,$session,$owner,true);$owner=$scope['owner'];$tenant=$scope['tenant'];
            $this->pdo->prepare("INSERT INTO freight_converter_states (tenant_id,user_id,payload_json) VALUES (?,?,'{}') ON DUPLICATE KEY UPDATE user_id=VALUES(user_id)")->execute([$tenant,$owner]);
            $s=$this->pdo->prepare('SELECT revision,payload_json FROM freight_converter_states WHERE tenant_id=? AND user_id=? FOR UPDATE');
            $s->execute([$tenant,$owner]);$old=$s->fetch(PDO::FETCH_ASSOC);
            $s=$this->pdo->prepare('SELECT request_hash,result_json FROM freight_converter_events WHERE tenant_id=? AND actor_id=? AND request_key=?');
            $s->execute([$tenant,$actor,$key]);$receipt=$s->fetch(PDO::FETCH_ASSOC);
            if ($receipt) {
                if (!hash_equals($receipt['request_hash'],$hash)) throw new PermissionConflict('Vorgangskennung bereits mit anderem Inhalt verwendet.');
                $this->pdo->commit();return json_decode($receipt['result_json'],true,32,JSON_THROW_ON_ERROR);
            }
            if ((int)$old['revision']!==$input['revision']) throw new PermissionConflict('Ein anderes Fenster hat die Daten geändert. Bitte neu laden; Ihre offenen Eingaben bleiben bis dahin erhalten.');
            $initials=$this->initials($actor);$now=(int)round(microtime(true)*1000);
            $previous=json_decode($old['payload_json'],true,32,JSON_THROW_ON_ERROR);
            $oldReviews=json_decode($previous['reviews']??'{}',true,32,JSON_THROW_ON_ERROR);
            $reviews=json_decode($values['reviews']??'{}',true,32,JSON_THROW_ON_ERROR);
            foreach ($reviews as $id=>&$review) {
                if (!isset($oldReviews[$id]) || $review!==$oldReviews[$id]) $review=['k'=>$initials,'t'=>$now,'actor'=>$actor];
            }
            unset($review);
            $values['reviews']=json_encode((object)$reviews,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            $payload=['changed'=>array_values(array_filter(self::KEYS,static fn($k)=>($previous[$k]??null)!==($values[$k]??null))),'stateSha256'=>hash('sha256',json_encode($values,JSON_THROW_ON_ERROR))];
            if ($export!==null) {
                // Identity/time come only from the authenticated server context.
                $export['initials']=$initials;$export['time']=$now;
                foreach ($export['rows'] as &$row) {
                    $row['review']=$reviews[$row['reviewKey']]??null;
                    unset($row['reviewKey']);
                }
                unset($row);
                $payload['export']=$export;
            }
            $revision=(int)$old['revision']+1;
            $this->pdo->prepare('UPDATE freight_converter_states SET revision=?,payload_json=?,updated_at=CURRENT_TIMESTAMP(6) WHERE tenant_id=? AND user_id=?')->execute([$revision,json_encode((object)$values,JSON_THROW_ON_ERROR),$tenant,$owner]);
            $result=['revision'=>$revision,'initials'=>$initials,'reviews'=>$values['reviews']];
            $s=$this->pdo->prepare('INSERT INTO freight_converter_events (tenant_id,user_id,actor_id,request_key,request_hash,event_type,initials,payload_json,result_json) VALUES (?,?,?,?,?,?,?,?,?)');
            $s->execute([$tenant,$owner,$actor,$key,$hash,$export===null?'settings.saved':'csv.prepared',$initials,json_encode($payload,JSON_THROW_ON_ERROR),'{}']);
            $result['eventId']=(int)($this->pdo instanceof \App\Core\AuditedPDO && $this->pdo->auditEnabled() ? $this->pdo->lastInsertIdForTable('freight_converter_events') : $this->pdo->lastInsertId());
            $this->pdo->prepare('UPDATE freight_converter_events SET result_json=? WHERE id=?')->execute([json_encode($result,JSON_THROW_ON_ERROR),$result['eventId']]);
            $this->pdo->commit();return $result;
        } catch (Throwable $e) {if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    private function validateValues(mixed $values): array
    {
        if (!is_array($values) || array_diff(array_keys($values),self::KEYS)) throw new \InvalidArgumentException('Ungültige Einstellungen.');
        foreach ($values as $key=>$value) {
            if (!is_string($value) || strlen($value)>self::MAX_BODY) throw new \InvalidArgumentException('Einstellungen zu groß.');
            if ($key==='wenzelKonverterCsvFormat') {
                if (!in_array($value,['import','voll'],true)) throw new \InvalidArgumentException('Ungültiges CSV-Format.');
                continue;
            }
            $decoded=json_decode($value,true,32,JSON_THROW_ON_ERROR);
            if (!is_array($decoded) || count($decoded)>50000) throw new \InvalidArgumentException('Ungültige Einträge.');
            self::validateTree($decoded);
            foreach ($decoded as $id=>$entry) {
                if ($key==='settings') {
                    if ($id==='nurneu') {if (!is_bool($entry)) throw new \InvalidArgumentException('Ungültige Ausgabeoption.');}
                    else {
                        $options=['delim'=>[';',',','TAB'],'datefmt'=>['de','iso'],'decsep'=>[',','.'],'bom'=>['0','1'],'srccol'=>['0','1']];
                        if (!isset($options[$id]) || !in_array($entry,$options[$id],true)) throw new \InvalidArgumentException('Ungültige Ausgabeoption.');
                    }
                } else {
                    if (!is_array($entry) || (!is_int($entry['t']??null) && !is_float($entry['t']??null)) || ($entry['t']??-1)<0) throw new \InvalidArgumentException('Ungültiger Verlaufseintrag.');
                    if ($key==='wenzelKonverterGP' && (!preg_match('/^\d{3,12}$/D',(string)($entry['nr']??'')) || !is_string($entry['name']??null))) throw new \InvalidArgumentException('Ungültige GP-Zuordnung.');
                    if ($key==='wenzelKonverterExporte_v1') {
                        if (isset($entry['d']) && !is_string($entry['d'])) throw new \InvalidArgumentException('Ungültiger Dateiname.');
                        if (isset($entry['v'])) {
                            if (!is_array($entry['v'])) throw new \InvalidArgumentException('Ungültige Verlaufswerte.');
                            foreach ($entry['v'] as $v) if (!is_scalar($v)) throw new \InvalidArgumentException('Ungültiger Verlaufswert.');
                        }
                    }
                    if ($key==='reviews' && (!is_string($entry['k']??null) || strlen($id)>2000)) throw new \InvalidArgumentException('Ungültiger Prüfvermerk.');
                }
            }
        }
        return $values;
    }

    private static function validateTree(array $data): void
    {
        foreach ($data as $key=>$value) {
            if (in_array((string)$key,['__proto__','constructor','prototype'],true) || strlen((string)$key)>2000) throw new \InvalidArgumentException('Ungültiger Schlüssel.');
            if (is_array($value)) self::validateTree($value);
            elseif (!is_scalar($value) && $value!==null) throw new \InvalidArgumentException('Ungültiger Wert.');
            elseif (is_string($value) && strlen($value)>100000) throw new \InvalidArgumentException('Wert zu lang.');
        }
    }

    private function validateExport(mixed $export): array
    {
        if (!is_array($export) || !is_array($export['rows']??null) || !array_is_list($export['rows']) || !$export['rows'] || count($export['rows'])>50000 || !is_string($export['csv']??null) || strlen($export['csv'])>self::MAX_BODY || !in_array($export['format']??null,['import','voll'],true)) throw new \InvalidArgumentException('Ungültiges Exportprotokoll.');
        foreach ($export['rows'] as $row) {
            if (!is_array($row) || array_keys($row)!==['reviewKey','fields'] || !is_string($row['reviewKey']) || !is_array($row['fields']) || !array_is_list($row['fields']) || count($row['fields'])!==10) throw new \InvalidArgumentException('Ungültige Protokollzeile.');
            foreach ($row['fields'] as $v) if (!is_string($v) || strlen($v)>10000) throw new \InvalidArgumentException('Ungültiger Protokollwert.');
        }
        return ['rows'=>$export['rows'],'csv'=>$export['csv'],'format'=>$export['format']];
    }

    public function events(int $actor,array &$session,int $owner,int $before=0): array
    {
        $sco=$this->scope($actor,$session,$owner);$this->ready();
        $s=$this->pdo->prepare("SELECT id,actor_id,initials,created_at FROM freight_converter_events WHERE tenant_id=? AND user_id=? AND event_type='csv.prepared' AND (?=0 OR id<?) ORDER BY id DESC LIMIT 50");
        $s->execute([$sco['tenant'],$sco['owner'],$before,$before]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public function protocol(int $actor,array &$session,int $owner,int $id,bool $csvOnly=false): string
    {
        $sco=$this->scope($actor,$session,$owner);$this->ready();
        $s=$this->pdo->prepare("SELECT payload_json FROM freight_converter_events WHERE id=? AND tenant_id=? AND user_id=? AND event_type='csv.prepared'");
        $s->execute([$id,$sco['tenant'],$sco['owner']]);$json=$s->fetchColumn();
        if (!$json) throw new DomainException('Protokoll nicht verfügbar.');
        $export=json_decode($json,true,32,JSON_THROW_ON_ERROR)['export'];
        if ($csvOnly) return $export['csv'];
        $stream=fopen('php://temp','w+');fwrite($stream,"\xEF\xBB\xBF");
        fputcsv($stream,['Exportzeit','Kürzel','Status','Datei','Vorlage','Frachtzahlerreferenz','Ladedatum','Ladestelle','Entladestelle','Rot (unplausibel)','Gelb (Hinweise)','Geprüft von','Bemerkung'],';','"','',"\r\n");
        foreach ($export['rows'] as $row) {
            $fields=$row['fields'];$note=array_pop($fields);$r=$row['review'];
            $fields=array_merge([date('d.m.Y H:i',(int)($export['time']/1000)),$export['initials']],$fields,[$r ? $r['k'].' '.date('d.m.Y',(int)($r['t']/1000)) : '',$note]);
            fputcsv($stream,$fields,';','"','',"\r\n");
        }
        rewind($stream);$csv=stream_get_contents($stream);fclose($stream);return $csv;
    }
}
