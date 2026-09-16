<?php
declare(strict_types=1);
namespace App\Services;
use Throwable;

final class BuildInspectionService
{
    private const FILES = [
        'public/index.php', 'app/Http/routes.php', 'app/Http/Controller/SystemCronController.php',
        'app/Services/CronStatusService.php', 'app/Http/Controller/DashboardController.php',
        'app/External/MssqlContacts.php',
    ];

    public static function inspect(string $root): array
    {
        $files = [];
        foreach (self::FILES as $relative) {
            $path = $root.'/'.$relative;
            $exists = is_file($path);
            $cached = false;
            if (function_exists('opcache_is_script_cached')) {
                try { $cached = opcache_is_script_cached($path); } catch (Throwable) {}
            }
            $files[] = [
                'path'=>$relative, 'exists'=>$exists,
                'modified'=>$exists ? date('Y-m-d H:i:s', (int)filemtime($path)) : '',
                'sha256'=>$exists ? (string)hash_file('sha256', $path) : '',
                'cached'=>$cached,
            ];
        }
        $status = function_exists('opcache_get_status') ? opcache_get_status(false) : false;
        return ['files'=>$files, 'opcacheEnabled'=>(bool)($status['opcache_enabled'] ?? false)];
    }

    public static function invalidate(string $root): string
    {
        if (!function_exists('opcache_invalidate')) { return 'OPcache-Invalidierung ist auf diesem PHP nicht verfügbar.'; }
        $results = [];
        foreach (self::FILES as $file) {
            $results[] = $file.': '.(opcache_invalidate($root.'/'.$file, true) ? 'invalidiert' : 'nicht im Cache/kein Erfolg');
        }
        return 'OPcache-Prüfung abgeschlossen: '.implode(' · ', $results).'.';
    }
}
