<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use App\Services\OfferSettingStore;

final class DashboardGreetingAiService
{
    public static function extractJsonArray(string $content): array {
        $content = trim($content);
        $decoded = json_decode($content, true);
        if (is_array($decoded) && array_is_list($decoded)) { return $decoded; }
        if (is_array($decoded) && isset($decoded['quotes']) && is_array($decoded['quotes'])) { return $decoded['quotes']; }
        if (preg_match('/\[[\s\S]*\]/u', $content, $m)) {
            $decoded = json_decode($m[0], true);
            if (is_array($decoded)) { return $decoded; }
        }
        throw new RuntimeException('Die KI-Antwort konnte nicht als JSON-Liste gelesen werden.');
    }

    public static function generate(?int $actorId, PDO $pdo, int $count, string $tone, ?AiRequestLogService $requestLog = null): int {
        if (!\App\Services\DashboardGreetingSchemaService::schemaReady($pdo)) { throw new RuntimeException('Die Tabelle dashboard_greeting_quotes fehlt. Bitte Migration 194 ausführen.'); }
        if (!function_exists('curl_init')) { throw new RuntimeException('PHP-cURL ist für die KI-Befüllung erforderlich.'); }
        $endpoint = trim((string)OfferSettingStore::get($pdo, 'dashboard_greeting_ai_endpoint', ''));
        $model = trim((string)OfferSettingStore::get($pdo, 'dashboard_greeting_ai_model', ''));
        $apiKey = trim(\App\Services\DashboardGreetingCipher::decrypt($pdo, (string)OfferSettingStore::get($pdo, 'dashboard_greeting_ai_api_key_encrypted', OfferSettingStore::get($pdo, 'dashboard_greeting_ai_api_key', ''))));
        if ($endpoint === '' || $model === '' || $apiKey === '') {
            throw new RuntimeException('Bitte KI-Endpunkt, Modell und API-Key speichern.');
        }
        $count = max(3, min(40, $count));
        $tone = trim($tone) !== '' ? trim($tone) : 'charmant, professionell, kurz, logistiknah';
        $payload = [
            'model' => $model,
            'temperature' => 0.85,
            'messages' => [
                ['role'=>'system', 'content'=>'Du erzeugst kurze deutsche Begrüßungssprüche für WENZEL WeConnect, ein internes Logistiksystem. Schreibe professionell, charmant, motivierend, ohne Emojis, ohne Pathos. Gib ausschließlich JSON zurück.'],
                ['role'=>'user', 'content'=>'Erzeuge '.$count.' verschiedene Sprüche. Ton: '.$tone.'. Jeder Eintrag braucht quote_text, time_scope, weekday_scope, month_scope, season_scope und category. Erlaubt: time_scope all|morning|midday|afternoon|evening; weekday_scope all|1|2|3|4|5|6|7 (Montag=1); month_scope all|1 bis 12; season_scope all|spring|summer|autumn|winter. Nutze spezielle Trigger nur, wenn der Text wirklich dazu passt. JSON-Format: [{"quote_text":"...","time_scope":"all","weekday_scope":"all","month_scope":"all","season_scope":"all","category":"Alltag"}].'],
            ],
        ];
        return ($requestLog ?? new AiRequestLogService())->run('dashboard_greetings', $model, static function (AiRequestLogContext $attempt) use ($endpoint, $payload, $apiKey, $actorId, $pdo): int {
            $ch = curl_init($endpoint);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer '.$apiKey],
                CURLOPT_TIMEOUT => 60,
            ]);
            $raw = curl_exec($ch);
            $err = curl_error($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $attempt->httpStatus = $status;
            if ($raw === false || $status < 200 || $status >= 300) {
                throw new RuntimeException('KI-Anfrage fehlgeschlagen: HTTP '.$status.($err !== '' ? ' · '.$err : ''));
            }
            $response = json_decode((string)$raw, true);
            $attempt->response(is_array($response) ? $response : []);
            $content = (string)($response['choices'][0]['message']['content'] ?? '');
            if ($content === '') { throw new RuntimeException('Die KI hat keinen lesbaren Inhalt geliefert.'); }
            $items = \App\Services\DashboardGreetingAiService::extractJsonArray($content);
            $allowed = array_keys(\App\Services\DashboardGreetingTimeService::scopes($pdo));
            $inserted = 0;
            foreach ($items as $item) {
                if (!is_array($item)) { continue; }
                $text = trim((string)($item['quote_text'] ?? $item['text'] ?? ''));
                if ($text === '') { continue; }
                $scope = trim((string)($item['time_scope'] ?? 'all'));
                if (!in_array($scope, $allowed, true)) { $scope = 'all'; }
                $category = trim((string)($item['category'] ?? 'KI'));
                $weekdayScope = trim((string)($item['weekday_scope'] ?? 'all'));
                $monthScope = trim((string)($item['month_scope'] ?? 'all'));
                $seasonScope = trim((string)($item['season_scope'] ?? 'all'));
                \App\Services\DashboardGreetingService::saveQuote($actorId, $pdo, 0, $text, $scope, $weekdayScope, $monthScope, $seasonScope, $category !== '' ? $category : 'KI', true);
                $inserted++;
            }
            if ($inserted === 0) { throw new RuntimeException('Die KI-Antwort enthielt keine verwendbaren Sprüche.'); }
            return $inserted;
        }, $actorId);
    }
}
