<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Env;
use RuntimeException;

/** Private, rebuildable proof index. No message bodies, recipients or download capabilities. */
final class AuthenticityRegistry
{
    public function __construct(private readonly ?string $directory = null) {}

    public function root(): string
    {
        return $this->directory ?? (string)Env::get('AUTHENTICITY_DIRECTORY', dirname(__DIR__, 2).'/storage/authenticity');
    }

    public function put(string $kind, string $key, array $record): void
    {
        $path = $this->path($kind, $key);
        $directory = dirname($path);
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Prüfregister ist nicht beschreibbar.');
        }
        $temporary = @tempnam($directory, '.proof-');
        if ($temporary === false) { throw new RuntimeException('Prüfregister ist nicht beschreibbar.'); }
        try {
            $json = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if (!@chmod($temporary, 0600) || @file_put_contents($temporary, $json, LOCK_EX) !== strlen($json)
                || !@rename($temporary, $path)) { throw new RuntimeException('Prüfregister konnte nicht gespeichert werden.'); }
        } finally { if (is_file($temporary)) { unlink($temporary); } }
    }

    public function get(string $kind, string $key): ?array
    {
        $path = $this->path($kind, $key);
        if (!is_file($path)) { return null; }
        if (filesize($path) > 65536) { throw new RuntimeException('Ungültiger Prüfeintrag.'); }
        $record = json_decode((string)@file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        return is_array($record) ? $record : null;
    }

    /** Fixed buckets keep anonymous rate-limit storage bounded; no raw IP addresses are stored. */
    public function allow(string $address, ?int $now = null): bool
    {
        $key = hash('sha256', 'rate:'.substr(hash('sha256', $address), 0, 3));
        $path = $this->path('rate', $key);
        if (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0700, true) && !is_dir(dirname($path))) {
            throw new RuntimeException('Prüfung vorübergehend nicht verfügbar.');
        }
        $file = @fopen($path, 'c+');
        if (!$file) { throw new RuntimeException('Prüfung vorübergehend nicht verfügbar.'); }
        try {
            @chmod($path, 0600);
            if (!flock($file, LOCK_EX)) { throw new RuntimeException('Prüfung vorübergehend nicht verfügbar.'); }
            $row = json_decode((string)stream_get_contents($file), true) ?: [];
            $window = intdiv($now ?? time(), 60);
            $count = ($row['window'] ?? null) === $window ? (int)($row['count'] ?? 0) : 0;
            if ($count >= 30) { return false; }
            rewind($file); ftruncate($file, 0);
            $json = json_encode(['window'=>$window, 'count'=>$count + 1], JSON_THROW_ON_ERROR);
            if (fwrite($file, $json) !== strlen($json) || !fflush($file)) { throw new RuntimeException('Prüfung vorübergehend nicht verfügbar.'); }
            return true;
        } finally { flock($file, LOCK_UN); fclose($file); }
    }

    private function path(string $kind, string $key): string
    {
        if (!in_array($kind, ['mail','file','rate'], true) || !preg_match('/^[a-f0-9]{64}$/D', $key)) {
            throw new RuntimeException('Ungültiger Registerschlüssel.');
        }
        $path = rtrim($this->root(), '/').'/'.$kind.'/'.substr($key, 0, 2).'/'.$key.'.json';
        // Refuse links in every existing path component, including configured storage roots.
        for ($part = $path; $part !== dirname($part); $part = dirname($part)) {
            if (is_link($part)) { throw new RuntimeException('Verknüpftes Prüfregister ist nicht zulässig.'); }
        }
        return $path;
    }
}
