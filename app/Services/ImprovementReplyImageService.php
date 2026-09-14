<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

final class ImprovementReplyImageService
{
    public const MAX_FILES = 5;
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const MAX_TOTAL = 10 * 1024 * 1024;
    private string $root;

    public function __construct(?string $root = null)
    {
        $this->root = $root ?? dirname(__DIR__, 2).'/storage/improvement_suggestions/replies';
    }

    public static function ready(PDO $pdo): bool
    {
        return isset(DatabaseSchema::columns($pdo, 'improvement_suggestion_replies')['attachments_json']);
    }

    public function fromUploads(array $upload): array
    {
        if (!$upload) return [];
        if (!isset($upload['error']) || !is_array($upload['error'])) throw new DomainException('Ungültiger Bildupload.');
        if (count($upload['error']) > self::MAX_FILES) throw new DomainException('Höchstens fünf Bilder pro Antwort.');
        $images = [];
        $total = 0;
        foreach ($upload['error'] as $index => $error) {
            if ($error === UPLOAD_ERR_NO_FILE) continue;
            if ($error !== UPLOAD_ERR_OK) throw new DomainException('Ein Bild konnte nicht hochgeladen werden. Bitte Dateigröße und Serverlimit prüfen.');
            $path = $upload['tmp_name'][$index] ?? null;
            if (!is_string($path) || !is_uploaded_file($path)) throw new DomainException('Ungültiger Bildupload.');
            $size = filesize($path);
            if (!$size || $size > self::MAX_BYTES) throw new DomainException('Ein Bild darf höchstens 5 MB groß sein.');
            $total += $size;
            if ($total > self::MAX_TOTAL) throw new DomainException('Die Bilder dürfen zusammen höchstens 10 MB groß sein.');
            $images[] = self::normalize((string)file_get_contents($path), count($images) + 1);
        }
        if (array_sum(array_map(static fn(array $image): int => strlen($image['content']), $images)) > self::MAX_TOTAL) {
            throw new DomainException('Die aufbereiteten Bilder sind zusammen größer als 10 MB. Bitte kleinere Bilder verwenden.');
        }
        return $images;
    }

    /** Decode and re-encode: never serve the uploaded bytes or trust the supplied MIME/name. */
    public static function normalize(string $bytes, int $number): array
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) throw new DomainException('Ein Bild darf höchstens 5 MB groß sein.');
        $info = @getimagesizefromstring($bytes);
        $mime = $info['mime'] ?? '';
        if (!$info || !in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) throw new DomainException('Bitte ein PNG-, JPEG- oder WebP-Bild verwenden.');
        if ($info[0] > 8000 || $info[1] > 8000 || $info[0] * $info[1] > 12000000) throw new DomainException('Das Bild ist zu groß. Höchstens 12 Megapixel und 8.000 Pixel je Seite.');
        if (!function_exists('imagecreatefromstring')) throw new RuntimeException('Die PHP-GD-Erweiterung für Antwortbilder fehlt.');
        $image = @imagecreatefromstring($bytes);
        if (!$image) throw new DomainException('Das Bild ist beschädigt oder wird vom Server nicht unterstützt.');
        ob_start();
        try {
            imagesavealpha($image, true);
            if ($mime === 'image/jpeg') { imagejpeg($image, null, 90); $extension = 'jpg'; }
            else { imagepng($image, null, 6); $extension = 'png'; $mime = 'image/png'; }
            $content = (string)ob_get_contents();
        } finally { ob_end_clean(); unset($image); }
        if ($content === '' || strlen($content) > self::MAX_BYTES) throw new DomainException('Das aufbereitete Bild ist größer als 5 MB. Bitte ein kleineres Bild verwenden.');
        return ['name'=>'antwort-bild-'.$number.'.'.$extension, 'mime'=>$mime, 'content'=>$content];
    }

    public function store(array $images): array
    {
        if (!$images) return [];
        if (!is_dir($this->root) && !mkdir($this->root, 0750, true) && !is_dir($this->root)) throw new RuntimeException('Antwortbilder können nicht gespeichert werden.');
        $stored = [];
        try {
            foreach ($images as $image) {
                $file = bin2hex(random_bytes(24)).($image['mime'] === 'image/jpeg' ? '.jpg' : '.png');
                $stored[] = ['file'=>$file, 'name'=>$image['name'], 'mime'=>$image['mime']];
                if (file_put_contents($this->root.'/'.$file, $image['content'], LOCK_EX) !== strlen($image['content'])) throw new RuntimeException('Antwortbild konnte nicht vollständig gespeichert werden.');
                chmod($this->root.'/'.$file, 0640);
            }
            return $stored;
        } catch (Throwable $error) { $this->remove($stored); throw $error; }
    }

    public static function metadata(array $reply): array
    {
        $images = json_decode((string)($reply['attachments_json'] ?? ''), true);
        return is_array($images) && array_is_list($images) ? array_values(array_filter($images, static fn($image): bool => is_array($image) && isset($image['file'], $image['name'], $image['mime']))) : [];
    }

    public function path(array $image): string
    {
        if (!preg_match('/^[a-f0-9]{48}\.(png|jpg)$/D', (string)($image['file'] ?? ''))) throw new DomainException('Bild nicht gefunden.');
        $root = realpath($this->root);
        $path = realpath($this->root.'/'.$image['file']);
        if (!$root || !$path || !str_starts_with($path, $root.DIRECTORY_SEPARATOR) || !is_file($path)) throw new DomainException('Bild nicht gefunden.');
        return $path;
    }

    public function mailAttachments(array $images): array
    {
        return array_map(fn(array $image): array => ['name'=>$image['name'], 'mime'=>$image['mime'], 'content'=>(string)file_get_contents($this->path($image))], $images);
    }

    public function remove(array $images): void
    {
        foreach ($images as $image) {
            try { unlink($this->path($image)); } catch (Throwable) {}
        }
    }

    public function find(PDO $pdo, int $replyId, int $index): array
    {
        if ($replyId <= 0 || $index < 0 || !self::ready($pdo)) throw new DomainException('Bild nicht gefunden.');
        $stmt = $pdo->prepare('SELECT attachments_json FROM improvement_suggestion_replies WHERE id=:id');
        $stmt->execute([':id'=>$replyId]);
        $image = self::metadata($stmt->fetch() ?: [])[$index] ?? null;
        if (!$image) throw new DomainException('Bild nicht gefunden.');
        return ['path'=>$this->path($image), 'mime'=>str_ends_with($image['file'], '.jpg') ? 'image/jpeg' : 'image/png'];
    }
}
