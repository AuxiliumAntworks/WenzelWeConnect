<?php
declare(strict_types=1);

namespace App\Services;

final class VatHttpClient
{
    public static function request(string $method, string $url, array $headers = [], string $body = '', int $timeout = 20): array {
        $response = false;
        $httpCode = 0;
        $error = '';
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if (!$ch) {
                return ['ok'=>false, 'http_code'=>0, 'body'=>'', 'error'=>'HTTP-Client konnte nicht gestartet werden.'];
            }
            $options = [
                CURLOPT_CUSTOMREQUEST => strtoupper($method),
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => max(10, $timeout),
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ];
            if ($body !== '') { $options[CURLOPT_POSTFIELDS] = $body; }
            curl_setopt_array($ch, $options);
            $response = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($response === false) { $error = (string)curl_error($ch); }
        } else {
            $context = stream_context_create([
                'http' => [
                    'method' => strtoupper($method),
                    'header' => implode("\r\n", $headers),
                    'content' => $body,
                    'timeout' => max(10, $timeout),
                    'ignore_errors' => true,
                ],
            ]);
            $response = @file_get_contents($url, false, $context);
            foreach (wenzel_last_response_headers() as $line) {
                if (preg_match('/HTTP\/\S+\s+(\d+)/', (string)$line, $m)) { $httpCode = (int)$m[1]; break; }
            }
            if ($response === false) { $error = 'Keine Antwort vom HMRC-Service erhalten.'; }
        }
        return [
            'ok' => $response !== false,
            'http_code' => $httpCode,
            'body' => $response !== false ? (string)$response : '',
            'error' => $error,
        ];
    }
}
