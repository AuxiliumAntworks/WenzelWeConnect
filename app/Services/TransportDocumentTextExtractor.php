<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Env;
use RuntimeException;

/** Poppler only. No network, shell interpolation, AI provider, or automatic installation. */
final class TransportDocumentTextExtractor
{
    public function __construct(private readonly ?string $binary=null) {}
    public function extract(string $path): string
    {
        $binary=$this->binary ?? (string)Env::get('TRANSPORT_PDFTOTEXT_BIN','/usr/bin/pdftotext');
        if (!str_starts_with($binary,'/') || str_contains($binary,"\0") || !function_exists('proc_open')) throw new RuntimeException('Die lokale PDF-Auslesung ist nicht eingerichtet. Bitte Angaben aus dem Dokument manuell übernehmen.');
        // PHP open_basedir can reject stat() on /usr/bin although process execution is allowed.
        // The trusted absolute executable path is passed directly, never through a shell.
        // Validate the input inside PHP's allowed filesystem before starting the process.
        if (!is_file($path) || !is_readable($path)) throw new RuntimeException('Das gespeicherte PDF ist nicht mehr verfügbar. Bitte erneut hochladen.');
        $process=@proc_open([$binary,'-layout','-enc','UTF-8','-nopgbrk',$path,'-'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,['PATH'=>'/usr/bin:/bin','LANG'=>'C.UTF-8']);
        if (!is_resource($process)) throw new RuntimeException('Die lokale PDF-Auslesung ist nicht eingerichtet. Bitte Angaben aus dem Dokument manuell übernehmen.');
        fclose($pipes[0]);stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);
        $text='';$error='';$started=microtime(true);$status=null;
        try {
            do {
                $read=[$pipes[1],$pipes[2]];$write=null;$except=null;
                @stream_select($read,$write,$except,0,100000);
                $text.=(string)stream_get_contents($pipes[1],65536);
                $error.=(string)stream_get_contents($pipes[2],8192);
                if (strlen($text)>1048576 || strlen($error)>8192 || microtime(true)-$started>15) throw new RuntimeException('Die PDF-Auslesung hat das Größen- oder Zeitlimit erreicht. Bitte die Angaben manuell ergänzen.');
                $status=proc_get_status($process);
            } while ($status['running'] || !feof($pipes[1]));
            if (in_array($status['exitcode'],[126,127],true)) throw new RuntimeException('Die lokale PDF-Auslesung ist nicht eingerichtet. Bitte Angaben aus dem Dokument manuell übernehmen.');
            if ($status['exitcode']!==0 || trim($text)==='') throw new RuntimeException('Das PDF enthält keinen auslesbaren Text oder ist geschützt. Bitte die Angaben aus dem Dokument manuell übernehmen.');
            return $text;
        } finally {
            if (($status['running']??true)) proc_terminate($process,9);
            fclose($pipes[1]);fclose($pipes[2]);proc_close($process);
        }
    }
}
