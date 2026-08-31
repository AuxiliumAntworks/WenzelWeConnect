<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/bootstrap.php';

use App\Auth\Totp;

$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};

$plain = 'JBSWY3DPEHPK3PXP';
$key = str_repeat('local-test-key-', 3);
$encrypted = Totp::encryptSecret($plain, $key);
if ($encrypted === $plain || !Totp::isSecretEncrypted($encrypted)) {
    $fail('new TOTP secrets must be stored as a versioned ciphertext');
}
if (!hash_equals($plain, Totp::decryptSecret($encrypted, $key))) {
    $fail('encrypted TOTP secret must decrypt without data loss');
}

$timeSlice = 1888888;
if (!hash_equals(Totp::code($plain, $timeSlice, $key), Totp::code($encrypted, $timeSlice, $key))) {
    $fail('TOTP codes must remain unchanged after encryption');
}
$currentCode = Totp::code($encrypted, null, $key);
if (!Totp::verify($encrypted, $currentCode, $key)) {
    $fail('login verification must accept an encrypted TOTP secret');
}
if (!hash_equals($plain, Totp::decryptSecret($plain, $key))) {
    $fail('legacy plaintext must remain readable during the staged migration');
}

$tamperOffset = 10;
$tampered = substr($encrypted, 0, $tamperOffset)
    .($encrypted[$tamperOffset] === 'A' ? 'B' : 'A')
    .substr($encrypted, $tamperOffset + 1);
try {
    Totp::decryptSecret($tampered, $key);
    $fail('tampered ciphertext must never be accepted');
} catch (RuntimeException) {
    // Erwartet: GCM-Authentifizierung schlägt fehl.
}

$userSource = file_get_contents(dirname(__DIR__).'/app/Services/RouteHandlers/users-edit.php');
$loginSource = file_get_contents(dirname(__DIR__).'/public/admin/2fa/index.php');
$seedSource = file_get_contents(dirname(__DIR__).'/_database/seeds/002_create_admin_example.php');
if (!is_string($userSource) || !str_contains($userSource, "Totp::encryptSecret((string)\$totpSetup['secret'])")) {
    $fail('newly generated admin TOTP secrets must be encrypted before persistence');
}
if (!is_string($loginSource) || !str_contains($loginSource, 'Totp::verify($secret, $code)')) {
    $fail('the physical 2FA login route must use the decrypting TOTP verifier');
}
if (!is_string($seedSource) || !str_contains($seedSource, "Totp::encryptSecret((string)\$totp['secret'])")) {
    $fail('the admin seed must encrypt newly generated TOTP secrets before persistence');
}

fwrite(STDOUT, "TOTP secret encryption tests passed\n");
