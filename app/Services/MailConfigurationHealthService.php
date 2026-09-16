<?php
namespace App\Services;
use PDO;
use Throwable;

final class MailConfigurationHealthService
{
    public static function storage(PDO $pdo): array {
    $result = [
        'offer_settings' => false,
        'offer_mail_log' => false,
        'offer_mail_log_nullable_offer_id' => false,
        'messages' => [],
    ];
    try {
        $result['offer_settings'] = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_settings');
        $result['offer_mail_log'] = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_mail_log');
        if ($result['offer_mail_log']) {
            $stmt = $pdo->query("SHOW COLUMNS FROM offer_mail_log LIKE 'offer_id'");
            $col = $stmt ? $stmt->fetch() : null;
            $result['offer_mail_log_nullable_offer_id'] = $col && strtoupper((string)($col['Null'] ?? '')) === 'YES';
        }
    } catch (Throwable $e) {
        $result['messages'][] = $e->getMessage();
    }
    if (!$result['offer_settings']) {
        $result['messages'][] = 'Tabelle offer_settings fehlt oder ist nicht erreichbar.';
    }
    if (!$result['offer_mail_log']) {
        $result['messages'][] = 'Tabelle offer_mail_log fehlt; Mailprotokollierung ist nicht aktiv.';
    }
    if ($result['offer_mail_log'] && !$result['offer_mail_log_nullable_offer_id']) {
        $result['messages'][] = 'offer_mail_log.offer_id ist noch NOT NULL; Testmails ohne Angebot können nicht protokolliert werden. Migration 052/053 ausführen.';
    }
    return $result;
}
    public static function data(PDO $pdo): array {
    $status = self::storage($pdo);
    $transport = \App\Services\SettingsReader::offer($pdo, 'offer_mail_transport', 'php_mail');
    $from = trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_from_email', ''));
    $smtpHost = trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_smtp_host', ''));
    $smtpPort = trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_smtp_port', '587'));
    $smtpEnc = trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_smtp_encryption', 'tls'));

    $problems = $status['messages'];
    if ($transport === 'smtp' && $smtpHost === '') {
        $problems[] = 'SMTP ist gewählt, aber kein SMTP-Host eingetragen.';
    }
    if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        $problems[] = 'Die technische Absenderadresse fehlt oder ist ungültig.';
    }

        return compact('problems','transport','smtpHost','smtpPort','smtpEnc');
    }
}
