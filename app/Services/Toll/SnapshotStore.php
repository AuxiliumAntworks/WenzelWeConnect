<?php
declare(strict_types=1);
namespace App\Services\Toll;

use RuntimeException;

/** Dedicated non-public directory; immutable evidence/versions, atomic per-source pointers. */
final class SnapshotStore
{
    private $lock;

    public function __construct(private readonly string $directory)
    {
        if ($directory==='' || $directory[0]!=='/' || preg_match('~(?:^|/)public(?:/|$)~', $directory)) {
            throw new RuntimeException('Ein absoluter Speicherpfad außerhalb von public ist erforderlich.');
        }
        $this->mkdir($directory);
        $real = realpath($directory);
        if (!$real || $real!==rtrim($directory, '/') || preg_match('~(?:^|/)public(?:/|$)~', $real)) {
            throw new RuntimeException('Speicherpfad muss kanonisch und ohne symbolische Links sein.');
        }
        if (is_link($directory.'/.import.lock')) { throw new RuntimeException('Ungültige Sperrdatei.'); }
        $this->lock = fopen($directory.'/.import.lock', 'c');
        if (!$this->lock || !flock($this->lock, LOCK_EX|LOCK_NB)) { throw new RuntimeException('Ein Mautimport läuft bereits.'); }
        foreach (['evidence','versions','latest','runs'] as $name) { $this->mkdir($directory.'/'.$name); }
    }

    public function __destruct()
    {
        if (is_resource($this->lock)) { flock($this->lock, LOCK_UN); fclose($this->lock); }
    }

    private function mkdir(string $path): void
    {
        if (is_link($path) || (!is_dir($path) && !mkdir($path,0700,true))) { throw new RuntimeException('Speicherverzeichnis nicht verfügbar.'); }
    }

    private function write(string $path, string $content): void
    {
        if (is_link($path)) { throw new RuntimeException('Symbolische Zieldatei nicht erlaubt.'); }
        $tmp = $path.'.'.bin2hex(random_bytes(8)).'.tmp';
        try {
            $fp = fopen($tmp, 'x');
            if (!$fp) { throw new RuntimeException('Temporäre Datei nicht verfügbar.'); }
            chmod($tmp, 0600);
            try {
                if (fwrite($fp, $content)!==strlen($content) || !fflush($fp)) { throw new RuntimeException('Importdatei nicht vollständig geschrieben.'); }
            } finally { fclose($fp); }
            if (!rename($tmp,$path)) { throw new RuntimeException('Importdatei nicht atomar gespeichert.'); }
        } finally { if (is_file($tmp)) { unlink($tmp); } }
    }

    private static function json(array $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    }

    public function save(array $data): string
    {
        if (!preg_match('/^[a-z0-9-]+$/D', $data['source_id'])) { throw new RuntimeException('Ungültige Quellkennung.'); }
        $evidence = $data['evidence']; unset($data['evidence']);
        $data['evidence'] = [];
        foreach ($evidence as $document) {
            $sha = hash('sha256', $document['body']);
            $file = $this->directory.'/evidence/'.$sha.'.bin';
            if (is_file($file)) {
                if (is_link($file) || hash_file('sha256',$file)!==$sha) { throw new RuntimeException('Quelldatei wurde verändert.'); }
            } else { $this->write($file,$document['body']); }
            $data['evidence'][] = ['url'=>$document['url'], 'sha256'=>$sha, 'content_type'=>$document['content_type']];
        }
        $json = self::json($data);
        $hash = hash('sha256',$json);
        $version = $data['source_id'].'-'.$hash.'.json';
        $file = $this->directory.'/versions/'.$version;
        $status = is_file($file) ? 'unchanged' : 'imported';
        if (is_file($file)) {
            if (is_link($file) || hash_file('sha256',$file)!==$hash) { throw new RuntimeException('Tarifversion wurde verändert.'); }
        } else { $this->write($file,$json); }
        $pointer = ['version'=>$version,'sha256'=>$hash,'checked_at'=>gmdate('c'),'source_sha256'=>$data['source_sha256']];
        $this->write($this->directory.'/latest/'.$data['source_id'].'.json',self::json($pointer));
        return $status;
    }

    public function recordRun(array $report): void
    {
        $this->write($this->directory.'/runs/'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(5)).'.json', self::json($report));
        // Consumers must check this state: a preserved old snapshot is not a successful refresh.
        $stateFile = $this->directory.'/source-state.json';
        if (is_link($stateFile)) { throw new RuntimeException('Symbolische Statusdatei nicht erlaubt.'); }
        $states = is_file($stateFile) ? json_decode(file_get_contents($stateFile),true,512,JSON_THROW_ON_ERROR) : [];
        foreach ($report['sources'] as $id=>$state) { $states[$id] = ['checked_at'=>$report['started_at']] + $state; }
        $this->write($stateFile,self::json($states));
    }
}
