<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use RuntimeException;

/** Private tenant files; callers must authorize/lock the owning database row. */
final class TenantAddressMapFiles
{
    public function __construct(private readonly string $projectRoot) {}

    public static function relative(int $tenant, string $name): string
    {
        if ($tenant < 1 || !preg_match('~^(?:[a-f0-9]{48}\.png|tenants/'.$tenant.'/[a-f0-9]{48}\.png)$~D', $name)) {
            throw new DomainException('Ungültige Kartendatei oder fremder Dateimandant.');
        }
        return 'storage/customer_address_maps/'.$name;
    }

    public function read(int $tenant, string $name): string
    {
        $bytes = (new TenantOfferAssetFile($this->projectRoot))->read(self::relative($tenant, $name), 10*1024*1024);
        if (!str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) throw new DomainException('Kartendatei ist ungültig.');
        return $bytes;
    }

    /** Capture only identity; a missing old image remains editable/deletable as before. */
    public function existing(int $tenant, string $name): ?array
    {
        $path = $this->path(self::relative($tenant, $name));
        clearstatcache(true, $path); $stat = @lstat($path);
        if ($stat === false) return null;
        if (($stat['mode'] & 0170000) !== 0100000) throw new DomainException('Kartendatei ist keine reguläre Datei.');
        return ['path'=>$path, 'stat'=>$stat, 'image_name'=>$name, 'tenant_id'=>$tenant];
    }

    public function create(int $tenant, string $png): array
    {
        if (strlen($png)>10*1024*1024 || !str_starts_with($png, "\x89PNG\r\n\x1a\n")) throw new DomainException('Ungültiges Kartenbild.');
        $name = 'tenants/'.$tenant.'/'.bin2hex(random_bytes(24)).'.png';
        $relative = self::relative($tenant, $name); $this->path(dirname($relative), true);
        $path = $this->path($relative); $handle = @fopen($path, 'xb');
        if (!$handle) throw new RuntimeException('Kartendatei konnte nicht angelegt werden.');
        $created = ['path'=>$path, 'stat'=>fstat($handle), 'image_name'=>$name, 'tenant_id'=>$tenant, 'sha256'=>hash('sha256',$png)];
        try {
            if (!chmod($path, 0660)) throw new RuntimeException('Kartendateirechte konnten nicht gesetzt werden.');
            for ($offset=0, $length=strlen($png); $offset<$length;) {
                $written = fwrite($handle, substr($png, $offset, 65536));
                if ($written === false || $written === 0) throw new RuntimeException('Kartendatei konnte nicht vollständig gespeichert werden.');
                $offset += $written;
            }
            if (!fflush($handle) || (function_exists('fsync') && !fsync($handle))) throw new RuntimeException('Kartendatei konnte nicht dauerhaft gespeichert werden.');
        } catch (\Throwable $e) {
            fclose($handle); $this->removeOwned($created); throw $e;
        }
        fclose($handle); return $created;
    }

    /** Never remove a replaced inode, symlink, or another tenant's path. */
    public function removeOwned(array $file): bool
    {
        try { $path=$this->path(self::relative($file['tenant_id'], $file['image_name'])); }
        catch (\Throwable) { return false; }
        clearstatcache(true, $path); $now=@lstat($path); $before=$file['stat'];
        if ($now===false) return true;
        if ($path!==$file['path'] || !$before || ($now['mode'] & 0170000)!==0100000
            || $now['dev']!==$before['dev'] || $now['ino']!==$before['ino']) return false;
        return @unlink($path);
    }

    private function path(string $relative, bool $create=false): string
    {
        $path=realpath($this->projectRoot);
        if ($path===false) throw new RuntimeException('Kartenspeicher fehlt.');
        foreach (explode('/', $relative) as $part) {
            $path.='/'.$part;
            if (is_link($path)) throw new DomainException('Kartenspeicher enthält eine Verknüpfung.');
            if ($create && !is_dir($path) && !@mkdir($path,0770) && !is_dir($path)) throw new RuntimeException('Kartenspeicher konnte nicht angelegt werden.');
        }
        return $path;
    }
}
