<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/Core/Audit.php';

use App\Core\Audit;

$invokePrivate = static function (string $method, mixed ...$arguments): mixed {
    return (new ReflectionMethod(Audit::class, $method))->invoke(null, ...$arguments);
};
$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};

$insertSql = 'INSERT INTO offer_settings (setting_key, setting_value, setting_type) VALUES (:k,:v,:t)';
foreach ([
    'offer_mail_m365_client_secret',
    'offer_mail_m365_access_token',
    'offer_mail_m365_refresh_token',
    'integration_password',
    'partner_api_key',
    'service_credential',
] as $settingKey) {
    $cleartext = 'must-not-be-logged-'.$settingKey;
    $sanitized = $invokePrivate('sanitizeAuditParams', [':k'=>$settingKey, ':v'=>$cleartext, ':t'=>'text'], $insertSql);
    if (($sanitized[':v'] ?? null) !== '[geschützt]' || in_array($cleartext, $sanitized, true)) {
        $fail('sensitive offer setting was not redacted: '.$settingKey);
    }
}

$safe = $invokePrivate('sanitizeAuditParams', [':k'=>'offer_mail_from_name', ':v'=>'Wenzel Logistics'], $insertSql);
if (($safe[':v'] ?? null) !== 'Wenzel Logistics') {
    $fail('non-sensitive offer setting was over-redacted');
}

$update = $invokePrivate(
    'sanitizeAuditParams',
    [':v'=>'updated-secret', ':k'=>'offer_mail_m365_client_secret'],
    'UPDATE offer_settings SET setting_value=:v WHERE setting_key=:k'
);
if (($update[':v'] ?? null) !== '[geschützt]') {
    $fail('sensitive offer setting UPDATE was not redacted');
}

$snapshot = $invokePrivate('filterAuditRow', [
    'setting_key'=>'offer_mail_m365_refresh_token',
    'setting_value'=>'snapshot-token',
    'label'=>'Refresh Token',
], ['setting_key', 'setting_value', 'label'], true);
if (($snapshot['setting_value'] ?? null) !== '[geschützt]') {
    $fail('sensitive offer setting snapshot was not redacted');
}

foreach (['offer_mail_m365_client_secret', 'offer_mail_m365_access_token', 'offer_mail_m365_refresh_token'] as $key) {
    if (!Audit::isSensitiveOfferSettingKey($key)) {
        $fail('sensitivity matcher missed '.$key);
    }
}

fwrite(STDOUT, "offer_settings audit sensitivity tests passed\n");
