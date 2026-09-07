<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;

final class SignatureAdWritebackService
{
    public static function attributes(): array {
        return [
            'jobTitle' => ['type' => 'string', 'roles' => ['User.ReadWrite.All','User.ReadUpdate.All','Directory.ReadWrite.All']],
            'businessPhones' => ['type' => 'string_array', 'roles' => ['User-Phone.ReadWrite.All','Directory.ReadWrite.All']],
            'mobilePhone' => ['type' => 'string', 'roles' => ['User-Phone.ReadWrite.All','Directory.ReadWrite.All']],
            'officeLocation' => ['type' => 'string', 'roles' => ['User.ReadWrite.All','User.ReadUpdate.All','Directory.ReadWrite.All']],
        ];
    }

    public static function payload(string $attribute, string $value): array {
        $attributes = \App\Services\SignatureAdWritebackService::attributes();
        if (!isset($attributes[$attribute])) {
            throw new RuntimeException('Das AD-Attribut '.$attribute.' ist fuer den Signatur-Writeback nicht freigegeben.');
        }
        $value = trim($value);
        if (($attributes[$attribute]['type'] ?? 'string') === 'string_array') {
            return [$attribute => $value !== '' ? [$value] : []];
        }
        return [$attribute => $value];
    }

    public static function systemAccessToken(PDO $pdo, bool $forceRefresh = false): string {
        $token = (string)OfferSettingStore::get($pdo, 'signature_graph_system_access_token', '');
        $expires = (int)OfferSettingStore::get($pdo, 'signature_graph_system_token_expires_at', '0');
        if (!$forceRefresh && $token !== '' && $expires > time() + 60) { return $token; }
        $clientId = \App\Services\M365UserOAuthConfig::clientId();
        $clientSecret = \App\Services\M365UserOAuthConfig::clientSecret();
        $tenant = trim(rawurldecode(\App\Services\M365UserOAuthConfig::tenant()));
        if ($clientId === '' || $clientSecret === '') {
            throw new RuntimeException('Microsoft Client ID oder Client Secret fehlt.');
        }
        if ($tenant === '' || strcasecmp($tenant, 'common') === 0 || strcasecmp($tenant, 'organizations') === 0) {
            throw new RuntimeException('Fuer Client-Credentials muss eine konkrete Microsoft Tenant-ID konfiguriert sein.');
        }
        $response = \App\Services\GraphClient::postForm('https://login.microsoftonline.com/'.rawurlencode($tenant).'/oauth2/v2.0/token', [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'grant_type' => 'client_credentials',
            'scope' => 'https://graph.microsoft.com/.default',
        ]);
        $access = (string)($response['access_token'] ?? '');
        if ($access === '') { throw new RuntimeException('Microsoft hat kein System-Access-Token geliefert.'); }
        \App\Services\OfferSettingStore::save($pdo, 'signature_graph_system_access_token', $access, 'text', 'Signatur Graph System Token', 'Kurzlebiges Application-Access-Token fuer Signatur-Writeback.');
        \App\Services\OfferSettingStore::save($pdo, 'signature_graph_system_token_expires_at', (string)(time() + (int)($response['expires_in'] ?? 3600) - 120), 'number', 'Signatur Graph System Token Ablauf', 'Unix timestamp.');
        return $access;
    }

    public static function roles(string $accessToken): array {
        $claims = \App\Services\M365TokenCipher::claims($accessToken);
        $roles = $claims['roles'] ?? [];
        if (!is_array($roles)) { return []; }
        return array_values(array_filter(array_map('strval', $roles), static fn(string $role): bool => $role !== ''));
    }

    public static function hasRole(array $roles, array $allowed): bool {
        $lookup = array_fill_keys(array_map(static fn(string $role): string => mb_strtolower($role, 'UTF-8'), $roles), true);
        foreach ($allowed as $role) {
            if (isset($lookup[mb_strtolower((string)$role, 'UTF-8')])) { return true; }
        }
        return false;
    }

    public static function userIdentifier(PDO $pdo, int $userId): string {
        $connection = \App\Services\M365ProfileService::connection($pdo, $userId);
        if ($connection) {
            $microsoftId = trim((string)($connection['microsoft_user_id'] ?? ''));
            if ($microsoftId !== '' && !str_starts_with($microsoftId, 'legacy:') && !str_starts_with($microsoftId, 'email:')) {
                return $microsoftId;
            }
            $mail = mb_strtolower(trim((string)($connection['microsoft_email'] ?? '')), 'UTF-8');
            if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL)) { return $mail; }
        }
        $cols = DatabaseSchema::columns($pdo, 'users');
        if (isset($cols['email'])) {
            $stmt = $pdo->prepare('SELECT email FROM users WHERE id=:id LIMIT 1');
            $stmt->execute([':id' => $userId]);
            $mail = mb_strtolower(trim((string)($stmt->fetchColumn() ?: '')), 'UTF-8');
            if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL)) { return $mail; }
        }
        throw new RuntimeException('Fuer diesen Benutzer wurde keine Microsoft-ID oder E-Mail-Adresse gefunden.');
    }

    public static function write(PDO $pdo, int $userId, string $fieldKey, string $value, array $rule): array {
        \App\Services\UserSignatureSchemaService::ensure($pdo);
        if ($userId < 1) { throw new RuntimeException('Ungueltiger Benutzer fuer AD-Writeback.'); }
        if (empty($rule['writeback'])) { throw new RuntimeException('AD-Writeback ist fuer dieses Feld nicht aktiviert.'); }
        $attribute = trim((string)($rule['ad_attribute'] ?? ''));
        if ($attribute === '') { throw new RuntimeException('Fuer dieses Feld ist kein AD-Attribut hinterlegt.'); }
        $payload = \App\Services\SignatureAdWritebackService::payload($attribute, $value);
        $access = \App\Services\SignatureAdWritebackService::systemAccessToken($pdo);
        $roles = \App\Services\SignatureAdWritebackService::roles($access);
        $attributeInfo = \App\Services\SignatureAdWritebackService::attributes()[$attribute] ?? [];
        $requiredRoles = is_array($attributeInfo['roles'] ?? null) ? $attributeInfo['roles'] : [];
        if ($roles && $requiredRoles && !\App\Services\SignatureAdWritebackService::hasRole($roles, $requiredRoles)) {
            $access = \App\Services\SignatureAdWritebackService::systemAccessToken($pdo, true);
            $roles = \App\Services\SignatureAdWritebackService::roles($access);
            if ($roles && !\App\Services\SignatureAdWritebackService::hasRole($roles, $requiredRoles)) {
                throw new RuntimeException('Dem Microsoft-Systemtoken fehlt eine passende Application Permission fuer '.$attribute.'. Erwartet: '.implode(', ', $requiredRoles).'.');
            }
        }
        $identifier = \App\Services\SignatureAdWritebackService::userIdentifier($pdo, $userId);
        \App\Services\GraphClient::request('PATCH', 'https://graph.microsoft.com/v1.0/users/'.rawurlencode($identifier), $access, $payload);
        return [
            'mode' => 'client_credentials',
            'target' => $identifier,
            'field_key' => $fieldKey,
            'attribute' => $attribute,
        ];
    }
}
