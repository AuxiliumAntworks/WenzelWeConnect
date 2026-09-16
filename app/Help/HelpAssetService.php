<?php
namespace App\Help;

final class HelpAssetService
{
    public static function resolve(string $directory, string $file): ?array
    {
        if (!preg_match('/^[a-z0-9._-]+\.(?:svg|png|jpe?g|webp)$/i', $file)) { return null; }
        $path = $directory.'/'.$file;
        if (!is_file($path)) { return null; }
        $type = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';
        if (!in_array($type, ['image/svg+xml', 'image/png', 'image/jpeg', 'image/webp'], true)) { return null; }
        return ['path'=>$path, 'type'=>$type.($type === 'image/svg+xml' ? '; charset=utf-8' : '')];
    }
}
