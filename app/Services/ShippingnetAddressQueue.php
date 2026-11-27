<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

/** Durable filesystem queue. A simulation never needs to write to the database. */
final class ShippingnetAddressQueue
{
    public function __construct(private readonly PDO $pdo, private readonly ?string $queueDirectory = null, private readonly ?string $sourceDirectory = null) {}

    public function root(): string
    {
        return $this->queueDirectory ?? (trim((string)($_ENV['SHIPPINGNET_COMPANIES_QUEUE_DIR'] ?? getenv('SHIPPINGNET_COMPANIES_QUEUE_DIR') ?: '')) ?: dirname(__DIR__,2).'/storage/shippingnet-companies-queue');
    }
    public function enqueue(string $kind, string $filename, int $actor, string $expectedHash = '', array $decisions = []): array
    {
        if (!in_array($kind,['preview','import'],true)) throw new RuntimeException('Unbekannter Queue-Auftrag.');
        if ($kind === 'import') ShippingnetAddressWriteGate::assert();
        $source=$this->service()->source($filename);
        if ($expectedHash !== '' && !hash_equals($expectedHash,$source['sha256'])) throw new RuntimeException('Datei seit dem Testlauf geändert. Erneuten Testlauf starten.');
        $decisions=self::decisions($decisions);
        return $this->locked('.enqueue.lock',function() use($kind,$source,$actor,$decisions): array {
            foreach ($this->recent(false) as $job) {
                if (in_array($job['status'],['queued','running'],true) && $job['kind']===$kind && $job['filename']===$source['filename'] && $job['sha256']===$source['sha256'] && $job['decisions']===$decisions) return $job;
            }
            $job=$source+['id'=>bin2hex(random_bytes(16)),'kind'=>$kind,'status'=>'queued','actor'=>$actor,'decisions'=>$decisions,'created_at'=>date('Y-m-d H:i:s'),'created_order'=>microtime(true),'message'=>'Wartet auf den Hintergrund-Worker.','error'=>'','run_id'=>null];
            $this->write($this->jobPath($job['id']),$job);
            return $job;
        });
    }
    public function recent(bool $limit = true): array
    {
        if (!is_dir($this->root())) return [];
        if (!is_readable($this->root())) throw new RuntimeException('Queue-Verzeichnis ist nicht lesbar.');
        $jobs=[];
        foreach (new \DirectoryIterator($this->root()) as $entry) {
            if ($entry->isLink() || !$entry->isFile() || !preg_match('/^[a-f0-9]{32}\.json$/D',$entry->getFilename())) continue;
            $jobs[]=$this->read($entry->getPathname());
        }
        usort($jobs,static fn($a,$b) => $b['created_order'] <=> $a['created_order']);
        return $limit ? array_slice($jobs,0,30) : $jobs;
    }
    public function job(string $id): array { return $this->read($this->jobPath($id)); }

