<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use Throwable;

final class CurlGraphHttpTransport implements GraphHttpTransport
{
    private mixed $handle = null;

    public function request(string $method, string $url, array $headers, ?string $body, int $timeout, int $connectTimeout = 8): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP-cURL ist für Microsoft Graph erforderlich.');
        }
        if ($this->handle === null) { $this->handle = curl_init(); }
        else { curl_reset($this->handle); }
        if ($this->handle === false) {
            $this->handle = null;
            throw new RuntimeException('Microsoft Graph konnte keine HTTP-Verbindung initialisieren.');
        }
        $responseHeaders = [];
        // Graph actions such as createReply and send require framing even without a payload.
        if ($body === null && strtoupper($method) === 'POST') {
            $headers[] = 'Content-Length: 0';
        }
        curl_setopt_array($this->handle, [
            CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADERFUNCTION => static function ($handle,string $line) use (&$responseHeaders): int { return self::captureHeader($responseHeaders,$line); },
            CURLOPT_CUSTOMREQUEST => strtoupper($method), CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => min($connectTimeout, $timeout), CURLOPT_TIMEOUT => $timeout,
        ]);
        if ($body !== null) { curl_setopt($this->handle, CURLOPT_POSTFIELDS, $body); }
        $result = curl_exec($this->handle);
        if ($result === false) { throw new RuntimeException('Graph-HTTP-Fehler: '.curl_error($this->handle)); }
        return self::response($this->handle, (string)$result, $responseHeaders);
    }

    public function multiGet(array $urls, array $headers): array
    {
        if (!$urls) { return []; }
        $multi = function_exists('curl_multi_init') ? curl_multi_init() : false;
        if ($multi === false) {
            $out = [];
            foreach ($urls as $key => $url) {
                try { $out[$key] = ['ok'=>true, 'response'=>$this->request('GET', $url, $headers, null, 30)]; }
                catch (Throwable $error) { $out[$key] = ['ok'=>false, 'error'=>$error->getMessage()]; }
            }
            return $out;
        }
        $handles = [];
        $responseHeaders = [];
        try {
            foreach ($urls as $key => $url) {
                $handle = curl_init($url);
                if ($handle === false) { $handles[$key] = null; continue; }
                $responseHeaders[$key] = [];
                curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HTTPGET=>true,
                    CURLOPT_HEADERFUNCTION=>static function ($handle,string $line) use (&$responseHeaders,$key): int { return self::captureHeader($responseHeaders[$key],$line); },
                    CURLOPT_CONNECTTIMEOUT=>8, CURLOPT_TIMEOUT=>30, CURLOPT_HTTPHEADER=>$headers]);
                curl_multi_add_handle($multi, $handle);
                $handles[$key] = $handle;
            }
            do {
                $status = curl_multi_exec($multi, $running);
                if ($running && curl_multi_select($multi, 1.0) === -1) { usleep(1000); }
            } while ($running > 0 && $status === CURLM_OK);
            $out = [];
            foreach ($handles as $key => $handle) {
                if ($handle === null) {
                    $out[$key] = ['ok'=>false, 'error'=>'Microsoft Graph konnte keine parallele HTTP-Verbindung initialisieren.'];
                    continue;
                }
                $body = curl_multi_getcontent($handle);
                $out[$key] = curl_errno($handle) !== 0 || $body === false || $body === null
                    ? ['ok'=>false, 'error'=>'Graph-HTTP-Fehler: '.curl_error($handle)]
                    : ['ok'=>true, 'response'=>self::response($handle, (string)$body, $responseHeaders[$key])];
            }
            return $out;
        } finally {
            foreach ($handles as $handle) {
                if ($handle !== null) { curl_multi_remove_handle($multi, $handle); }
            }
            curl_multi_close($multi);
        }
    }

    /** Capture only retry metadata, never cookies or authentication headers. */
    private static function captureHeader(array &$headers, string $line): int
    {
        if (str_starts_with($line,'HTTP/')) $headers = [];
        if (stripos($line,'Retry-After:') === 0) $headers['retry-after'] = trim(substr($line,12));
        return strlen($line);
    }

    private static function response(mixed $handle, string $body, array $headers = []): array
    {
        return ['headers'=>$headers, 'body'=>$body, 'status'=>(int)curl_getinfo($handle, CURLINFO_HTTP_CODE),
            'content_type'=>(string)(curl_getinfo($handle, CURLINFO_CONTENT_TYPE) ?: '')];
    }
}
