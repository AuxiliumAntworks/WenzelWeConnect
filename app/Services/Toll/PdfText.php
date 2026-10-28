<?php
declare(strict_types=1);
namespace App\Services\Toll;

use RuntimeException;

final class PdfText
{
    /** Optional Poppler dependency. No shell interpolation; bounded pages, output and runtime. */
    public function extract(string $pdf): string
    {
        if (!str_starts_with($pdf, '%PDF-') || strlen($pdf)>OfficialSourceClient::MAX_BYTES) {
            throw new RuntimeException('Quelle ist kein zulässiges PDF.');
        }
        $dir = sys_get_temp_dir().'/weconnect-toll-'.bin2hex(random_bytes(12));
        if (!mkdir($dir, 0700)) { throw new RuntimeException('PDF-Arbeitsverzeichnis fehlt.'); }
        $process = null;
        $pipes = [];
        try {
            if (file_put_contents($dir.'/source.pdf', $pdf)!==strlen($pdf)) { throw new RuntimeException('PDF konnte nicht bereitgestellt werden.'); }
            $process = proc_open(['pdftotext','-f','1','-l','10','-layout','-enc','UTF-8',$dir.'/source.pdf','-'],
                [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
            if (!is_resource($process)) { throw new RuntimeException('pdftotext ist nicht verfügbar.'); }
            fclose($pipes[0]); unset($pipes[0]);
            stream_set_blocking($pipes[1], false); stream_set_blocking($pipes[2], false);
            $text = ''; $error = ''; $start = microtime(true);
            do {
                $text .= stream_get_contents($pipes[1]);
                $error .= stream_get_contents($pipes[2]);
                if (strlen($text)+strlen($error)>2097152 || microtime(true)-$start>15) {
                    proc_terminate($process, 9);
                    throw new RuntimeException('PDF-Verarbeitung überschreitet das Limit.');
                }
                $status = proc_get_status($process);
                if (!$status['running']) { break; }
                usleep(10000);
            } while (true);
            $text .= stream_get_contents($pipes[1]);
            if ($status['exitcode']!==0 || trim($text)==='' || strlen($text)>2097152) {
                throw new RuntimeException('PDF nicht lesbar; Poppler pdftotext erforderlich.');
            }
            return $text;
        } finally {
            foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
            if (is_resource($process)) { proc_close($process); }
            @unlink($dir.'/source.pdf'); @rmdir($dir);
        }
    }
}
