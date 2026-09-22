<?php
declare(strict_types=1);
namespace App\Tenancy;
use DomainException;
/** Internal byte reader; callers must authorize the owning object and validate its path convention. */
final class TenantOfferAssetFile
{
    public function __construct(private readonly string $projectRoot) {}
    public function read(string $relative,int $limit): string
    {
        if(!preg_match('~\Astorage/[A-Za-z0-9_./-]+\z~D',$relative)||in_array('..',explode('/',$relative),true)||in_array('.',explode('/',$relative),true))throw new DomainException('Ungültiger interner Dateipfad.');
        $root=realpath($this->projectRoot);
        if($root===false)throw new DomainException('PDF-Dateiverzeichnis fehlt.');
        $path=$root;
        foreach(explode('/',$relative) as $part){
            $path.=DIRECTORY_SEPARATOR.$part;
            if(is_link($path))throw new DomainException('Verknüpfte PDF-Dateien sind nicht zulässig.');
        }
        if(!is_file($path)||realpath($path)!==$path)throw new DomainException('PDF-Datei fehlt.');
        clearstatcache(true,$path);$before=lstat($path);
        if(!$before||($before['mode']&0170000)!==0100000)throw new DomainException('PDF-Datei ist keine reguläre Datei.');
        $handle=@fopen($path,'rb');if(!$handle)throw new DomainException('PDF-Datei ist nicht lesbar.');
        try{
            $stat=fstat($handle);
            if(!$stat||$stat['ino']!==$before['ino']||$stat['dev']!==$before['dev'])throw new DomainException('PDF-Datei wurde beim Öffnen ausgetauscht.');
            if($stat['size']<5||$stat['size']>$limit)throw new DomainException('PDF-Dateigröße liegt außerhalb der erlaubten Grenze.');
            $bytes=stream_get_contents($handle,$limit+1);
            clearstatcache(true,$path);$after=lstat($path);
            if(!$after||($after['mode']&0170000)!==0100000||$after['ino']!==$stat['ino']||$after['dev']!==$stat['dev']||$after['size']!==$stat['size'])throw new DomainException('PDF-Datei wurde beim Lesen ausgetauscht.');
            if(!is_string($bytes)||strlen($bytes)!==$stat['size'])throw new DomainException('PDF-Datei wurde beim Lesen verändert.');
        }finally{fclose($handle);}
        return $bytes;
    }
}
