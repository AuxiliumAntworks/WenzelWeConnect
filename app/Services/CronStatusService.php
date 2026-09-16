<?php
namespace App\Services;
use PDO;
use Throwable;
use App\Core\Env;
use App\Core\Database;
use App\Admin\Layout;

final class CronStatusService
{
    public static function record(PDO $pdo, string $name, array $payload): void {
    $name = preg_replace('/[^a-z0-9_\\-]/i', '_', trim($name));
    if ($name === '') { return; }
    $payload = ['recorded_at'=>date('Y-m-d H:i:s'), 'build'=>defined('WENZEL_BUILD_ID') ? WENZEL_BUILD_ID : null] + $payload;
    try {
        \App\Services\OfferSettingStore::save($pdo,
            'cron_status_'.$name,
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            'json',
            'Cronstatus '.$name,
            'Letzter bekannter Aufruf und Ergebnis des Cronjobs.'
        );
    } catch (Throwable) {}
}

    public static function read(?PDO $pdo, string $name): array {
    $raw = trim((string)\App\Services\SettingsReader::offer($pdo, 'cron_status_'.$name, ''));
    if ($raw === '') { return []; }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

    public static function line(array $cron): string {
    if (!$cron) { return 'Cron: noch kein Aufruf registriert.'; }
    $recordedAt = trim((string)($cron['recorded_at'] ?? ''));
    $status = trim((string)($cron['status'] ?? ''));
    $message = trim((string)($cron['message'] ?? ''));
    $reason = trim((string)($cron['reason'] ?? ''));
    $parts = ['Cron'];
    if ($recordedAt !== '') { $parts[] = 'letzter Aufruf '.$recordedAt; }
    if ($status !== '') { $parts[] = $status; }
    if (!empty($cron['skipped']) && $reason !== '') { $parts[] = 'übersprungen: '.$reason; }
    if ($message !== '') { $parts[] = $message; }
    if (!empty($cron['error'])) { $parts[] = 'Fehler: '.trim((string)$cron['error']); }
    return implode(' · ', $parts);
}

}