    public function status(string $id): array
    {
        $job=$this->job($id);
        $status=array_intersect_key($job,array_flip(['id','kind','filename','status','message','error','run_id','created_at','started_at','finished_at','progress']));
        $end=strtotime($job['finished_at'] ?? '') ?: time();
        $status['elapsed_seconds']=isset($job['started_at']) ? max(0,$end-(strtotime($job['started_at']) ?: $end)) : 0;
        $status['heartbeat_age_seconds']=isset($job['progress']['updated_unix']) ? max(0,time()-(int)$job['progress']['updated_unix']) : null;
        return $status;
    }
    public function previewPage(string $id, int $page, string $category = ''): array
    {
        $category=ShippingnetAddressResultService::category($category);
        $job=$this->job($id);
        if ($job['kind'] !== 'preview' || $job['status'] !== 'completed') throw new RuntimeException('Testlauf ist noch nicht abgeschlossen.');
        $dir=$this->root().'/'.$id;
        $meta=$this->read($dir.'/report.json');
        $indexFile=$dir.'/category-index.json';
        if (is_file($indexFile)) $index=$this->read($indexFile);
        else {
            // Existing completed previews remain usable; scan only cached pages, never source or PDO.
            $index=array_fill_keys(array_keys(ShippingnetAddressResultService::LABELS),[]);
            for ($p=1;$p<=(int)$meta['pages'];$p++) {
                foreach ($this->read($dir.'/page-'.$p.'.json') as $offset=>$row) {
                    if (isset($index[$row['status']])) $index[$row['status']][]=($p-1)*50+$offset;
                }
            }
            $this->write($indexFile,$index);
        }
        $indices=$category!=='' ? $index[$category] : ($meta['total_rows'] ? range(0,$meta['total_rows']-1) : []);
        $selection=ShippingnetAddressResultService::page($indices,$page);
        $meta=array_replace($meta,array_diff_key($selection,['indices'=>true]));
        $meta['category']=$category;$meta['counts']=array_map('count',$index);$meta['rows']=[];
        $cachedPage=0;$rows=[];
        foreach ($selection['indices'] as $offset) {
            $p=intdiv($offset,50)+1;
            if ($p!==$cachedPage) { $rows=$this->read($dir.'/page-'.$p.'.json');$cachedPage=$p; }
            $meta['rows'][]=$rows[$offset%50];
        }
        $meta['decisions']=$job['decisions'];
        return $meta;
    }
    public function retry(string $id): array
    {
        $job=$this->job($id);
        if ($job['status'] !== 'failed') throw new RuntimeException('Nur fehlgeschlagene Aufträge können erneut eingereiht werden.');
        // Reuse the original identity so a committed import can be recovered even after archival.
        return $this->locked('.enqueue.lock',function()use($id):array {
            $job=$this->job($id);
            if ($job['status'] !== 'failed') throw new RuntimeException('Auftrag wurde inzwischen geändert.');
            $job['attempts']=0;$job['status']='queued';$job['message']='Erneut eingereiht.';$job['error']='';
            unset($job['progress'],$job['started_at'],$job['finished_at']);
            $this->write($this->jobPath($id),$job);return $job;
        });
    }
    public function previewRow(string $id,int $line): array
    {
        $job=$this->job($id);
        if ($job['kind']!=='preview' || $job['status']!=='completed') throw new RuntimeException('Testlauf ist nicht verfügbar.');
        $source=$this->service()->source($job['filename']);
        if (!hash_equals($job['sha256'],$source['sha256'])) throw new RuntimeException('Importdatei wurde geändert. Neuen Testlauf starten.');
        $meta=$this->read($this->root().'/'.$id.'/report.json');
        for ($page=1;$page<=(int)$meta['pages'];$page++) {
            foreach ($this->read($this->root().'/'.$id.'/page-'.$page.'.json') as $row) if ((int)$row['line']===$line) return $row;
        }
        throw new RuntimeException('Importzeile nicht gefunden.');
    }
    public function processNext(): array
    {
        return $this->locked('.worker.lock',function():array {
            $jobs=array_reverse($this->recent(false));$job=null;
            foreach ($jobs as $candidate) if (in_array($candidate['status'],['running','queued'],true)) { $job=$candidate;break; }
            if (!$job) return ['status'=>'idle'];
            // A running job with an obtainable worker lock was interrupted; recover it safely.
            $job['status']='running';$job['started_at']=date('Y-m-d H:i:s');$job['message']=$job['kind']==='preview' ? 'Adressdatei wird geprüft.' : 'Adressdatei wird abgeglichen.';
            unset($job['finished_at'],$job['progress']);
            $this->write($this->jobPath($job['id']),$job);
            $lastWrite=0.0;$lastPhase='';
            $progress=function(array $value)use(&$job,&$lastWrite,&$lastPhase):void {
                $phase=(string)$value['phase'];$now=microtime(true);
                $job['progress']=$value+['updated_at'=>date('Y-m-d H:i:s'),'updated_unix'=>time()];
                $job['message']=match($phase) {
                    'reading'=>'CSV wird eingelesen: '.$value['processed'].' Zeilen.',
                    'loading'=>'WeConnect-Stammdaten werden geladen.',
                    'matching'=>'Zuordnung wird geprüft: '.$value['processed'].' von '.$value['total'].' Zeilen.',
                    'checking'=>'Zuordnungen auf Konflikte und fehlende Kundennummern prüfen.',
                    'saving'=>'Ergebnis wird gespeichert.',
                    'archiving'=>'Datei wird archiviert und Benachrichtigung verarbeitet.',
                    default=>'Quelldatei wird vorbereitet.',
                };
                // Publish immediately on phase changes, otherwise at most twice per second.
                if ($phase===$lastPhase && $now-$lastWrite<0.5) return;
                $lastWrite=$now;$lastPhase=$phase;
                try {$this->write($this->jobPath($job['id']),$job);}
                catch (Throwable $e) {error_log('Shipping.net progress update failed: '.$e->getMessage());}
            };
            $progress(['phase'=>'preparing','processed'=>0,'total'=>null,'counts'=>[]]);
            try {
                $job['attempts']=(int)($job['attempts'] ?? 0)+1;
                $this->write($this->jobPath($job['id']),$job);
                if ($job['attempts']>3) throw new RuntimeException('Worker mehrfach unterbrochen. Server-Log und Speicherlimit prüfen; danach erneut einreihen.');
                if ($job['kind']==='preview') {
                    $source=$this->service()->source($job['filename']);
                    if (!hash_equals($job['sha256'],$source['sha256'])) throw new RuntimeException('Quelldatei wurde nach dem Einreihen geändert. Neuen Testlauf starten.');
                    $plan=$this->service()->preview($job['filename'],$job['decisions'],$progress);
                    if (!hash_equals($job['sha256'],$plan['sha256'])) throw new RuntimeException('Quelldatei wurde während des Testlaufs geändert.');
                    $progress(['phase'=>'saving','processed'=>count($plan['rows']),'total'=>count($plan['rows']),'counts'=>array_count_values(array_column($plan['rows'],'status'))]);
                    $this->storePreview($job['id'],$plan);
                } else {
                    $repo=new ShippingnetAddressRepository($this->pdo);
                    $committed=$repo->existing($job['filename'],$job['sha256']);
                    if ($committed && !is_file($this->service()->root().'/'.$job['filename'])) {
                        $job['run_id']=(int)$committed['id'];
                        ShippingnetAddressNotificationService::send($this->pdo,$job['run_id'],ShippingnetAddressSettings::load($this->pdo));
                    } else {
                        $plan=$this->service()->run($job['filename'],(int)$job['actor'],$job['sha256'],$job['decisions'],$progress);
                        $job['run_id']=(int)$plan['id'];
                    }
                }
                $job['status']='completed';$job['message']=$job['kind']==='preview' ? 'Simulation abgeschlossen. Keine Datenbankänderungen.' : 'Abgleich abgeschlossen. Ergebnisbericht prüfen.';
                $job['progress']['phase']='completed';
            } catch (Throwable $e) {
                $job['status']='failed';$job['error']=mb_substr($e->getMessage(),0,2000);$job['message']='Verarbeitung fehlgeschlagen. Der Auftrag kann erneut eingereiht werden.';
            }
            $job['finished_at']=date('Y-m-d H:i:s');$this->write($this->jobPath($job['id']),$job);
            return $this->status($job['id']);
        });
    }
    public function enqueueIncoming(bool $simulation = false): array
    {
        if (!$simulation && (!ShippingnetAddressWriteGate::$enabled || !ShippingnetAddressSettings::load($this->pdo)['cron_enabled'])) return ['ok'=>true,'status'=>'disabled','queued'=>0];
        $age=max(1,(int)($_ENV['SHIPPINGNET_COMPANIES_MIN_AGE_SECONDS'] ?? getenv('SHIPPINGNET_COMPANIES_MIN_AGE_SECONDS') ?: 60));
        $jobs=[];$errors=[];
        foreach ($this->service()->files() as $file) {
            if (time()-$file['mtime'] < $age) continue;
            try { $jobs[]=$this->enqueue($simulation ? 'preview' : 'import',$file['name'],0)['id']; }
            catch (Throwable $error) { $errors[$file['name']]=$error->getMessage(); }
        }
        return ['ok'=>!$errors,'status'=>'queued','simulation'=>$simulation,'queued'=>count($jobs),'jobs'=>$jobs,'errors'=>$errors];
    }
    public static function decisions(array $input): array
    {
        $result=[];
        foreach ($input as $line=>$choice) {
            if (!is_array($choice) || !ctype_digit((string)$line) || (int)$line<2) throw new RuntimeException('Ungültige Zeilenauswahl.');
            $action=(string)($choice['action'] ?? '');
            if (!in_array($action,['','assign','new_customer','new_branch'],true)) throw new RuntimeException('Ungültige Zuordnungsaktion.');
            if ($action !== '') $result[(int)$line]=['action'=>$action,'customer_id'=>max(0,(int)($choice['customer_id'] ?? 0)),'customer_address_id'=>max(0,(int)($choice['customer_address_id'] ?? 0))];
        }
        ksort($result); return $result;
    }
    private function storePreview(string $id, array $plan): void
    {
        $dir=$this->root().'/'.$id;
        if (is_link($dir) || (!is_dir($dir) && !mkdir($dir,0700))) throw new RuntimeException('Vorschauverzeichnis kann nicht angelegt werden.');
        $rows=$plan['rows'];$plan['total_rows']=count($rows);$plan['pages']=max(1,(int)ceil(count($rows)/50));$plan['counts']=array_count_values(array_column($rows,'status'));
        $this->write($dir.'/category-index.json',ShippingnetAddressResultService::index($rows));
        unset($plan['rows']);
        if (!$rows) $this->write($dir.'/page-1.json',[]);
        foreach (array_chunk($rows,50) as $index=>$chunk) $this->write($dir.'/page-'.($index+1).'.json',$chunk);
        $this->write($dir.'/report.json',$plan);
    }
    private function service(): ShippingnetAddressImportService { return new ShippingnetAddressImportService($this->pdo,$this->sourceDirectory); }
    private function jobPath(string $id): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new RuntimeException('Ungültige Auftrags-ID.');
        return $this->root().'/'.$id.'.json';
    }
    private function read(string $path): array
    {
        if (is_link($path) || !is_file($path) || !is_readable($path)) throw new RuntimeException('Auftrag oder Ergebnis ist nicht verfügbar.');
        $value=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        if (!is_array($value)) throw new RuntimeException('Ungültiges Queue-Ergebnis.');
        return $value;
    }
    private function write(string $path, array $value): void
    {
        if (is_link($path)) throw new RuntimeException('Ungültige Queue-Datei.');
        $temporary=$path.'.'.bin2hex(random_bytes(6)).'.tmp';
        try {
            $json=json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            if (file_put_contents($temporary,$json,LOCK_EX) !== strlen($json)) throw new RuntimeException('Queue-Datei konnte nicht geschrieben werden.');
            chmod($temporary,0600);
            if (!rename($temporary,$path)) throw new RuntimeException('Queue-Datei konnte nicht atomar gespeichert werden.');
        } finally { if (is_file($temporary)) unlink($temporary); }
    }
    private function locked(string $name, callable $action): array
    {
        $root=$this->root();
        if (is_link($root) || (!is_dir($root) && !mkdir($root,0700,true))) throw new RuntimeException('Queue-Verzeichnis kann nicht angelegt werden.');
        if (!is_file($root.'/.htaccess') && file_put_contents($root.'/.htaccess',"Require all denied\n",LOCK_EX) === false) throw new RuntimeException('Queue-Verzeichnisschutz konnte nicht geschrieben werden.');
        if (is_link($root.'/'.$name)) throw new RuntimeException('Ungültige Queue-Sperre.');
        $lock=fopen($root.'/'.$name,'c');
        if (!$lock) throw new RuntimeException('Queue-Sperre kann nicht geöffnet werden.');
        try {
            if (!flock($lock,LOCK_EX|LOCK_NB)) {
                if ($name==='.worker.lock') return ['status'=>'busy'];
                throw new RuntimeException('Eine Queue-Aktion läuft bereits. Bitte erneut versuchen.');
            }
            return $action();
        } finally { flock($lock,LOCK_UN);fclose($lock); }
    }
}
