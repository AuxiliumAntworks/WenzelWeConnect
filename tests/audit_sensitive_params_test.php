<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/Core/Audit.php';

use App\Core\Audit;

$invokePrivate = static function (string $method, mixed ...$arguments): mixed {
    $reflection = new ReflectionMethod(Audit::class, $method);
    return $reflection->invoke(null, ...$arguments);
};
$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};

$hash = '$2y$12$ThisMustNeverAppearInAnAuditLog';
$updateSql = 'UPDATE users SET password_hash=:hash, updated_by=:updated_by WHERE id=:lead_id';
$sanitized = $invokePrivate('sanitizeAuditParams', [
    ':hash' => $hash,
    ':updated_by' => 7,
    ':lead_id' => 42,
], $updateSql);
if (($sanitized[':hash'] ?? null) !== '[geschützt]' || in_array($hash, $sanitized, true)) {
    $fail('password hash parameter was not redacted');
}
if (($sanitized[':updated_by'] ?? null) !== '[geschützt]') {
    $fail('technical actor column should be redacted from fallback parameters');
}
if (($sanitized[':lead_id'] ?? null) !== 42) {
    $fail('record identifier should remain available for diagnostics');
}

$neutralPlaceholder = $invokePrivate(
    'sanitizeAuditParams',
    [':value' => $hash, ':id' => 5],
    'UPDATE users SET password_hash=:value WHERE id=:id'
);
if (($neutralPlaceholder[':value'] ?? null) !== '[geschützt]') {
    $fail('column-aware sanitizer did not redact a neutral password placeholder');
}

$insertParams = $invokePrivate(
    'sanitizeAuditParams',
    [':email' => 'safe@example.test', ':credential' => 'secret-value'],
    'INSERT INTO users (email, password_hash) VALUES (:email, :credential)'
);
if (($insertParams[':email'] ?? null) !== 'safe@example.test' || ($insertParams[':credential'] ?? null) !== '[geschützt]') {
    $fail('INSERT parameter-to-column mapping is incorrect');
}

$recordId = $invokePrivate(
    'extractRecordId',
    'UPDATE leads SET subject=:subject, updated_by=:updated_by WHERE id=:lead_id',
    [':subject'=>'Test', ':updated_by'=>7, ':lead_id'=>123]
);
if ($recordId !== '123') {
    $fail('lead_id was not recognized as the record id from the WHERE clause');
}

$genericRecordId = $invokePrivate('extractRecordId', 'DELETE FROM widgets WHERE external_ref=:external_ref', [':widget_id'=>'W-9']);
if ($genericRecordId !== 'W-9') {
    $fail('generic *_id parameter was not recognized');
}

$safeSnapshot = $invokePrivate('filterAuditRow', [
    'id' => 123,
    'email' => 'safe@example.test',
    'password_hash' => $hash,
    'api_token' => 'secret-token',
    'updated_at' => '2026-07-18 12:00:00',
], ['id', 'email', 'password_hash', 'api_token', 'updated_at'], true);
if ($safeSnapshot !== ['email' => 'safe@example.test']) {
    $fail('audit snapshot contains sensitive or technical fields');
}

$auditSource = file_get_contents(dirname(__DIR__).'/app/Core/Audit.php');
if ($auditSource === false
    || !str_contains($auditSource, 'self::insertChangeLog($pdo, $entityType, (string)$recordId, $before, $after')) {
    $fail('UPDATE logs must persist the filtered snapshots used by restore');
}

fwrite(STDOUT, "audit sensitive parameter tests passed\n");
