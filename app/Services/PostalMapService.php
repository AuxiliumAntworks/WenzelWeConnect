<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;
use ZipArchive;

/** Country datasets are downloaded once; no customer data is sent to GeoNames. */
final class PostalMapService
{
    public function __construct(private ?string $directory=null)
    {
        $this->directory??=dirname(__DIR__,2).'/storage/cache/address-map';
    }

    public function locate(string $country,array $rows): array
    {
        if(!preg_match('/^[A-Z]{2}$/',$country))throw new RuntimeException('Ungültiges Land.');
        $file=$this->dataset($country);$needed=[];
        foreach($rows as $row)$needed[self::postal($row['zip'],$country)]=true;
        $index=[];$handle=fopen($file,'r');
        if(!$handle)throw new RuntimeException('Länderdaten konnten nicht geöffnet werden.');
        try{
            while(($parts=fgetcsv($handle,0,"\t",'"',''))!==false){
                if(count($parts)<11 || $parts[0]!==$country)continue;
                $zip=self::postal($parts[1],$country);if(!isset($needed[$zip]))continue;
                if(!is_numeric($parts[9]) || !is_numeric($parts[10]) || abs((float)$parts[9])>90 || abs((float)$parts[10])>180)continue;
                $index[$zip][]=['name'=>$parts[2],'lat'=>(float)$parts[9],'lng'=>(float)$parts[10]];
            }
        }finally{fclose($handle);}
        foreach($rows as &$row){
            $candidates=$index[self::postal($row['zip'],$country)]??[];
            $matches=array_values(array_filter($candidates,static fn($item)=>in_array(AddressMapService::key($row['city']),[AddressMapService::key($item['name']),AddressMapService::key(explode(',', $item['name'])[0])],true)));
            // Do not silently ignore a conflicting place name just because the postal code exists.
            $unique=[];foreach($matches as $match)$unique[$match['lat'].','.$match['lng']]=$match;
            if(count($unique)===1){
                $point=reset($unique);$row['lat']=$point['lat'];$row['lng']=$point['lng'];$row['status']='located';
                $row['message']='Ungefähre PLZ-/Ortsposition';$row['matched_place']=$point['name'];
            }else{
                $row['status']=count($unique)>1?'ambiguous':'not_found';
                $row['message']=count($unique)>1?'Mehrere Ortspositionen gefunden.':($candidates?'PLZ gefunden, Ortsname stimmt nicht überein.':'PLZ nicht in der Datenbasis gefunden.');
                $row['suggestions']=array_slice(array_values(array_unique(array_column($candidates,'name'))),0,8);
            }
        }unset($row);
        return $rows;
    }

    public static function postal(string $zip,string $country): string
    {
        $zip=mb_strtoupper(trim($zip));
        $zip=preg_replace('/^'.preg_quote($country,'/').'[- ]/','',$zip)??$zip;
        // These country dumps contain postal districts, not full delivery codes.
        if($country==='GB')$zip=preg_replace('/\s*\d[A-Z]{2}$/','',$zip)??$zip;
        if($country==='CA')$zip=substr(str_replace(' ','',$zip),0,3);
        if($country==='NL')$zip=substr(str_replace(' ','',$zip),0,4);
        return preg_replace('/[\s-]/','',$zip)??$zip;
    }

    private function dataset(string $country): string
    {
        $dir=$this->directory;
        if(!is_dir($dir) && !mkdir($dir,0770,true) && !is_dir($dir))throw new RuntimeException('Karten-Cache ist nicht beschreibbar.');
        $file=$dir.'/'.$country.'.txt';if(is_file($file) && filesize($file)>0)return $file;
        $lock=fopen($dir.'/'.$country.'.lock','c');
        if(!$lock || !flock($lock,LOCK_EX|LOCK_NB)){if($lock)fclose($lock);throw new RuntimeException('Länderdaten werden gerade geladen. Bitte anschließend erneut versuchen.');}
        $zipFile=null;$temp=null;
        try{
            if(is_file($file) && filesize($file)>0)return $file;
            $failed=$dir.'/'.$country.'.failed';
            if(is_file($failed) && filemtime($failed)>time()-3600)throw new RuntimeException('Länderdaten derzeit nicht verfügbar. Erneuter Download ist nach einer Stunde möglich.');
            if(!class_exists(ZipArchive::class) || !function_exists('curl_init'))throw new RuntimeException('Für die Länderdaten werden PHP-ZIP und cURL benötigt.');
            $zipFile=tempnam($dir,'download-');$out=fopen($zipFile,'wb');$bytes=0;
            $curl=curl_init('https://download.geonames.org/export/zip/'.$country.'.zip');
            curl_setopt_array($curl,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>25,CURLOPT_USERAGENT=>'Wenzel-WeConnect-AddressMap/1.0',CURLOPT_WRITEFUNCTION=>static function($curl,$data)use($out,&$bytes){$bytes+=strlen($data);return $bytes>32*1024*1024?0:fwrite($out,$data);}]);
            try{$ok=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);}finally{unset($curl);fclose($out);}
            if(!$ok || $status!==200){touch($failed);throw new RuntimeException('Für '.$country.' sind derzeit keine PLZ-Daten verfügbar.');}
            $archive=new ZipArchive();if($archive->open($zipFile)!==true)throw new RuntimeException('Ungültige Länderdaten.');
            try{
                $entry=$archive->statName($country.'.txt');
                if(!$entry || $entry['size']<=0 || $entry['size']>128*1024*1024)throw new RuntimeException('Länderdaten sind leer oder zu groß.');
                $source=$archive->getStream($country.'.txt');$temp=tempnam($dir,'country-');$target=fopen($temp,'wb');
                try{$copied=stream_copy_to_stream($source,$target,128*1024*1024+1);}finally{fclose($source);fclose($target);}
                if($copied!==$entry['size'])throw new RuntimeException('Länderdaten konnten nicht vollständig gelesen werden.');
                $check=fopen($temp,'r');$first=fgetcsv($check,0,"\t",'"','');fclose($check);
                if(count($first?:[])<11 || $first[0]!==$country)throw new RuntimeException('Unerwartetes Format der Länderdaten.');
                if(!rename($temp,$file))throw new RuntimeException('Länderdaten konnten nicht gespeichert werden.');
                chmod($file,0660);$temp=null;
            }finally{$archive->close();}
            return $file;
        }finally{
            if($zipFile && is_file($zipFile))unlink($zipFile);if($temp && is_file($temp))unlink($temp);
            flock($lock,LOCK_UN);fclose($lock);
        }
    }
}
