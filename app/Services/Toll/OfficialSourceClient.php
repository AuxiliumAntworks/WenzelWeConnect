<?php
declare(strict_types=1);
namespace App\Services\Toll;

use RuntimeException;

/** Public GETs only; fixed source hosts, TLS, pinned public DNS, bounded bodies. */
final class OfficialSourceClient
{
    public const MAX_BYTES = 8388608;

    public static function validateUrl(string $url, array $allowedHosts): array
    {
        $p = parse_url($url);
        if (!is_array($p) || ($p['scheme'] ?? '') !== 'https' || isset($p['user']) || isset($p['pass'])
            || isset($p['fragment']) || (isset($p['port']) && $p['port'] !== 443)
            || !in_array(strtolower($p['host'] ?? ''), $allowedHosts, true)
            || preg_match('/[\x00-\x20\x7f]/', $url)) {
            throw new RuntimeException('Quelladresse ist nicht freigegeben.');
        }
        return $p;
    }

    public function fetch(string $url, array $allowedHosts): array
    {
        if (!function_exists('curl_init')) { throw new RuntimeException('PHP-cURL fehlt.'); }
        for ($redirect = 0; $redirect <= 3; $redirect++) {
            $parts = self::validateUrl($url, $allowedHosts);
            $host = strtolower($parts['host']);
            $ips = gethostbynamel($host) ?: [];
            if (!$ips) { throw new RuntimeException('DNS-Auflösung fehlgeschlagen: '.$host); }
            foreach ($ips as $ip) {
                if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
                    throw new RuntimeException('Nicht öffentliche Quelladresse.');
                }
            }
            $body = '';
            $headers = [];
            $tooLarge = false;
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_PROXY => '',
                CURLOPT_RESOLVE => [$host.':443:'.$ips[0]],
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_USERAGENT => 'Wenzel-WeConnect-TollImport/1.0',
                // Language comes from the fixed source URL. A German preference redirects Viapass NL to the DE homepage.
                CURLOPT_HTTPHEADER => ['Accept: text/html,application/pdf'],
                CURLOPT_ENCODING => '',
                CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body, &$tooLarge): int {
                    if (strlen($body) + strlen($chunk) > self::MAX_BYTES) { $tooLarge = true; return 0; }
                    $body .= $chunk;
                    return strlen($chunk);
                },
                CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headers): int {
                    if (str_starts_with($line, 'HTTP/')) { $headers = []; }
                    elseif (str_contains($line, ':')) {
                        [$name, $value] = explode(':', $line, 2);
                        $headers[strtolower(trim($name))] = trim($value);
                    }
                    return strlen($line);
                },
            ]);
            $ok = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($ok === false) { throw new RuntimeException($tooLarge ? 'Quelldatei überschreitet 8 MiB.' : 'Abruf fehlgeschlagen: '.$host); }
            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $url = self::resolve($url, $headers['location'] ?? '');
                continue;
            }
            if ($status !== 200 || $body === '') { throw new RuntimeException('Quelle antwortet mit HTTP '.$status.': '.$host); }
            return ['body'=>$body, 'url'=>$url, 'content_type'=>$headers['content-type'] ?? '', 'sha256'=>hash('sha256', $body)];
        }
        throw new RuntimeException('Zu viele Weiterleitungen.');
    }

    public static function resolve(string $base, string $target): string
    {
        if ($target === '') { throw new RuntimeException('Leeres Linkziel.'); }
        if (str_starts_with($target, 'https://')) { return $target; }
        if (str_starts_with($target, '//')) { return 'https:'.$target; }
        if (str_starts_with($target, '/') && !str_contains($target, '\\')) {
            return 'https://'.parse_url($base, PHP_URL_HOST).$target;
        }
        throw new RuntimeException('Nicht unterstütztes relatives Linkziel.');
    }
}
