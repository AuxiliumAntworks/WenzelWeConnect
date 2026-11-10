<?php
declare(strict_types=1);
namespace App\Services;

use Closure;
use RuntimeException;

final class CustomerContactImageService
{
    public function __construct(private readonly ?string $root = null, private readonly ?Closure $isUpload = null) {}

    public function store(array $file, string $kind, int $maxBytes = 5242880): ?string
    {
        if (!in_array($kind, ['photo','signature','customer-logo'], true)) { throw new RuntimeException('Ungültiger Bildtyp.'); }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { return null; }
        $tmp = (string)($file['tmp_name'] ?? '');
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || $tmp === '' || !($this->isUpload ? ($this->isUpload)($tmp) : is_uploaded_file($tmp))) { throw new RuntimeException('Upload fehlgeschlagen.'); }
        $size = filesize($tmp);
        if (!$size || $size > $maxBytes) { throw new RuntimeException('Die Datei ist zu groß oder leer. Maximal '.round($maxBytes/1048576,1).' MB erlaubt.'); }
        $extension = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
        $allowed = $kind === 'signature' ? ['svg'] : ['jpg','jpeg','png','webp','svg'];
        if (!in_array($extension, $allowed, true)) { throw new RuntimeException('Ungültiges Bildformat.'); }
        if ($extension === 'svg') {
            $content = SvgSelfContained::fromFile($tmp);
        } else {
            $mime = (string)(new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
            $expected = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'][$extension];
            $image = @getimagesize($tmp);
            if ($mime !== $expected || !$image || ($image['mime'] ?? '') !== $expected) { throw new RuntimeException('Der Dateiinhalt entspricht keinem gültigen Bildformat.'); }
            $content = file_get_contents($tmp);
        }
        if (!is_string($content) || $content === '' || strlen($content) > $maxBytes) { throw new RuntimeException('Das Bild konnte nicht sicher aufbereitet werden.'); }
        $relativeDir = $kind === 'customer-logo' ? 'storage/customers/logos' : 'storage/contacts/'.$kind;
        $root = $this->root ?? dirname(__DIR__, 2);
        $dir = $root.'/'.$relativeDir;
        if (!is_dir($dir) && !mkdir($dir,0750,true) && !is_dir($dir)) { throw new RuntimeException('Bildverzeichnis konnte nicht angelegt werden.'); }
        $relative = $relativeDir.'/'.$kind.'-'.date('YmdHis').'-'.bin2hex(random_bytes(16)).'.'.$extension;
        $path = $root.'/'.$relative;
        $handle = fopen($path,'xb');
        if (!$handle) { throw new RuntimeException('Bild konnte nicht gespeichert werden.'); }
        try { $written = fwrite($handle,$content); } finally { fclose($handle); }
        if ($written !== strlen($content)) { @unlink($path); throw new RuntimeException('Bild konnte nicht vollständig gespeichert werden.'); }
        chmod($path,0640);
        return $relative;
    }
}
