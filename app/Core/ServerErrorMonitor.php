<?php
declare(strict_types=1);
namespace App\Core;

use Throwable;

/** Early bootstrap error capture. Deliberately independent of PDO, sessions and mail delivery. */
final class ServerErrorMonitor
{
    private static string $root='';
    private static bool $captured=false;
    private static string $reference='';
    private static string $reserve='';
    private static float $started=0;
    private static ?\Closure $notifier=null;

    public static function register(string $projectRoot): void
    {
        self::$root=$projectRoot;self::$started=microtime(true);self::$reserve=str_repeat(' ',262144);
        set_exception_handler(static function(Throwable $error):void {
            self::$reserve='';http_response_code(500);self::capture($error);self::render();exit(1);
        });
        register_shutdown_function(static function():void {
            self::$reserve='';
            if (!self::$captured) {
                $error=error_get_last();
                $fatal=$error && in_array($error['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR,E_RECOVERABLE_ERROR],true);
                if (!$fatal && (int)http_response_code()<500) return;
                if ($fatal) http_response_code(500);
                self::capture(null,$fatal ? $error : null);
                if ($fatal) self::render();
            }
            // Persist first, then deliver after finishing the response when PHP-FPM supports it.
            if (self::$notifier !== null) {
                try {
                    if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); }
                    (self::$notifier)();
                } catch (Throwable $failure) {
                    error_log('Fehlerbericht-Sofortversand: '.self::redact($failure->getMessage()));
                }
            }
        });
    }
    public static function setNotifier(callable $notifier): void
    {
        self::$notifier = \Closure::fromCallable($notifier);
    }

