<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use Throwable;

final class GraphClient
{
    private static ?GraphHttpTransport $transport = null;
    private static ?float $deadline = null;

    public static function deadline(): ?float { return self::$deadline; }
    public static function setDeadline(?float $deadline): void { self::$deadline = $deadline; }

    /** Scope an alternative HTTP adapter to one operation; restore it even after errors. */
    public static function usingTransport(GraphHttpTransport $transport, callable $operation): mixed
    {
        $previous = self::$transport;
        self::$transport = $transport;
        try { return $operation(); }
        finally { self::$transport = $previous; }
    }

    private static function transport(): GraphHttpTransport
    {
        return self::$transport ??= new CurlGraphHttpTransport();
    }

    public static function request(string $method, string $url, string $accessToken, ?array $payload = null): array
    {
        $timeout = 30;
        $deadline = self::$deadline;
        if (is_numeric($deadline)) {
            $remaining = (float)$deadline - microtime(true);
            if ($remaining <= 0) { throw new RuntimeException('Zeitbudget des Kalender-Cronlaufs ausgeschöpft; Fortsetzung beim nächsten Lauf.'); }
            $timeout = max(1, min(30, (int)ceil($remaining)));
        }
        $headers = ['Authorization: Bearer '.$accessToken, 'Accept: application/json'];
        if (strpos($url, '/events') !== false || strpos($url, '/calendar') !== false || strpos($url, '/calendars') !== false) {
            $headers[] = 'Prefer: outlook.timezone="'.\App\Services\LeadCalendarDateService::graphTimezone().'"';
        }
        if ($payload !== null) { $headers[] = 'Content-Type: application/json'; }
        $body = $payload === null ? null : json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $response = self::transport()->request($method, $url, $headers, $body, $timeout);
        if (strtoupper($method) === 'GET') {
            $retryDeadline = min(self::$deadline ?? INF, microtime(true)+GraphReadRetryService::BUDGET_SECONDS);
            $response = GraphReadRetryService::recover($response,
                static fn(int $retryTimeout): array => self::transport()->request('GET',$url,$headers,$body,$retryTimeout), $retryDeadline);
        }
        return self::json($response);
    }

    public static function multiGet(array $urls, string $accessToken): array
    {
        if (!$urls) { return []; }
        $out = [];
        $headers = ['Authorization: Bearer '.$accessToken, 'Accept: application/json'];
        // Reserve capacity for overlapping mailbox/calendar requests. Keep result keys intact.
        $retryDeadline = min(self::$deadline ?? INF,microtime(true)+GraphReadRetryService::BUDGET_SECONDS);
        $throttledError = null;
        foreach (array_chunk($urls,2,true) as $chunk) {
            if ($throttledError !== null) {
                foreach ($chunk as $key=>$url) $out[$key]=['ok'=>false,'error'=>$throttledError];
                continue;
            }
            if (self::$deadline !== null && microtime(true)>=self::$deadline) {
                foreach ($chunk as $key=>$url) $out[$key]=['ok'=>false,'error'=>'Zeitbudget für Microsoft Graph ausgeschöpft.'];
                continue;
            }
            $responses = self::transport()->multiGet($chunk,$headers);
            foreach ($chunk as $key=>$url) {
                $response = $responses[$key] ?? ['ok'=>false,'error'=>'Microsoft Graph hat keine Antwort geliefert.'];
                if (!$response['ok']) { $out[$key] = $response; continue; }
                try {
                    $recovered = $response['response'];
                    if ($throttledError === null) $recovered = GraphReadRetryService::recover($recovered,
                        static fn(int $timeout): array => self::transport()->request('GET',$url,$headers,null,$timeout), $retryDeadline);
                    $out[$key] = ['ok'=>true, 'data'=>self::json($recovered)];
                } catch (Throwable $error) {
                    $out[$key] = ['ok'=>false, 'error'=>$error->getMessage()];
                    if (($recovered['status'] ?? 0) === 429) $throttledError = $error->getMessage();
                }
            }
        }
        return $out;
    }

    public static function raw(string $url, string $accessToken, string $accept = 'application/octet-stream'): string
    {
        $response = self::transport()->request('GET', $url, ['Authorization: Bearer '.$accessToken, 'Accept: '.$accept], null, 60, 60);
        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new RuntimeException('Microsoft Graph MIME-Export fehlgeschlagen (HTTP '.$response['status'].').');
        }
        if ($response['body'] === '') { throw new RuntimeException('Microsoft Graph hat eine leere MIME-Datei geliefert.'); }
        return $response['body'];
    }

    public static function binary(string $url, string $accessToken): array
    {
        $response = self::transport()->request('GET', $url, ['Authorization: Bearer '.$accessToken, 'Accept: image/*'], null, 30, 30);
        if ($response['status'] < 200 || $response['status'] >= 300) {
            $json = json_decode($response['body'], true);
            $message = is_array($json) ? (string)($json['error']['message'] ?? $json['error_description'] ?? 'Microsoft Graph Fehler') : 'Microsoft Graph Fehler';
            throw new RuntimeException($message, $response['status']);
        }
        $response['content_type'] = $response['content_type'] ?: 'image/jpeg';
        return $response;
    }

    public static function postForm(string $url, array $data): array
    {
        $response = self::transport()->request('POST', $url, ['Content-Type: application/x-www-form-urlencoded'], http_build_query($data), 30, 30);
        $json = json_decode($response['body'], true);
        if (!is_array($json)) { throw new RuntimeException('OAuth-Antwort ist kein gültiges JSON: '.mb_substr($response['body'], 0, 500)); }
        if ($response['status'] < 200 || $response['status'] >= 300) {
            $message = (string)($json['error_description'] ?? $json['error']['message'] ?? $json['error'] ?? 'Microsoft OAuth Fehler');
            throw new RuntimeException('Microsoft OAuth Fehler: '.$message);
        }
        return $json;
    }

    private static function json(array $response): array
    {
        $json = json_decode($response['body'], true);
        if ((int)$response['status'] === 429) {
            throw new RuntimeException('Microsoft 365 begrenzt derzeit die Abrufe. Bitte nach kurzer Wartezeit erneut versuchen.',429);
        }
        if ($response['status'] < 200 || $response['status'] >= 300) {
            $message = is_array($json) ? (string)($json['error']['message'] ?? $json['error_description'] ?? $response['body']) : $response['body'];
            throw new RuntimeException('Microsoft Graph Fehler: '.$message);
        }
        return is_array($json) ? $json : [];
    }
}
