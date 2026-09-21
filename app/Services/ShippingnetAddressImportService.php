<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class ShippingnetAddressImportService
{
    private readonly ShippingnetAddressRepository $repository;
    public function __construct(private readonly PDO $pdo, private readonly ?string $directory = null)
    {
        $this->repository=new ShippingnetAddressRepository($pdo);
    }
    public function root(): string
    {
        return $this->directory ?? (trim((string)($_ENV['SHIPPINGNET_COMPANIES_DIR'] ?? getenv('SHIPPINGNET_COMPANIES_DIR') ?: '')) ?: dirname(__DIR__,2).'/import/import_sn/adresses');
    }
    public function files(bool $newestFirst = false): array
    {
        $files=[];
        if (!is_dir($this->root())) return [];
        if (!is_readable($this->root())) throw new RuntimeException('Der Importeingang ist nicht lesbar. Bitte Verzeichnisrechte prüfen.');
        foreach (new \DirectoryIterator($this->root()) as $entry) {
            if (!$entry->isFile() || $entry->isLink() || strtolower($entry->getExtension()) !== 'csv') continue;
            $files[]=['name'=>$entry->getFilename(),'mtime'=>$entry->getMTime(),'size'=>$entry->getSize()];
        }
        usort($files,static fn($a,$b) => $newestFirst
            ? ($b['mtime'] <=> $a['mtime'] ?: strnatcmp($b['name'],$a['name']))
            : ($a['mtime'] <=> $b['mtime'] ?: strnatcmp($a['name'],$b['name'])));
        return $files;
    }
    public function source(string $filename): array
    {
        $file=$this->path($filename);
        return ['filename'=>$filename,'sha256'=>hash_file('sha256',$file),'mtime'=>(int)filemtime($file)];
    }
    public function preview(string $filename, array $decisions = [], ?callable $progress = null): array
    {
        $file=$this->path($filename);
        $hash=hash_file('sha256',$file);
        $records=$this->readRecords($file,$progress);
        if (!$records) throw new RuntimeException('Die Datei enthält keine Adresszeilen; kein vollständiger Abgleich möglich.');
        $progress && $progress(['phase'=>'loading','processed'=>0,'total'=>count($records),'counts'=>[]]);
        $plan=ShippingnetAddressMatcher::calculate($records,$this->repository->snapshot(),ShippingnetAddressSettings::load($this->pdo),$decisions,$progress);
        if (!hash_equals($hash,hash_file('sha256',$file))) throw new RuntimeException('Die Datei wurde während des Lesens geändert. Bitte erneut testen.');
        return $plan + ['simulation'=>true,'filename'=>$filename,'sha256'=>$hash,'id'=>null];
    }
    public function scan(bool $simulation = false): array
    {
        $config=ShippingnetAddressSettings::load($this->pdo);
        if (!$simulation && !$config['cron_enabled']) return ['ok'=>true,'status'=>'disabled','results'=>[]];
        $results=[];
        foreach ($this->files() as $file) {
            if (!$this->oldEnough($file['mtime'])) continue;
            try { $results[]=$simulation ? $this->preview($file['name']) : $this->run($file['name'],0); }
            catch (Throwable $e) { $results[]=['filename'=>$file['name'],'error'=>$e->getMessage()]; }
        }
        return ['ok'=>!array_filter($results,static fn($r) => !empty($r['error'])),'simulation'=>$simulation,'results'=>$results];
    }
    public function run(string $filename, int $actor, string $expectedHash = '', array $decisions = [], ?callable $progress = null): array
    {
        $file=$this->path($filename);
        if (!$this->oldEnough((int)filemtime($file))) throw new RuntimeException('Datei ist noch zu jung; Übertragung abwarten.');
        $lockPath=$this->root().'/.companies.lock';
        if (is_link($lockPath)) throw new RuntimeException('Ungültige Import-Sperrdatei.');
        $lock=fopen($lockPath,'c');
        if (!$lock) throw new RuntimeException('Import-Sperre kann nicht geöffnet werden.');
        try {
            if (!flock($lock, LOCK_EX|LOCK_NB)) throw new RuntimeException('Ein Unternehmensabgleich läuft bereits.');
            clearstatcache(true,$file);
            $hash=hash_file('sha256',$file); $mtime=(int)filemtime($file);
            if ($expectedHash !== '' && !hash_equals($expectedHash,$hash)) throw new RuntimeException('Datei seit dem Testlauf geändert. Erneuten Testlauf starten.');
            $existing=$this->repository->existing($filename,$hash);
            if ($existing) {
                $this->archive($file,$existing['status'] === 'invalid' ? 'error' : 'success',(int)$existing['id']);
                ShippingnetAddressNotificationService::send($this->pdo,(int)$existing['id'],ShippingnetAddressSettings::load($this->pdo));
                return ['id'=>(int)$existing['id'],'filename'=>$filename,'duplicate'=>true,'simulation'=>false];
            }
            if ($mtime < $this->repository->latestMtime()) throw new RuntimeException('Die Datei ist älter als der letzte Abgleich. Nur Testlauf zulässig.');
            $config=ShippingnetAddressSettings::load($this->pdo);
            try {
                $records=$this->readRecords($file,$progress);
                if (!$records) throw new RuntimeException('Datei enthält keine Adresszeilen.');
            } catch (RuntimeException $e) {
                if (!hash_equals($hash,hash_file('sha256',$file))) throw new RuntimeException('Datei während des Lesens geändert.');
                $plan=$this->repository->failed($filename,$hash,$mtime,$e->getMessage(),$actor);
                $this->archive($file,'error',$plan['id']);
                ShippingnetAddressNotificationService::send($this->pdo,$plan['id'],$config);
                return $plan;
            }
            if (!hash_equals($hash,hash_file('sha256',$file))) throw new RuntimeException('Datei während des Lesens geändert.');
            $this->pdo->beginTransaction();
            try {
                $progress && $progress(['phase'=>'loading','processed'=>0,'total'=>count($records),'counts'=>[]]);
                $plan=ShippingnetAddressMatcher::calculate($records,$this->repository->snapshot(true),$config,$decisions,$progress);
                $plan['filename']=$filename; $plan['sha256']=$hash;
                $progress && $progress(['phase'=>'saving','processed'=>count($records),'total'=>count($records),'counts'=>array_count_values(array_column($plan['rows'],'status'))]);
                $plan=$this->repository->persist($plan,$filename,$hash,$mtime,$actor);
                $this->pdo->commit();
            } catch (Throwable $e) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $e; }
            $progress && $progress(['phase'=>'archiving','processed'=>count($records),'total'=>count($records),'counts'=>$plan['counts']]);
            // Commit before archival. An interrupted move can be retried without repeating writes.
            $this->archive($file,'success',$plan['id']);
            ShippingnetAddressNotificationService::send($this->pdo,$plan['id'],$config);
            return $plan;
        } finally { flock($lock,LOCK_UN); fclose($lock); }
    }
    public function resolve(int $runId, int $line, array $decision, int $actor): void
    {
        $lockPath=$this->root().'/.companies.lock';
        if (is_link($lockPath)) throw new RuntimeException('Ungültige Import-Sperrdatei.');
        $lock=fopen($lockPath,'c');
        if (!$lock) throw new RuntimeException('Import-Sperre kann nicht geöffnet werden.');
        try {
            if (!flock($lock,LOCK_EX|LOCK_NB)) throw new RuntimeException('Ein Unternehmensabgleich läuft bereits.');
            if ($runId !== $this->repository->latestRunId()) throw new RuntimeException('Bitte die Ergebnisliste des neuesten Abgleichs verwenden.');
            $run=$this->repository->run($runId);
            $report=json_decode($run['result_json'],true,512,JSON_THROW_ON_ERROR);
            $index=null;
            foreach ($report['rows'] as $i=>$row) if ($row['line'] === $line && in_array($row['status'],['manual','branch'],true)) $index=$i;
            if ($index === null || empty($decision['action'])) throw new RuntimeException('Keine offene Zeile oder Entscheidung ausgewählt.');
            $this->pdo->beginTransaction();
            try {
                $row=$report['rows'][$index];
                // Recalculate from server-owned source data; never accept posted names or matching scores.
                $record=array_intersect_key($row,array_flip(['line','data','raw','raw_base64','error','key_hint']));
                $plan=ShippingnetAddressMatcher::calculate([$record],$this->repository->snapshot(true),ShippingnetAddressSettings::load($this->pdo),[$line=>$decision]);
                if ($plan['rows'][0]['status'] === 'matched' || $plan['rows'][0]['action'] === '') throw new RuntimeException('Zuordnung inzwischen geändert. Neuen Abgleich prüfen.');
                $resolved=$this->repository->applyRows($plan,$actor);
                $report['rows'][$index]=$resolved['rows'][0];
                $report['rows'][$index]['resolved_by']=$actor;
                $report['rows'][$index]['resolved_at']=date('Y-m-d H:i:s');
                $report['counts']=array_count_values(array_column($report['rows'],'status'));
                $this->repository->updateRun($runId,['result_json'=>json_encode($report,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
                $this->pdo->commit();
            } catch (Throwable $e) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $e; }
        } finally { flock($lock,LOCK_UN); fclose($lock); }
    }

    private function readRecords(string $file,?callable $progress): array
    {
        $records=[];
        $progress && $progress(['phase'=>'reading','processed'=>0,'total'=>null,'counts'=>[]]);
        foreach (ShippingnetAddressCsv::rows($file) as $record) {
            $records[]=$record;
            $progress && $progress(['phase'=>'reading','processed'=>count($records),'total'=>null,'counts'=>[]]);
        }
        return $records;
    }

    private function archive(string $file, string $bucket, int $id): void
    {
        $dir=$this->root().'/'.$bucket;
        if (is_link($dir) || (!is_dir($dir) && !mkdir($dir,0700,true))) throw new RuntimeException('Archivverzeichnis kann nicht angelegt werden. Lauf wurde bereits protokolliert.');
        $target=$dir.'/'.$id.'-'.basename($file);
        if (file_exists($target)) {
            if (is_link($target) || !hash_equals(hash_file('sha256',$file),hash_file('sha256',$target))) throw new RuntimeException('Archivziel enthält einen anderen Inhalt.');
            if (!rename($file,$dir.'/'.$id.'-duplicate-'.bin2hex(random_bytes(6)).'-'.basename($file))) throw new RuntimeException('Doppelte Datei konnte nicht archiviert werden.');
            return;
        }
        if (!rename($file,$target)) throw new RuntimeException('Archivierung fehlgeschlagen. Quelldatei erneut abarbeiten.');
        $this->repository->updateRun($id,['archive_path'=>$target]);
    }
    private function path(string $filename): string
    {
        if ($filename === '' || basename($filename) !== $filename || str_contains($filename,"\0") || strtolower(pathinfo($filename,PATHINFO_EXTENSION)) !== 'csv') throw new RuntimeException('Ungültige CSV-Dateiauswahl.');
        $path=$this->root().'/'.$filename;
        if (is_link($path) || !is_file($path) || !is_readable($path)) throw new RuntimeException('CSV-Datei ist nicht verfügbar.');
        return $path;
    }
    private function oldEnough(int $mtime): bool
    {
        $age=max(1,(int)($_ENV['SHIPPINGNET_COMPANIES_MIN_AGE_SECONDS'] ?? getenv('SHIPPINGNET_COMPANIES_MIN_AGE_SECONDS') ?: 60));
        return time()-$mtime >= $age;
    }
}
