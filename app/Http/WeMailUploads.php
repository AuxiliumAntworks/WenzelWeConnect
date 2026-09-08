<?php
declare(strict_types=1);
namespace App\Http;
use RuntimeException;

final class WeMailUploads
{
    public static function read(mixed $input): array
    {
        if (!is_array($input) || !isset($input['name'])) { return []; }
        $names = is_array($input['name']) ? $input['name'] : [$input['name']];
        $tmpNames = is_array($input['tmp_name'] ?? null) ? $input['tmp_name'] : [$input['tmp_name'] ?? ''];
        $sizes = is_array($input['size'] ?? null) ? $input['size'] : [$input['size'] ?? 0];
        $errors = is_array($input['error'] ?? null) ? $input['error'] : [$input['error'] ?? UPLOAD_ERR_NO_FILE];
        if (count($names) > 10) { throw new RuntimeException('Maximal zehn neue Anhänge sind pro Nachricht erlaubt.'); }
        $attachments = [];
        foreach ($names as $index => $originalName) {
            $error = (int)($errors[$index] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE) { continue; }
            if ($error !== UPLOAD_ERR_OK) { throw new RuntimeException('Ein Anhang konnte nicht vollständig hochgeladen werden.'); }
            $size = max(0, (int)($sizes[$index] ?? 0));
            if ($size < 1 || $size > 3 * 1024 * 1024) { throw new RuntimeException('Neue Anhänge dürfen jeweils maximal 3 MB groß sein.'); }
            $tmpName = (string)($tmpNames[$index] ?? '');
            if ($tmpName === '' || !is_uploaded_file($tmpName)) { throw new RuntimeException('Ein hochgeladener Anhang ist nicht verfügbar.'); }
            $content = file_get_contents($tmpName);
            if ($content === false) { throw new RuntimeException('Ein Anhang konnte nicht gelesen werden.'); }
            $name = trim(str_replace(["\r", "\n", '/', '\\'], '_', (string)$originalName)) ?: 'Anhang';
            $mime = class_exists('finfo') ? (string)((new \finfo(FILEINFO_MIME_TYPE))->file($tmpName) ?: 'application/octet-stream') : 'application/octet-stream';
            $attachments[] = ['name'=>$name, 'mime'=>$mime, 'content'=>$content];
        }
        return $attachments;
    }
}
