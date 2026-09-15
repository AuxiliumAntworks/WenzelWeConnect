<?php
declare(strict_types=1);
namespace App\Services;

use Closure;
use DateTimeImmutable;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

final class ImprovementSuggestionScreenshotService
{
    private string $root;
    public function __construct(?string $root = null, private readonly ?Closure $isUpload = null, private readonly ?Closure $moveUpload = null)
    {
        $this->root = $root ?? dirname(__DIR__, 2);
    }

    public function store(array $upload, DateTimeImmutable $now): array
    {
        $error = (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) { return []; }
        if ($error !== UPLOAD_ERR_OK) { throw new RuntimeException('Der Screenshot konnte nicht hochgeladen werden. Fehlercode '.$error.'.'); }
        $tmp = (string)($upload['tmp_name'] ?? '');
        if ($tmp === '' || !($this->isUpload ? ($this->isUpload)($tmp) : is_uploaded_file($tmp))) { throw new RuntimeException('Der Screenshot-Upload ist ungültig.'); }
        $size = filesize($tmp);
        if (!$size || $size > 10 * 1024 * 1024) { throw new RuntimeException('Der Screenshot darf maximal 10 MB groß sein.'); }
        $mime = (string)(new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $extensions = ['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'];
        if (!isset($extensions[$mime]) || @getimagesize($tmp) === false) { throw new RuntimeException('Erlaubt sind ausschließlich gültige PNG-, JPEG- oder WebP-Screenshots.'); }
        $base = $this->root.'/storage/improvement_suggestions';
        $relative = 'storage/improvement_suggestions/'.$now->format('Y/m');
        $dir = $this->root.'/'.$relative;
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) { throw new RuntimeException('Screenshot-Verzeichnis konnte nicht erstellt werden.'); }
        $baseReal = realpath($base); $dirReal = realpath($dir);
        if (!$baseReal || !$dirReal || !str_starts_with($dirReal, $baseReal.DIRECTORY_SEPARATOR)) { throw new RuntimeException('Ungültiges Screenshot-Verzeichnis.'); }
        $name = 'suggestion-'.bin2hex(random_bytes(16)).'.'.$extensions[$mime];
        $path = $dir.'/'.$name;
        try {
            if (!($this->moveUpload ? ($this->moveUpload)($tmp, $path) : move_uploaded_file($tmp, $path))) { throw new RuntimeException('Screenshot konnte nicht gespeichert werden.'); }
            @chmod($path, 0640);
            $hash = hash_file('sha256', $path);
            if (!$hash || filesize($path) !== $size) { throw new RuntimeException('Screenshot konnte nicht vollständig gespeichert werden.'); }
            return ['path'=>$relative.'/'.$name, 'mime'=>$mime, 'size'=>$size, 'sha256'=>$hash, 'absolute'=>$path];
        } catch (Throwable $e) { if (is_file($path)) { @unlink($path); } throw $e; }
    }

    public function remove(array $image): void
    {
        if (isset($image['path'])) {
            try { @unlink($this->resolve((string)$image['path'])); } catch (DomainException) {}
        }
    }

    public function find(PDO $pdo, int $id): array
    {
        $stmt = $pdo->prepare('SELECT screenshot_path,screenshot_mime FROM improvement_suggestions WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $path = $this->resolve((string)($row['screenshot_path'] ?? ''));
        $mime = (string)($row['screenshot_mime'] ?? '');
        if (!in_array($mime, ['image/png','image/jpeg','image/webp'], true)) { $mime = 'application/octet-stream'; }
        return ['path'=>$path, 'mime'=>$mime, 'name'=>'verbesserung-'.$id.'.'.pathinfo($path, PATHINFO_EXTENSION)];
    }

    private function resolve(string $relative): string
    {
        $base = realpath($this->root.'/storage/improvement_suggestions');
        $path = realpath($this->root.'/'.$relative);
        if (!str_starts_with($relative, 'storage/improvement_suggestions/') || !$base || !$path || !str_starts_with($path, $base.DIRECTORY_SEPARATOR) || !is_file($path)) { throw new DomainException('Screenshot nicht gefunden.'); }
        return $path;
    }
}
