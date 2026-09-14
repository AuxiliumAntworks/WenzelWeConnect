<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Support\CountryNormalizer;
use DomainException;
use PDO;

final class AddressMapService
{
    public const MAX_ROWS = 10000;

    public function parse(string $text, string $defaultCountry = 'AT'): array
    {
        if (strlen($text)>2000000) throw new DomainException('Die Liste darf höchstens 2 MB enthalten.');
        $text=preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
        if (trim($text)==='') throw new DomainException('Bitte eine Liste mit PLZ und Ort einfügen.');
        $first=strtok($text,"\r\n");
        $delimiter=str_contains($first,"\t")?"\t":(str_contains($first,';')?';':(str_contains($first,',')?',':null));
        $stream=fopen('php://temp','r+');fwrite($stream,$text);rewind($stream);
        $rows=[];$columns=null;$line=0;
        try {
            while (($cells=$delimiter?fgetcsv($stream,0,$delimiter,'"',''): (($raw=fgets($stream))!==false?preg_split('/\s+/',trim($raw),2):false))!==false) {
                $line++;
                $cells=array_map(static fn($v)=>trim((string)$v),$cells);
                if (implode('',$cells)==='') continue;
                if ($columns===null) {
                    $headers=['plz'=>'zip','postleitzahl'=>'zip','postalcode'=>'zip','postcode'=>'zip','zip'=>'zip','ort'=>'city','stadt'=>'city','city'=>'city','land'=>'country_code','country'=>'country_code','countrycode'=>'country_code','firma'=>'label','name'=>'label','bezeichnung'=>'label','strasse'=>'street','street'=>'street'];
                    $headers += ['namedesstandortes'=>'label','namedesstandorts'=>'label','standortname'=>'label','standort'=>'label'];
                    $found=[];$siteName=null;
                    foreach($cells as $i=>$cell){$key=self::key($cell);if(isset($headers[$key]))$found[$headers[$key]]=$i;if(in_array($key,['namedesstandortes','namedesstandorts','standortname','standort'],true))$siteName=$i;}
                    if($siteName!==null)$found['label']=$siteName;
                    if (isset($found['zip'],$found['city'])) {$columns=$found;continue;}
                    $columns=['zip'=>0,'city'=>1,'country_code'=>2];
                    if(count($cells)>=3 && preg_match('/^[A-Z]{2}$/',self::country($cells[0]))) $columns=['country_code'=>0,'zip'=>1,'city'=>2];
                }
                $row=[];foreach($columns as $field=>$index)$row[$field]=$cells[$index]??'';
                $rows[]=$this->row($row,$line,$defaultCountry);
                if(count($rows)>self::MAX_ROWS)throw new DomainException('Bitte höchstens 10.000 Zeilen pro Karte einfügen.');
            }
        } finally {fclose($stream);}
        if(!$rows)throw new DomainException('Die Liste enthält noch keine Adresszeilen.');
        return $rows;
    }

    public function customer(PDO $pdo,int $id): array
    {
        $stmt=$pdo->prepare('SELECT * FROM customers WHERE id=:id');$stmt->execute([':id'=>$id]);$customer=$stmt->fetch(PDO::FETCH_ASSOC);
        if(!$customer)throw new DomainException('Bitte einen vorhandenen Kunden auswählen.');
        $rows=[$this->row($customer+['label'=>'Hauptadresse'],1,'')];
        $rows[0]['label']=trim((string)$customer['name']).' · Hauptadresse';
        if(DatabaseSchema::tableExists($pdo,'customer_addresses')){
            $stmt=$pdo->prepare('SELECT * FROM customer_addresses WHERE customer_id=:id ORDER BY address_type,label,id');$stmt->execute([':id'=>$id]);
            foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $address){
                if(!empty($address['deleted_at']))continue;
                $label=trim((string)($address['label']??$address['name']??''));
                $address['label']=($label!==''?$label.' · ':'').(CustomerAddressService::typeLabels()[$address['address_type']??'other']??'Adresse');
                $rows[]=$this->row($address,count($rows)+1,'');
            }
        }
        if(count($rows)>self::MAX_ROWS)throw new DomainException('Dieser Kunde hat mehr als 10.000 Adressen.');
        return $rows;
    }

    public function row(array $input,int $line,string $defaultCountry): array
    {
        $row=['line'=>$line];
        foreach(['zip','city','country_code','label','street'] as $field) $row[$field]=mb_substr(trim(is_scalar($input[$field]??'')?(string)($input[$field]??''):''),0,240);
        $row['country_code']=self::country($row['country_code']!==''?$row['country_code']:$defaultCountry);
        $row['label']=$row['label']?:'Zeile '.$line;
        $row['status']='pending';$row['message']='Wartet auf Verortung';
        if(!preg_match('/^[A-Z]{2}$/',$row['country_code'])){$row['status']='invalid';$row['message']='Land fehlt oder wurde nicht erkannt.';}
        elseif($row['zip']==='' || $row['city']===''){$row['status']='invalid';$row['message']='PLZ oder Ort fehlt.';}
        return $row;
    }

    public static function countryNames(string $language = 'de'): array
    {
        static $cache=[];
        if(isset($cache[$language]))return $cache[$language];
        $names=[];
        if(class_exists(\ResourceBundle::class)){
            $bundle=\ResourceBundle::create($language,'ICUDATA-region');
            foreach($bundle?->get('Countries')??[] as $code=>$name)if(preg_match('/^[A-Z]{2}$/',(string)$code))$names[$code]=(string)$name;
        }
        return $cache[$language]=$names;
    }

    public static function country(string $value): string
    {
        $code=CountryNormalizer::normalize($value);
        if(preg_match('/^[A-Z]{2}$/',$code))return $code;
        $key=self::key($value);
        foreach(['de','en'] as $language)foreach(self::countryNames($language) as $iso=>$name)if(self::key($name)===$key)return $iso;
        return $code;
    }

    public static function key(string $value): string
    {
        $value=mb_strtolower(strtr($value,['Ä'=>'ae','Ö'=>'oe','Ü'=>'ue','ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']), 'UTF-8');
        return preg_replace('/[^\pL\pN]/u','',$value)??'';
    }
}
