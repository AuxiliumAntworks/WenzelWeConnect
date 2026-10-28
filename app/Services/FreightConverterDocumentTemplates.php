<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\PermissionConflict;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

/** Literal column/label mappings only. Uploaded documents never supply executable rules. */
final class FreightConverterDocumentTemplates
{
    public const KEYS=['ladestelle','ladeort','entladestelle','entladeort','ladedatum','ladezeit','entladedatum','entladezeit','ladenummer','entladenummer','abrechnungsreferenz','adr','palettentausch','anzahlpaletten','preis','gewicht','auftraggeber','absender','absenderort','empfaenger','empfaengerort','fixtermin'];
    public function __construct(private readonly PDO $pdo) {}
    public function ready(): bool {return DatabaseSchema::tableExists($this->pdo,'freight_converter_document_templates');}
    /** The caller must hold a live converter scope. At most 200 shared document templates. */
    public function effective(int $tenant): array
    {
        if(!$this->ready())return [];
        $s=$this->pdo->prepare('SELECT template_id,revision,definition_json,updated_at FROM freight_converter_document_templates WHERE tenant_id=? ORDER BY template_id LIMIT 201');$s->execute([$tenant]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)>200)throw new \RuntimeException('Vorlagenkapazität überschritten.');
        return array_map(function(array $row): array {
            $definition=json_decode($row['definition_json'],true,16,JSON_THROW_ON_ERROR);
            if(self::errors($definition))throw new \RuntimeException('Ungültige Dokumentvorlage.');
            return $definition+['id'=>$row['template_id'],'custom'=>true,'_revision'=>(int)$row['revision'],'_updated_at'=>$row['updated_at']];
        },$rows);
    }
    public static function empty(): array
    {
        return ['name'=>'','signatur'=>'','quelle'=>'pdf','modus'=>'dokument','headerrow'=>1,'sheetIndex'=>1,'auftraggeberGp'=>'','customerId'=>'','regeln'=>array_fill_keys(self::KEYS,['typ'=>'vorlagenfeld','art'=>'leer','wert'=>'','zeilen'=>1])];
    }
    public static function errors(mixed $d): array
    {
        if(!is_array($d)||array_diff(array_keys($d),array_keys(self::empty())))return ['document'=>'Ungültiger Vorlagenaufbau.'];
        $errors=[];
        foreach(['name','signatur','auftraggeberGp','customerId'] as $key){
            $v=$d[$key]??null;
            if(!is_string($v)||mb_strlen($v)>500||preg_match('/[\x00-\x1f\x7f]/u',$v))$errors[$key]='Bitte höchstens 500 Zeichen ohne Zeilenumbrüche verwenden.';
            elseif(in_array($key,['name','signatur'],true)&&trim($v)==='')$errors[$key]='Bitte dieses Feld ausfüllen.';
        }
        if(is_string($d['signatur']??null)&&!preg_match('/[a-zA-Z0-9äöüÄÖÜß]/u',$d['signatur']))$errors['signatur']='Bitte mindestens einen Erkennungsbegriff eingeben.';
        if(is_string($d['auftraggeberGp']??null)&&$d['auftraggeberGp']!==''&&!preg_match('/^\d{3,12}$/D',$d['auftraggeberGp']))$errors['auftraggeberGp']='Bitte 3 bis 12 Ziffern eingeben oder das Feld leer lassen.';
        if(is_string($d['customerId']??null)&&$d['customerId']!==''&&!preg_match('/^[1-9]\d{0,17}$/D',$d['customerId']))$errors['customerId']='Bitte einen Kunden aus der Livesuche auswählen.';
        if(!in_array($d['quelle']??null,['pdf','excel'],true))$errors['quelle']='Ungültiges Quellformat.';
        if(!in_array($d['modus']??null,['dokument','seite'],true))$errors['modus']='Ungültiger Auslesemodus.';
        if(!is_int($d['headerrow']??null)||$d['headerrow']<1||$d['headerrow']>100)$errors['headerrow']='Bitte eine Kopfzeile zwischen 1 und 100 wählen.';
        if(!is_int($d['sheetIndex']??null)||$d['sheetIndex']<1||$d['sheetIndex']>50)$errors['sheetIndex']='Bitte ein Tabellenblatt zwischen 1 und 50 wählen.';
        if(!is_array($d['regeln']??null)||array_diff(array_keys($d['regeln']),self::KEYS)||count($d['regeln'])!==count(self::KEYS))return $errors+['document'=>'Feldzuordnungen fehlen.'];
        foreach(self::KEYS as $key){
            $r=$d['regeln'][$key]??null;$value=$r['wert']??null;
            if(!is_array($r)||array_diff(array_keys($r),['typ','art','wert','zeilen'])||($r['typ']??null)!=='vorlagenfeld'||!in_array($r['art']??null,['leer','fest',($d['quelle']??null)==='excel'?'spalte':'label'],true)||!is_string($value)||mb_strlen($value)>500||preg_match('/[\x00-\x1f\x7f]/u',$value)||!is_int($r['zeilen']??null)||$r['zeilen']<1||$r['zeilen']>6)$errors['rule-'.$key]='Ungültige Feldzuordnung.';
            elseif($r['art']!=='leer'&&trim($value)==='')$errors['rule-'.$key]='Bitte die Quelle oder den festen Wert eintragen.';
            elseif(in_array($r['art'],['spalte','label'],true)&&count(explode('|',$value))>10)$errors['rule-'.$key]='Bitte höchstens 10 Quellen je Feld verwenden.';
            elseif($r['art']==='fest'&&in_array($key,['adr','fixtermin','palettentausch'],true)&&!in_array($value,['Ja','Nein'],true))$errors['rule-'.$key]='Bitte Ja oder Nein verwenden.';
            elseif($r['art']==='fest'&&$key==='gewicht'&&!preg_match('/^\d+(?:[.,]\d+)?$/D',$value))$errors['rule-'.$key]='Bitte ein nicht negatives Gewicht eingeben.';
        }
        return $errors;
    }
    public function save(int $actor,array &$session,int $tenant,string $id,int $expected,array $definition,int $source): void
    {
        if(!preg_match('/^document-[a-f0-9]{32}$/D',$id)||$expected<0||self::errors($definition))throw new InvalidArgumentException('Bitte die markierten Vorlagenfelder korrigieren.');
        if(!$this->ready())throw new \RuntimeException('Migration 471 fehlt.');
        $this->pdo->beginTransaction();
        try {
            $scope=(new FreightConverterAccess($this->pdo))->context($actor,$session,true);
            if($scope['tenant']!==$tenant||!(new FreightConverterTemplates($this->pdo))->canManage($scope,true))throw new DomainException('Keine Berechtigung zur Vorlagenbearbeitung.');
            $s=$this->pdo->prepare('SELECT revision,definition_json,source_file_id FROM freight_converter_document_templates WHERE tenant_id=? AND template_id=? FOR UPDATE');$s->execute([$tenant,$id]);$old=$s->fetch(PDO::FETCH_ASSOC);
            if(($old?(int)$old['revision']:0)!==$expected)throw new PermissionConflict('Die Vorlage wurde inzwischen geändert. Bitte den aktuellen Stand in einem weiteren Tab vergleichen.');
            if(!$old){$s=$this->pdo->prepare('SELECT COUNT(*) FROM freight_converter_document_templates WHERE tenant_id=?');$s->execute([$tenant]);if((int)$s->fetchColumn()>=200)throw new InvalidArgumentException('Es sind bereits 200 Dokumentvorlagen vorhanden.');}
            $retained=$source===0&&$old;
            if($retained)$source=(int)$old['source_file_id'];
            {
                $s=$this->pdo->prepare('SELECT original_name FROM freight_converter_files WHERE tenant_id=? AND id=?'.($retained?'':' AND user_id=?').' FOR UPDATE');$s->execute($retained?[$tenant,$source]:[$tenant,$source,$actor]);$name=$s->fetchColumn();
                if(!$name||!preg_match($definition['quelle']==='pdf'?'/\.pdf$/iD':'/\.(xlsx|xls|xlsm|csv|tsv)$/iD',(string)$name))throw new InvalidArgumentException('Bitte ein passendes Originaldokument hochladen.');
            }
            if($definition['customerId']!==''&&!(new FreightConverterCustomers($this->pdo))->selected($tenant,(int)$definition['customerId'],true))throw new FreightConverterCustomerUnavailable();
            $json=json_encode($definition,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            if($old)$this->pdo->prepare('UPDATE freight_converter_document_templates SET revision=revision+1,definition_json=?,source_file_id=?,updated_at=CURRENT_TIMESTAMP(6) WHERE tenant_id=? AND template_id=?')->execute([$json,$source,$tenant,$id]);
            else $this->pdo->prepare('INSERT INTO freight_converter_document_templates(tenant_id,template_id,revision,definition_json,source_file_id,created_by) VALUES(?,?,1,?,?,?)')->execute([$tenant,$id,$json,$source,$actor]);
            $payload=['template'=>$id,'revision'=>$expected+1,'sourceFileId'=>$source,'before'=>$old?json_decode($old['definition_json'],true,16,JSON_THROW_ON_ERROR):null,'after'=>$definition];
            $this->pdo->prepare('INSERT INTO freight_converter_events(tenant_id,user_id,actor_id,request_key,request_hash,event_type,initials,payload_json,result_json) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$tenant,$actor,$actor,bin2hex(random_bytes(16)),hash('sha256',$json),$old?'template.saved':'template.created',(new FreightConverterStore($this->pdo))->initials($actor),json_encode($payload,JSON_THROW_ON_ERROR),'{}']);
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
