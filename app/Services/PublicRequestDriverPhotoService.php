<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;
use PDO;
use RuntimeException;

/** Photos accepted only while creating a new public request, never for a submitted lead ID. */
final class PublicRequestDriverPhotoService
{
    public const MAX_FILES = 5;
    public const MAX_BYTES = 12 * 1024 * 1024;
    public const MAX_PIXELS = 24000000;

    public static function fromUploads(array $upload): array
    {
        if (!$upload) return [];
        foreach (['name','tmp_name','error','size'] as $key) {
            if (!isset($upload[$key]) || !is_array($upload[$key])) throw new DomainException('Ungültiger Fotoupload.');
            if (array_keys($upload[$key]) !== array_keys($upload['name'])) throw new DomainException('Unvollständiger Fotoupload.');
        }
        if (count($upload['name']) > self::MAX_FILES) throw new DomainException('Maximal 5 Fotos für Fahrerinstruktionen möglich.');
        $photos = [];
        foreach ($upload['name'] as $i => $name) {
            $error = $upload['error'][$i];
            if ($error === UPLOAD_ERR_NO_FILE) continue;
            if ($error !== UPLOAD_ERR_OK) throw new DomainException('Ein Foto wurde nicht vollständig übertragen. Bitte Dateigröße und Serverlimit prüfen.');
            $path = $upload['tmp_name'][$i];
            if (!is_string($name) || !is_string($path) || !is_uploaded_file($path)) throw new DomainException('Ungültiger Fotoupload.');
            $size = filesize($path);
            if (!$size || $size > self::MAX_BYTES) throw new DomainException('Ein Foto darf maximal 12 MB groß sein.');
            $photos[] = self::normalize($path, $name);
        }
        return $photos;
    }

    /** Re-encode decoded pixels; retain orientation but discard EXIF and embedded payloads. */
    private static function normalize(string $path, string $name): array
    {
        $info = @getimagesize($path);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!$info || !in_array($mime, ['image/jpeg','image/png','image/webp'], true) || ($info['mime'] ?? '') !== $mime) {
            throw new DomainException('Bitte gültige JPG-, PNG- oder WebP-Fotos auswählen.');
        }
        if ($info[0] > 10000 || $info[1] > 10000 || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new DomainException('Ein Foto darf maximal 24 Megapixel und 10.000 Pixel je Seite haben.');
        }
        $memoryLimit = trim((string)ini_get('memory_limit'));
        $limitBytes = (int)$memoryLimit * match (strtolower(substr($memoryLimit, -1))) { 'g'=>1073741824, 'm'=>1048576, 'k'=>1024, default=>1 };
        // Bound decoding before GD allocates pixels; leave room for the form and encoded images.
        if ($limitBytes > 0 && memory_get_usage(true) + $info[0] * $info[1] * 8 + 32 * 1024 * 1024 > $limitBytes) {
            throw new DomainException('Das Foto benötigt zu viel Arbeitsspeicher. Bitte die Bildauflösung verringern.');
        }
        if (!function_exists('imagecreatefromstring')) throw new DomainException('Fotoupload derzeit nicht verfügbar. Bitte später erneut versuchen.');
        $image = @imagecreatefromstring((string)file_get_contents($path));
        if (!$image) throw new DomainException('Ein Foto ist beschädigt oder wird nicht unterstützt.');
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $orientation = (int)($exif['Orientation'] ?? 1);
            if (in_array($orientation, [2,4,5,7], true)) imageflip($image, IMG_FLIP_HORIZONTAL);
            $angle = match ($orientation) { 3,4=>180, 6,7=>-90, 5,8=>90, default=>0 };
            if ($angle) $image = imagerotate($image, $angle, 0);
        }
        ob_start();
        try {
            imagesavealpha($image, true);
            $jpeg = $mime === 'image/jpeg';
            $ok = $jpeg ? imagejpeg($image, null, 90) : imagepng($image, null, 6);
            $content = (string)ob_get_contents();
        } finally { ob_end_clean(); unset($image); }
        if (!$ok || $content === '' || strlen($content) > self::MAX_BYTES) throw new DomainException('Das aufbereitete Foto überschreitet 12 MB. Bitte ein kleineres Foto auswählen.');
        $base = pathinfo(UploadFilename::normalize($name, 'Foto', 110), PATHINFO_FILENAME);
        return ['name'=>'Fahrerinstruktion - '.$base.($jpeg?'.jpg':'.png'), 'mime'=>$jpeg?'image/jpeg':'image/png', 'content'=>$content];
    }

    /** Join the request transaction and existing private lead-document storage/download path. */
    public static function store(PDO $pdo, int $requestId, int $leadId, array $photos, array &$paths): void
    {
        if (!$photos) return;
        if (!$pdo->inTransaction() || count($photos) > self::MAX_FILES) throw new RuntimeException('Ungültiger Fotokontext.');
        $lookup = $pdo->prepare('SELECT id FROM public_lead_requests WHERE id=:request AND lead_id=:lead');
        $lookup->execute([':request'=>$requestId, ':lead'=>$leadId]);
        if (!(int)$lookup->fetchColumn()) throw new RuntimeException('Anfragebezug der Fotos fehlt.');
        $dir = LeadDocumentStorageService::root().'/'.$leadId;
        if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) throw new RuntimeException('Fotoablage nicht verfügbar.');
        foreach ($photos as $photo) {
            $stored = bin2hex(random_bytes(24)).($photo['mime']==='image/jpeg'?'.jpg':'.png');
            $full = $dir.'/'.$stored;
            $paths[] = $full;
            if (file_put_contents($full, $photo['content'], LOCK_EX) !== strlen($photo['content']) || !chmod($full, 0640)) {
                throw new RuntimeException('Foto konnte nicht vollständig gespeichert werden.');
            }
            $pdo->prepare('INSERT INTO lead_documents (lead_id,uploaded_by,original_name,stored_name,mime_type,file_size,storage_path,created_at) VALUES (:lead,NULL,:name,:stored,:mime,:size,:path,NOW())')->execute([
                ':lead'=>$leadId, ':name'=>$photo['name'], ':stored'=>$stored, ':mime'=>$photo['mime'], ':size'=>strlen($photo['content']), ':path'=>$leadId.'/'.$stored,
            ]);
        }
        $pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,created_at,updated_at) VALUES (:lead,NULL,:text,NULL,NOW(),NOW())')->execute([
            ':lead'=>$leadId, ':text'=>'Fotos für Fahrerinstruktionen: '.implode(', ', array_column($photos, 'name')),
        ]);
    }

    public static function remove(array $paths): void
    {
        foreach ($paths as $path) {
            if (is_file($path) && !unlink($path)) error_log('public request photo rollback cleanup failed');
        }
    }
}
