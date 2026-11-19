<?php
declare(strict_types=1);
namespace App\Security;

/**
 * Schutz vor stillem Datenverlust durch abgeschnittene Formulare (Nutzerauftrag 13.11.2026, alle Mandanten).
 *
 * PHP verwirft bei mehr als `max_input_vars` Formularwerten alle weiteren Werte ohne Abbruch. Ein
 * Speichern würde dann einen unvollständigen Stand übernehmen (belegt am Intermodal-Baustein mit
 * 21 Relationen). Abgeschnittene Anfragen werden deshalb vor CSRF-Prüfung und Routing abgelehnt;
 * es wird nichts gespeichert. Die Browserprüfung (`input-limit-guard.js`) verhindert das Absenden
 * vorher, diese Prüfung deckt programmatische Sendewege und Seiten ohne Layout ab.
 */
final class InputLimitGuard
{
    public const STARTUP_MARKER='Input variables exceeded';

    public static function limit(): int
    {
        return max(0, (int)ini_get('max_input_vars'));
    }

    /**
     * Erkennt eine abgeschnittene Anfrage. Erkennungswege:
     * 1. Startwarnung von PHP (error_get_last), gilt für urlencoded und multipart.
     * 2. urlencoded: Anzahl der Wertepaare im Rohinhalt über der Grenze (unabhängig von späteren Warnungen).
     * 3. multipart: angenommene Werte inklusive Dateien erreichen die Grenze (konservativ, da der Rohinhalt
     *    dort nicht lesbar ist).
     *
     * @param resource|null $body Rohinhalt (nur urlencoded), wird blockweise gelesen
     */
    public static function truncated(array $server, array $post, array $files, int $limit, ?array $lastError, $body=null): bool
    {
        if ($limit<=0) { return false; }
        $method=strtoupper((string)($server['REQUEST_METHOD'] ?? 'GET'));
        if (in_array($method, ['GET','HEAD','OPTIONS'], true)) { return false; }
        $type=strtolower(trim(explode(';', (string)($server['CONTENT_TYPE'] ?? ''))[0]));
        if ($type!=='application/x-www-form-urlencoded' && $type!=='multipart/form-data') { return false; }
        if (is_array($lastError) && str_contains((string)($lastError['message'] ?? ''), self::STARTUP_MARKER)) { return true; }
        if ($type==='application/x-www-form-urlencoded') {
            return is_resource($body) && self::pairCount($body, $limit)>$limit;
        }
        return self::leafCount($post)+self::fileCount($files)>=$limit;
    }

    /** Zählt Wertepaare wie PHP (nicht leere Abschnitte zwischen „&“); bricht nach Überschreiten der Grenze ab. */
    public static function pairCount($body, int $limit): int
    {
        $count=0; $pending=false;
        while (!feof($body)) {
            $chunk=fread($body, 65536);
            if ($chunk===false || $chunk==='') { break; }
            foreach (explode('&', $chunk) as $i=>$part) {
                if ($i>0) { if ($pending) { $count++; } $pending=false; }
                if ($part!=='') { $pending=true; }
            }
            if ($count>$limit) { return $count; }
        }
        return $count+($pending ? 1 : 0);
    }

    private static function leafCount(array $values): int
    {
        $count=0;
        array_walk_recursive($values, static function () use (&$count): void { $count++; });
        return $count;
    }

    private static function fileCount(array $files): int
    {
        $count=0;
        foreach ($files as $file) {
            $names=is_array($file) ? ($file['name'] ?? null) : null;
            $count+=is_array($names) ? self::leafCount($names) : 1;
        }
        return $count;
    }

    public static function message(int $limit): string
    {
        return 'Das Formular enthält mehr als '.number_format($limit, 0, ',', '.').' Felder und wurde vom Server nur unvollständig empfangen. '
            .'Es wurde nichts gespeichert. Bitte im Browser zurückgehen, die Eingaben prüfen und die Inhalte auf mehrere Speichervorgänge verteilen '
            .'oder die Systembetreuung informieren.';
    }

    public static function verifyRequest(): void
    {
        $limit=self::limit();
        $type=strtolower(trim(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
        $body=null;
        if ($type==='application/x-www-form-urlencoded' && ($_SERVER['REQUEST_METHOD'] ?? 'GET')!=='GET') {
            $body=@fopen('php://input', 'rb') ?: null;
        }
        try {
            $truncated=self::truncated($_SERVER, $_POST, $_FILES, $limit, error_get_last(), $body);
        } finally {
            if (is_resource($body)) { fclose($body); }
        }
        if (!$truncated) { return; }
        // Sicherheits-/Betriebsprotokoll ohne Formularinhalte (NIS2: nachvollziehbare Ablehnung).
        $path=(string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
        error_log('WeConnect InputLimitGuard: abgeschnittene Formularanfrage abgelehnt (max_input_vars='.$limit.', Pfad='.$path.', Benutzer='.(int)($_SESSION['user_id'] ?? 0).')');
        http_response_code(413);
        header('Content-Type: text/plain; charset=utf-8');
        exit(self::message($limit));
    }
}
