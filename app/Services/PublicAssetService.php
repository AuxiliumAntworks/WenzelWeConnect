<?php

namespace App\Services;

use App\Admin\Layout;

final class PublicAssetService
{
    public function robots(): void
    {
        $noindex = true;
        try {
            $noindex = ((Layout::settings()['seo_noindex_nofollow'] ?? '1') === '1');
        } catch (\Throwable) {}
        header('Content-Type: text/plain; charset=utf-8');
        echo $noindex ? "User-agent: *\nDisallow: /\n" : "User-agent: *\nAllow: /\n";
    }

    public function font(): void
    {
        $path = parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '';
        $fontsRoot = realpath(dirname(__DIR__, 2).'/storage/fonts');
        $requested = ltrim(substr($path, strlen('/storage/fonts/')), '/');
        $file = ($fontsRoot && $requested !== '' && !str_contains($requested, '..'))
            ? realpath($fontsRoot.'/'.$requested)
            : false;
        if (!$fontsRoot || !$file || !str_starts_with($file, $fontsRoot.DIRECTORY_SEPARATOR) || !is_file($file)) {
            http_response_code(404); exit('Not found');
        }
        $types = ['css'=>'text/css; charset=utf-8', 'ttf'=>'font/ttf', 'woff'=>'font/woff', 'woff2'=>'font/woff2'];
        $extension = strtolower((string)pathinfo($file, PATHINFO_EXTENSION));
        if (!isset($types[$extension])) { http_response_code(404); exit('Not found'); }
        header('Content-Type: '.$types[$extension]);
        header('Cache-Control: public, max-age=31536000, immutable');
        header('X-Content-Type-Options: nosniff');
        readfile($file);
    }
}
