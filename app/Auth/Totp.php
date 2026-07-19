<?php
namespace App\Auth;

final class Totp
{
    public static function createSecret(string $label, string $issuer = 'Wenzel Kalkulation'): array
    {
        $secret = self::randomBase32(20);
        $uri = 'otpauth://totp/' . rawurlencode($issuer . ':' . $label)
            . '?secret=' . rawurlencode($secret)
            . '&issuer=' . rawurlencode($issuer)
            . '&algorithm=SHA1&digits=6&period=30';
        return ['secret' => $secret, 'uri' => $uri];
    }

    public static function verify(string $secret, string $code, ?string $keyMaterial = null): bool
    {
        $code = preg_replace('/\D+/', '', $code);
        if ($code === '' || strlen($code) !== 6) {
            return false;
        }
        $plainSecret = self::decryptSecret($secret, $keyMaterial);
        $timeSlice = (int)floor(time() / 30);
        for ($i = -1; $i <= 1; $i++) {
            if (hash_equals(self::codeForPlainSecret($plainSecret, $timeSlice + $i), $code)) {
                return true;
            }
        }
        return false;
    }

    public static function code(string $secret, ?int $timeSlice = null, ?string $keyMaterial = null): string
    {
        $timeSlice ??= (int)floor(time() / 30);
        return self::codeForPlainSecret(self::decryptSecret($secret, $keyMaterial), $timeSlice);
    }

    public static function encryptSecret(string $secret, ?string $keyMaterial = null): string
    {
        return TotpSecretCrypto::encrypt($secret, $keyMaterial);
    }

    public static function decryptSecret(string $secret, ?string $keyMaterial = null): string
    {
        return TotpSecretCrypto::decrypt($secret, $keyMaterial);
    }

    public static function isSecretEncrypted(string $secret): bool
    {
        return TotpSecretCrypto::isEncrypted($secret);
    }

    private static function codeForPlainSecret(string $secret, int $timeSlice): string
    {
        $secretKey = self::base32Decode($secret);
        $time = pack('N*', 0) . pack('N*', $timeSlice);
        $hash = hash_hmac('sha1', $time, $secretKey, true);
        $offset = ord(substr($hash, -1)) & 0x0F;
        $truncated = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;
        return str_pad((string)($truncated % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private static function randomBase32(int $bytes = 20): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $data = random_bytes($bytes);
        $bits = '';
        foreach (str_split($data) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            if (strlen($chunk) < 5) {
                $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            }
            $out .= $alphabet[bindec($chunk)];
        }
        return $out;
    }

    private static function base32Decode(string $base32): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $base32 = strtoupper(preg_replace('/[^A-Z2-7]/', '', $base32));
        $bits = '';
        foreach (str_split($base32) as $char) {
            $value = strpos($alphabet, $char);
            if ($value === false) continue;
            $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
        }
        $output = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $output .= chr(bindec($byte));
            }
        }
        return $output;
    }
}
