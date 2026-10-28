<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\PermissionConflict;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

/** Shared Wenzel template values; executable parsing rules remain versioned application code. */
final class FreightConverterTemplates
{
    public function __construct(private readonly PDO $pdo) {}

    public static function defaults(): array
    {
        return json_decode((string)file_get_contents(dirname(__DIR__).'/Resources/freight-converter/templates.json'),true,32,JSON_THROW_ON_ERROR);
    }

    public function canManage(array $scope, bool $lock=false): bool
    {
        if ($scope['sysadmin']) return true;
        foreach (['tenant_user_roles','tenant_roles'] as $table) if (!DatabaseSchema::tableExists($this->pdo,$table)) return false;
        $s=$this->pdo->prepare("SELECT r.id FROM tenant_user_roles ur JOIN tenant_roles r ON r.id=ur.role_id AND r.tenant_id=ur.tenant_id WHERE ur.user_id=? AND ur.tenant_id=? AND r.code='admin'".($lock?' FOR UPDATE':''));
        $s->execute([$scope['actor'],$scope['tenant']]);return (bool)$s->fetchColumn();
    }

    public function ready(): bool { return DatabaseSchema::tableExists($this->pdo,'freight_converter_templates'); }

    /** Called only after the caller has obtained a live FreightConverterAccess scope. */
    public function effective(int $tenant): array
    {
        $templates=self::defaults();
        $overrides=[];
        if ($this->ready()) {
            $s=$this->pdo->prepare('SELECT template_id,revision,values_json,updated_at FROM freight_converter_templates WHERE tenant_id=? ORDER BY template_id LIMIT 100');
            $s->execute([$tenant]);foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row)$overrides[$row['template_id']]=$row;
        }
        foreach($templates as &$template) {
            $row=$overrides[$template['id']]??null;
            if($row && !($template['test']??false)) {
                $values=json_decode($row['values_json'],true,16,JSON_THROW_ON_ERROR);
                if(array_key_exists('customerId',$template) && !array_key_exists('customerId',$values))$values['customerId']='';
                // Previously saved forms have no GP field. Keep renamed legacy payers on their existing lookup until explicitly saved.
                if(array_key_exists('auftraggeberGp',$template) && !array_key_exists('auftraggeberGp',$values)) {
                    $payerKey=array_key_exists('auftraggeber',$template['fest']??[])?'fest__auftraggeber':(($template['regeln']['auftraggeber']['typ']??'')==='fest'?'regel__auftraggeber':null);
                    $defaultPayer=$payerKey==='fest__auftraggeber'?($template['fest']['auftraggeber']??''):($template['regeln']['auftraggeber']['wert']??'');
                    $samePayer=$payerKey===null || ($values[$payerKey]??$defaultPayer)===$defaultPayer;
                    $values['auftraggeberGp']=$samePayer?$template['auftraggeberGp']:'';
                    if(!$samePayer)$template['_legacyGpLookup']=true;
                }
                if($this->validate($template,$values))throw new \RuntimeException('Gespeicherte Vorlage ist ungültig.');
                foreach(self::fields($template) as $key=>$field) if(array_key_exists($key,$values)) self::put($template,$field['path'],$values[$key]);
            }
            $template['_revision']=(int)($row['revision']??0);
            $template['_updated_at']=$row['updated_at']??null;
        }
        unset($template);return array_merge($templates,(new FreightConverterDocumentTemplates($this->pdo))->effective($tenant));
    }

    public function listing(int $actor,array &$session): array
    {
        $scope=(new FreightConverterAccess($this->pdo))->context($actor,$session);
        return ['templates'=>array_values(array_filter($this->effective($scope['tenant']),static fn($t)=>!($t['test']??false))), 'scope'=>$scope,'canManage'=>$this->canManage($scope),'ready'=>$this->ready()];
    }

    public static function fields(array $template): array
    {
        $fields=['name'=>['label'=>'Bezeichnung','path'=>['name'],'required'=>true]];
        if(!($template['allgemein']??false)) {
            $fields['signatur']=['label'=>'Erkennungsbegriffe (mindestens einer)','path'=>['signatur'],'required'=>empty($template['signaturAlle'])];
            if(isset($template['signaturAlle']))$fields['signaturAlle']=['label'=>'Zusätzliche Erkennungsbegriffe (alle erforderlich)','path'=>['signaturAlle'],'required'=>true];
        }
        foreach(($template['fest']??[]) as $key=>$value) if(is_string($value))$fields['fest__'.$key]=['label'=>self::label($key).' · fester Wert','path'=>['fest',$key],'required'=>false];
        foreach(($template['regeln']??[]) as $key=>$rule) if(($rule['typ']??'')==='fest' && is_string($rule['wert']??null))$fields['regel__'.$key]=['label'=>self::label($key).' · fester Wert','path'=>['regeln',$key,'wert'],'required'=>false];
        if(array_key_exists('auftraggeberGp',$template))$fields['auftraggeberGp']=['label'=>'Frachtzahler · Geschäftspartnernummer','path'=>['auftraggeberGp'],'required'=>false,'maxlength'=>12,'inputmode'=>'numeric'];
        if(array_key_exists('customerId',$template))$fields['customerId']=['label'=>'Kunde aus WeConnect','path'=>['customerId'],'required'=>false,'type'=>'customer'];
        return $fields;
    }
    public static function label(string $key): string
    {
        return ['fixtermin'=>'Fixtermin','name'=>'Bezeichnung','quelle'=>'Quelle','modus'=>'Auslesemodus','signatur'=>'Erkennungsbegriffe','signaturAlle'=>'Alle Erkennungsbegriffe','regeln'=>'Feldregeln','fest'=>'Feste Vorgaben','formate'=>'Formatprüfungen','headerrow'=>'Kopfzeile','ladestelle'=>'Ladestelle','ladeort'=>'Ladeadresse','entladestelle'=>'Entladestelle','entladeort'=>'Entladeadresse','gewicht'=>'Gesamtgewicht (kg)','auftraggeber'=>'Auftraggeber','palettentausch'=>'Palettentausch','ladedatum'=>'Ladedatum','entladedatum'=>'Zustelldatum','ladezeit'=>'Ladezeit','entladezeit'=>'Zustellzeit','ladenummer'=>'Absenderreferenz','entladenummer'=>'Empfängerreferenz','abrechnungsreferenz'=>'Frachtzahlerreferenz','adr'=>'ADR','preis'=>'Preis','anzahlpaletten'=>'Anzahl Paletten','absender'=>'Absender','absenderort'=>'Absenderadresse','empfaenger'=>'Empfänger','empfaengerort'=>'Empfängeradresse'][$key]??$key;
    }
    public static function values(array $template): array
    {
        $values=[];foreach(self::fields($template) as $key=>$field){$v=$template;foreach($field['path'] as $part)$v=$v[$part];$values[$key]=$v;}return $values;
    }
    private static function put(array &$template,array $path,string $value): void
    {
        $ref=&$template;foreach($path as $part)$ref=&$ref[$part];$ref=$value;
    }
    public function validate(array $template,mixed $values): array
    {
        $fields=self::fields($template);$errors=[];
        if(!is_array($values)||array_diff(array_keys($values),array_keys($fields)))throw new InvalidArgumentException('Unbekannte Vorlagenfelder.');
        foreach($fields as $key=>$field) {
            $value=$values[$key]??null;
            if(!is_string($value)||mb_strlen($value)>500||preg_match('/[\x00-\x1f\x7f]/u',$value))$errors[$key]='Bitte höchstens 500 Zeichen ohne Zeilenumbrüche eingeben.';
            elseif($field['required'] && trim($value)==='')$errors[$key]='Bitte dieses Feld ausfüllen.';
            elseif($key==='customerId' && $value!=='' && !preg_match('/^[1-9]\d{0,17}$/D',$value))$errors[$key]='Bitte einen Kunden aus der Livesuche auswählen.';
            elseif($key==='auftraggeberGp' && $value!=='' && !preg_match('/^\d{3,12}$/D',$value))$errors[$key]='Bitte 3 bis 12 Ziffern eingeben oder das Feld leer lassen.';
            elseif(str_contains($key,'gewicht') && $value!=='' && !preg_match('/^\d+(?:[.,]\d+)?$/D',$value))$errors[$key]='Bitte ein nicht negatives Gewicht eingeben.';
            elseif((str_ends_with($key,'palettentausch')||str_ends_with($key,'adr')) && !in_array($value,['','Ja','Nein'],true))$errors[$key]='Bitte Ja, Nein oder einen leeren Wert verwenden.';
            elseif(in_array($key,['signatur','signaturAlle'],true) && $value!=='' && !preg_match('/[a-zA-Z0-9äöüÄÖÜß]/u',$value))$errors[$key]='Bitte mindestens einen Erkennungsbegriff eingeben.';
        }
        return $errors;
    }
    public function save(int $actor,array &$session,string $id,int $expected,array $values,bool $reset=false): void
    {
        $base=null;foreach(self::defaults() as $t)if($t['id']===$id && !($t['test']??false))$base=$t;
        if(!$base)throw new InvalidArgumentException('Vorlage nicht gefunden.');
        if($expected<0)throw new InvalidArgumentException('Ungültige Vorlagenversion.');
        if($reset)$values=self::values($base);
        if($this->validate($base,$values))throw new InvalidArgumentException('Bitte die markierten Vorlagenfelder korrigieren.');
        if(!$this->ready())throw new \RuntimeException('Vorlagenverwaltung benötigt Migration 470.');
        $this->pdo->beginTransaction();
        try {
            $scope=(new FreightConverterAccess($this->pdo))->context($actor,$session,true);
            if(!$this->canManage($scope,true))throw new DomainException('Nur Wenzel-Administratoren und globale Sysadmins dürfen Vorlagen bearbeiten.');
            $tenant=$scope['tenant'];
            if(($values['customerId']??'')!=='' && !(new FreightConverterCustomers($this->pdo))->selected($tenant,(int)$values['customerId'],true))throw new FreightConverterCustomerUnavailable();
            $this->pdo->prepare("INSERT INTO freight_converter_templates(tenant_id,template_id,values_json) VALUES (?,?,'{}') ON DUPLICATE KEY UPDATE template_id=VALUES(template_id)")->execute([$tenant,$id]);
            $s=$this->pdo->prepare('SELECT revision,values_json FROM freight_converter_templates WHERE tenant_id=? AND template_id=? FOR UPDATE');$s->execute([$tenant,$id]);$old=$s->fetch(PDO::FETCH_ASSOC);
            if((int)$old['revision']!==$expected)throw new PermissionConflict('Die Vorlage wurde inzwischen geändert. Ihre Eingaben bleiben erhalten. Bitte den aktuellen Stand in einem weiteren Tab vergleichen.');
            $json=json_encode((object)$values,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            $this->pdo->prepare('UPDATE freight_converter_templates SET revision=revision+1,values_json=?,updated_at=CURRENT_TIMESTAMP(6) WHERE tenant_id=? AND template_id=?')->execute([$json,$tenant,$id]);
            $payload=['template'=>$id,'revision'=>$expected+1,'before'=>$expected===0?self::values($base):json_decode($old['values_json'],true,16,JSON_THROW_ON_ERROR),'after'=>$values,'reset'=>$reset];
            $this->pdo->prepare('INSERT INTO freight_converter_events(tenant_id,user_id,actor_id,request_key,request_hash,event_type,initials,payload_json,result_json) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$tenant,$actor,$actor,bin2hex(random_bytes(16)),hash('sha256',$json),'template.saved',(new FreightConverterStore($this->pdo))->initials($actor),json_encode($payload,JSON_THROW_ON_ERROR),'{}']);
            $this->pdo->commit();
        } catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
