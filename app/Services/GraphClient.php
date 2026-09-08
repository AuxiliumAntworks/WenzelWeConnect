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
        $response = self::transport()->request($method, $url, $headers,
            $payload === null ? null : json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $timeout);
        return self::json($response);
    }

    public static function multiGet(array $urls, string $accessToken): array
    {
        if (!$urls) { return []; }
        $responses = self::transport()->multiGet($urls, ['Authorization: Bearer '.$accessToken, 'Accept: application/json']);
        $out = [];
        foreach ($responses as $key => $response) {
            if (!$response['ok']) { $out[$key] = $response; continue; }
            try { $out[$key] = ['ok'=>true, 'data'=>self::json($response['response'])]; }
            catch (Throwable $error) { $out[$key] = ['ok'=>false, 'error'=>$error->getMessage()]; }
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
        if ($response['status'] < 200 || $response['status'] >= 300) {
            $message = is_array($json) ? (string)($json['error']['message'] ?? $json['error_description'] ?? $response['body']) : $response['body'];
            throw new RuntimeException('Microsoft Graph Fehler: '.$message);
        }
        return is_array($json) ? $json : [];
    }
}
