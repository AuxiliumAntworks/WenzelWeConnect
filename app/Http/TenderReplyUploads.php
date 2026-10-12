<?php
declare(strict_types=1);
namespace App\Http;

use App\Tenancy\TenantTenderDocuments;
use InvalidArgumentException;

/** Convert only complete PHP-managed uploads; browser MIME and paths are never trusted. */
final class TenderReplyUploads
{
    public static function read(mixed $files): array
    {
        if($files===null)return [];
        if(!is_array($files))throw new InvalidArgumentException('Ungültige Dateiübertragung.');
        foreach(['name','tmp_name','error','size'] as $field){
            if(!is_array($files[$field]??null)||array_keys($files[$field])!==array_keys($files['name']??[]))throw new InvalidArgumentException('Ungültige Dateiübertragung.');
        }
        if(count($files['name'])>10)throw new InvalidArgumentException('Maximal zehn Antwortanhänge.');
        $result=[];$total=0;
        foreach($files['name'] as $index=>$name){
            $error=$files['error'][$index];$path=$files['tmp_name'][$index];
            if(!is_string($name)||!is_string($path)||!is_int($error)||!is_int($files['size'][$index]))throw new InvalidArgumentException('Ungültige Dateiübertragung.');
            if($error===UPLOAD_ERR_NO_FILE&&$name===''&&$path==='')continue;
            if($error!==UPLOAD_ERR_OK||!is_uploaded_file($path))throw new InvalidArgumentException('Eine Datei wurde nicht vollständig übertragen. Bitte erneut auswählen.');
            $size=filesize($path);$total+=$size;
            if($size<1||$size>TenantTenderDocuments::REPLY_UPLOAD_LIMIT||$total>32*1024*1024)throw new InvalidArgumentException('Uploads: maximal 20 MiB je Datei und 32 MiB insgesamt.');
            $bytes=file_get_contents($path,false,null,0,TenantTenderDocuments::REPLY_UPLOAD_LIMIT+1);
            if(!is_string($bytes)||strlen($bytes)!==$size)throw new InvalidArgumentException('Upload konnte nicht vollständig gelesen werden.');
            $result[]=['name'=>$name,'bytes'=>$bytes];
        }
        return $result;
    }
}
