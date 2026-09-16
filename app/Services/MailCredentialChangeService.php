<?php
namespace App\Services;
use PDO;

final class MailCredentialChangeService
{
    public static function changed(PDO $pdo, array $input): bool {
    if (trim((string)($input['offer_mail_m365_client_secret'] ?? '')) !== ''
        || trim((string)($input['offer_mail_smtp_password'] ?? '')) !== '') {
        return true;
    }
    foreach ([
        'offer_mail_smtp_host', 'offer_mail_smtp_port', 'offer_mail_smtp_encryption',
        'offer_mail_smtp_username', 'offer_mail_smtp_helo', 'offer_mail_smtp_timeout',
    ] as $key) {
        if (array_key_exists($key, $input)
            && trim((string)$input[$key]) !== trim(\App\Services\SettingsReader::offer($pdo, $key, ''))) {
            return true;
        }
    }
    return false;
}
}