    public static function directory(?string $root = null): string
    {
        return trim((string)($_ENV['SYSTEM_ERROR_REPORT_DIR'] ?? getenv('SYSTEM_ERROR_REPORT_DIR') ?: '')) ?: ($root ?? self::$root ?: dirname(__DIR__,2)).'/storage/system-error-reports';
    }
    public static function capture(?Throwable $exception = null, ?array $fatal = null): string
    {
        if (self::$root==='') return ''; // No side effects in isolated CLI/library callers.
        if (self::$captured) return self::$reference;
        self::$captured=true;
        self::$reference='ERR-'.gmdate('Ymd-His').'-'.substr(hash('sha256',uniqid('',true)),0,8);
        $report=self::report($exception,$fatal,$_SERVER,$_SESSION ?? [],$_POST);
        $report['reference']=self::$reference;
        error_log(self::$reference.' HTTP '.$report['http_status'].' '.$report['type'].': '.$report['message'].' in '.$report['file'].':'.$report['line']);
        try { self::spool($report,self::directory()); }
        catch (Throwable $failure) { error_log(self::$reference.' Fehlerbericht konnte nicht eingereiht werden: '.$failure->getMessage()); }
        if (!headers_sent()) header('X-Wenzel-Error-Reference: '.self::$reference);
        return self::$reference;
    }
    public static function report(?Throwable $exception, ?array $fatal, array $server, array $session, array $post = []): array
    {
        $uri=(string)($server['REQUEST_URI'] ?? '/');$path=(string)(parse_url($uri,PHP_URL_PATH) ?: '/');
        $path=preg_replace('/(?<=\/)[a-f0-9]{24,}(?=\/|$)/i','[redacted]',$path);
        parse_str((string)(parse_url($uri,PHP_URL_QUERY) ?? ''),$query);
        $identifiers=[];
        foreach (['id','customer_id','offer_id','lead_id','tender_id','request_id','document_id','run','job','page'] as $key) {
            $value=($server['REQUEST_METHOD'] ?? '') === 'POST' ? ($post[$key] ?? $query[$key] ?? null) : ($query[$key] ?? null);
            if (is_scalar($value) && preg_match('/^[a-z0-9-]{1,64}$/i',(string)$value)) $identifiers[$key]=(string)$value;
        }
        $trace=[];
        if ($exception) foreach (array_slice($exception->getTrace(),0,40) as $frame) $trace[]=[
            'file'=>(string)($frame['file'] ?? ''),'line'=>(int)($frame['line'] ?? 0),
            'call'=>(string)($frame['class'] ?? '').(string)($frame['type'] ?? '').(string)($frame['function'] ?? ''),
        ];
        $causes=[];$cause=$exception?->getPrevious();
        while ($cause && count($causes)<5) {
            $causes[]=['type'=>get_class($cause),'message'=>self::redact($cause->getMessage()),'file'=>$cause->getFile(),'line'=>$cause->getLine()];
            $cause=$cause->getPrevious();
        }
        $status=(int)http_response_code();
        if ($status<500 || $status>599) $status=500;
        return ['created_at'=>gmdate('c'),'http_status'=>$status,'type'=>$exception ? get_class($exception) : ($fatal ? 'PHP fatal '.$fatal['type'] : 'HTTP '.$status),
            'message'=>self::redact($exception?->getMessage() ?? $fatal['message'] ?? 'Antwortstatus '.$status.' ohne unbehandelte Exception. Zugehöriges PHP-Log prüfen.'),
            'file'=>$exception?->getFile() ?? $fatal['file'] ?? '', 'line'=>$exception?->getLine() ?? (int)($fatal['line'] ?? 0),'trace'=>$trace,'causes'=>$causes,
            'method'=>substr((string)($server['REQUEST_METHOD'] ?? (PHP_SAPI==='cli' ? 'CLI' : '')),0,12),'path'=>$path,'identifiers'=>$identifiers,
            'user_id'=>(int)($session['user_id'] ?? 0),'php_version'=>PHP_VERSION,'sapi'=>PHP_SAPI,
            'build'=>defined('WENZEL_BUILD_ID') ? (string)WENZEL_BUILD_ID : 'bootstrap',
            'peak_memory_bytes'=>memory_get_peak_usage(true),'elapsed_seconds'=>self::$started ? round(microtime(true)-self::$started,3) : null];
    }
    public static function redact(string $message): string
    {
        // Never include trace arguments. Remove known secret values even from exception messages.
        foreach ([$_ENV,$_POST ?? [],$_SERVER ?? []] as $values) foreach ($values as $key=>$value) {
            if (is_string($value) && strlen($value)>=4 && preg_match('/password|passwd|secret|token|authorization|cookie|api.?key|csrf/i',(string)$key)) $message=str_replace($value,'[redacted]',$message);
        }
        foreach ([$_POST ?? [],$_COOKIE ?? []] as $values) {
            array_walk_recursive($values,static function($value) use (&$message):void { if (is_string($value) && strlen($value)>=4) $message=str_replace($value,'[redacted]',$message); });
        }
        $message=preg_replace('/https?:\/\/[^\s"<>]+/i', '[URL redacted]', $message);
        $message=preg_replace('/\b(Bearer|Basic)\s+[a-z0-9._~+\/=\-]+/i','$1 [redacted]',$message);
        $message=preg_replace('/\b([a-z0-9_-]*(?:password|passwd|secret|token|authorization|cookie|api[_-]?key|csrf)[a-z0-9_-]*)\s*[:=]\s*(?:"[^"]*"|\x27[^\x27]*\x27|[^\s,;]+)/i','$1=[redacted]',$message);
        $message=preg_replace('/SMTP-Fehler bei "[^"]*"/i','SMTP-Fehler bei [redacted]',$message);
        // Fatal error text can contain an argument-bearing textual stack: use structured traces only.
        $message=explode("\nStack trace:",$message,2)[0];
        return substr($message,0,4000);
    }
    public static function spool(array $report, string $directory): void
    {
        if (is_link($directory) || (!is_dir($directory) && !mkdir($directory,0700,true))) throw new \RuntimeException('Fehlerverzeichnis nicht verfügbar.');
        if (!is_file($directory.'/.htaccess')) file_put_contents($directory.'/.htaccess',"Require all denied\n",LOCK_EX);
        $fingerprint=hash('sha256',$report['type'].'|'.$report['file'].'|'.$report['line'].'|'.$report['path'].'|'.$report['message']);
        $file=$directory.'/'.$fingerprint.'.json';
        if (is_link($file) || is_link($file.'.lock')) throw new \RuntimeException('Ungültige Fehlerdatei.');
        $handle=fopen($file.'.lock','c');if (!$handle) throw new \RuntimeException('Fehlerdatei nicht verfügbar.');
        try {
            flock($handle,LOCK_EX);$old=is_file($file) ? json_decode((string)file_get_contents($file),true) : null;
            if (is_array($old) && $old['status']!=='sent') {
                $old['occurrences']=(int)$old['occurrences']+1;$old['last_reference']=$report['reference'];$old['last_seen']=$report['created_at'];$entry=$old;
            } else $entry=['status'=>'pending','occurrences'=>1,'attempts'=>0,'next_attempt'=>is_array($old) ? max(0,(int)($old['sent_at'] ?? 0)+600) : 0,'report'=>$report];
            self::writeEntry($file,$entry);
        } finally { flock($handle,LOCK_UN);fclose($handle); }
    }
    /** Caller must hold the stable sibling .lock file while replacing the JSON. */
    public static function writeEntry(string $file, array $entry): void
    {
        $temporary=$file.'.'.bin2hex(random_bytes(6)).'.tmp';
        try {
            $json=json_encode($entry,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_UNICODE);
            if (file_put_contents($temporary,$json,LOCK_EX)!==strlen($json)) throw new \RuntimeException('Fehlerbericht konnte nicht geschrieben werden.');
            chmod($temporary,0600);
            if (!rename($temporary,$file)) throw new \RuntimeException('Fehlerbericht konnte nicht gespeichert werden.');
        } finally { if (is_file($temporary)) unlink($temporary); }
    }
    private static function render(): void
    {
        if (PHP_SAPI==='cli') { fwrite(STDERR,'Interner Fehler. Referenz: '.self::$reference."\n");return; }
        while (ob_get_level()>0) @ob_end_clean();
        if (!headers_sent()) { http_response_code(500);header('Cache-Control: no-store'); }
        if (str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''),'application/json') || in_array(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''),PHP_URL_PATH),['/anfrage/uid-check','/request/uid-check'],true)) {
            if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error'=>'internal_server_error','reference'=>self::$reference]);return;
        }
        if (!headers_sent()) header('Content-Type: text/html; charset=utf-8');
        ob_start();
        if (function_exists('wenzel_render_static_500_page')) \wenzel_render_static_500_page();
        else echo '<!doctype html><html lang="de"><meta charset="utf-8"><title>Fehler 500</title><body><h1>Diese Seite konnte nicht geladen werden.</h1></body></html>';
        $html=(string)ob_get_clean();$reference='<p class="w-error-reference">Fehlerreferenz: <strong>'.htmlspecialchars(self::$reference,ENT_QUOTES,'UTF-8').'</strong></p>';
        if (str_contains($html, '<!-- WENZEL_ERROR_REFERENCE -->')) {
            echo str_replace('<!-- WENZEL_ERROR_REFERENCE -->', $reference, $html);
        } elseif (str_contains($html, '</main>')) {
            echo str_replace('</main>', $reference.'</main>', $html);
        } else {
            echo str_contains($html,'</body>') ? str_replace('</body>',$reference.'</body>',$html) : $html.$reference;
        }
    }
}
