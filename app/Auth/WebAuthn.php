<?php
declare(strict_types=1);

namespace App\Auth;

/**
 * Schlanke WebAuthn/FIDO2-Relying-Party-Implementierung ohne externe
 * Abhaengigkeiten (nur ext-openssl/ext-hash). Bewusst ohne Attestation-
 * Vertrauensketten-Pruefung ("attestation": "none") - relevant ist hier die
 * an das Geraet gebundene, RP-gebundene Signatur bei jedem Login, nicht die
 * Herkunft des Authenticator-Modells.
 */
final class WebAuthn
{
    /** Bisherige feste RP-ID; gilt für alle Geräte ohne gespeicherte Domain und für nicht eingetragene Hosts. */
    private const RP_ID = 'weconnect.wenzel-logistics.com';
    private const RP_NAME = 'WeConnect';

    public static function rpId(): string
    {
        return self::RP_ID;
    }

    /**
     * Nutzerentscheidung 23.11.2026 (alle Mandanten): Geräte sind je Domain registriert. Die RP-ID ist der
     * aufgerufene Host, wenn er als Einstiegs- oder Zusatzdomain eines Mandanten eingetragen ist; sonst die
     * bisherige RP-ID. Ohne Migration 531 (Spalte rp_id) bleibt es unverändert bei der bisherigen RP-ID.
     */
    public static function relyingPartyId(\PDO $pdo, array $server): string
    {
        if (!self::domainScoped($pdo)) {
            return self::RP_ID;
        }
        if (!preg_match('/^([a-z0-9.-]+?)\.?(?::443)?$/iD', (string)($server['HTTP_HOST'] ?? ''), $match)) {
            return self::RP_ID;
        }
        try {
            $host = \App\Tenancy\TenantDomain::normalize($match[1]);
        } catch (\InvalidArgumentException) {
            return self::RP_ID;
        }
        if ($host === null || $host === self::RP_ID) {
            return self::RP_ID;
        }
        $sql = [];
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'app_tenants', 'entry_domain')) { $sql[] = 'SELECT 1 FROM app_tenants WHERE entry_domain=?'; }
        if (\App\Core\DatabaseSchema::tableExists($pdo, 'tenant_domains')) { $sql[] = 'SELECT 1 FROM tenant_domains WHERE domain=?'; }
        if (!$sql) {
            return self::RP_ID;
        }
        $stmt = $pdo->prepare(implode(' UNION ALL ', $sql) . ' LIMIT 1');
        $stmt->execute(array_fill(0, count($sql), $host));
        return $stmt->fetchColumn() ? $host : self::RP_ID;
    }

    /** Migration 531 angewendet: Geräte und offene Geräteanträge speichern ihre RP-ID. */
    public static function domainScoped(\PDO $pdo): bool
    {
        return \App\Core\DatabaseSchema::hasColumn($pdo, 'user_webauthn_credentials', 'rp_id')
            && (!\App\Core\DatabaseSchema::tableExists($pdo, 'device_registration_requests')
                || \App\Core\DatabaseSchema::hasColumn($pdo, 'device_registration_requests', 'rp_id'));
    }

    /**
     * SQL-Bedingung für Geräte bzw. Anträge der angegebenen RP-ID; Bestand ohne rp_id gehört zur bisherigen RP-ID.
     * @return array{0:string,1:list<string>}
     */
    public static function rpCondition(\PDO $pdo, string $rpId, string $alias = ''): array
    {
        if (!self::domainScoped($pdo)) {
            return ['1=1', []];
        }
        return ['COALESCE(NULLIF(' . $alias . 'rp_id,\'\'),?)=?', [self::RP_ID, $rpId]];
    }

    /** Wert für die Spalte rp_id: die bisherige RP-ID wird wie im Bestand als NULL gespeichert. */
    public static function storedRpId(string $rpId): ?string
    {
        return $rpId === self::RP_ID ? null : $rpId;
    }

    public static function newChallenge(): string
    {
        return self::base64url(random_bytes(32));
    }

    public static function buildRegistrationOptions(array $user, array $excludeCredentialIds, string $challenge, ?string $rpId = null): array
    {
        $rpId ??= self::RP_ID;
        $exclude = [];
        foreach ($excludeCredentialIds as $rawId) {
            $exclude[] = ['id' => self::base64url((string)$rawId), 'type' => 'public-key'];
        }

        return [
            'rp' => ['id' => $rpId, 'name' => self::RP_NAME],
            'user' => [
                'id' => self::base64url((string)$user['id']),
                'name' => (string)($user['username'] ?? $user['email'] ?? ''),
                'displayName' => (string)($user['name'] ?? $user['username'] ?? ''),
            ],
            'challenge' => $challenge,
            'pubKeyCredParams' => [
                ['type' => 'public-key', 'alg' => -7],
                ['type' => 'public-key', 'alg' => -257],
            ],
            'timeout' => 60000,
            'excludeCredentials' => $exclude,
            'authenticatorSelection' => [
                'userVerification' => 'required',
                'residentKey' => 'preferred',
            ],
            // "hints" (WebAuthn Level 3) signalisiert dem Browser eine Praeferenz
            // fuer den plattformeigenen Authenticator (z.B. Touch ID/iCloud-
            // Schluesselbund unter macOS/iOS) statt eines vom Browser selbst
            // mitgebrachten Passkey-Managers (z.B. Chromes "Google Passwort-
            // manager"). Unbekannte Felder werden von aelteren Browsern laut
            // Spezifikation ignoriert, daher gefahrlos zusaetzlich setzbar.
            // Verhindert nicht zwingend die Auswahl eines anderen Anbieters -
            // der Browser zeigt weiterhin eine Auswahl, in der Nutzer bewusst
            // "iCloud-Schluesselbund" waehlen muessen, wenn Chrome sie anbietet.
            'hints' => ['client-device'],
            'attestation' => 'none',
        ];
    }

    public static function buildAuthenticationOptions(array $allowCredentialIds, string $challenge, ?string $rpId = null): array
    {
        $rpId ??= self::RP_ID;
        $allow = [];
        foreach ($allowCredentialIds as $rawId) {
            $allow[] = ['id' => self::base64url((string)$rawId), 'type' => 'public-key'];
        }

        return [
            'rpId' => $rpId,
            'challenge' => $challenge,
            'timeout' => 60000,
            'userVerification' => 'required',
            'allowCredentials' => $allow,
        ];
    }

    /**
     * @return array{credentialId:string,publicKeyPem:string,signCount:int,aaguid:?string}
     */
    public static function verifyRegistration(array $credential, string $expectedChallenge, ?string $rpId = null): array
    {
        $rpId ??= self::RP_ID;
        $clientDataJSON = self::base64urlDecode((string)($credential['response']['clientDataJSON'] ?? ''));
        $clientData = json_decode($clientDataJSON, true);
        if (!is_array($clientData)) {
            throw new \RuntimeException('Ungültige Client-Daten.');
        }
        if (($clientData['type'] ?? '') !== 'webauthn.create') {
            throw new \RuntimeException('Unerwarteter WebAuthn-Typ.');
        }
        self::verifyChallengeAndOrigin($clientData, $expectedChallenge, $rpId);

        $attestationObject = self::base64urlDecode((string)($credential['response']['attestationObject'] ?? ''));
        $attestation = (new Cbor($attestationObject))->decode();
        if (!is_array($attestation) || !isset($attestation['authData'])) {
            throw new \RuntimeException('Attestation-Objekt konnte nicht gelesen werden.');
        }

        $parsed = self::parseAuthData((string)$attestation['authData'], true);

        if ($parsed['rpIdHash'] !== hash('sha256', $rpId, true)) {
            throw new \RuntimeException('RP-ID stimmt nicht überein.');
        }
        if (!$parsed['userPresent']) {
            throw new \RuntimeException('Keine Nutzerpräsenz bestätigt.');
        }
        if (!$parsed['userVerified']) {
            throw new \RuntimeException('Keine Geräte-Verifizierung (Face ID/Fingerabdruck/PIN) bestätigt.');
        }
        if ($parsed['credentialId'] === null || $parsed['publicKeyPem'] === null) {
            throw new \RuntimeException('Keine Anmeldedaten im Attestation-Objekt gefunden.');
        }

        return [
            'credentialId' => $parsed['credentialId'],
            'publicKeyPem' => $parsed['publicKeyPem'],
            'signCount' => $parsed['signCount'],
            'aaguid' => $parsed['aaguid'],
        ];
    }

    /**
     * @return array{signCount:int}
     */
    public static function verifyAssertion(array $credential, string $expectedChallenge, string $publicKeyPem, int $storedSignCount, ?string $rpId = null): array
    {
        $rpId ??= self::RP_ID;
        $clientDataJSON = self::base64urlDecode((string)($credential['response']['clientDataJSON'] ?? ''));
        $clientData = json_decode($clientDataJSON, true);
        if (!is_array($clientData)) {
            throw new \RuntimeException('Ungültige Client-Daten.');
        }
        if (($clientData['type'] ?? '') !== 'webauthn.get') {
            throw new \RuntimeException('Unerwarteter WebAuthn-Typ.');
        }
        self::verifyChallengeAndOrigin($clientData, $expectedChallenge, $rpId);

        $authData = self::base64urlDecode((string)($credential['response']['authenticatorData'] ?? ''));
        $signature = self::base64urlDecode((string)($credential['response']['signature'] ?? ''));
        $parsed = self::parseAuthData($authData, false);

        if ($parsed['rpIdHash'] !== hash('sha256', $rpId, true)) {
            throw new \RuntimeException('RP-ID stimmt nicht überein.');
        }
        if (!$parsed['userPresent']) {
            throw new \RuntimeException('Keine Nutzerpräsenz bestätigt.');
        }
        if (!$parsed['userVerified']) {
            throw new \RuntimeException('Keine Geräte-Verifizierung (Face ID/Fingerabdruck/PIN) bestätigt.');
        }
        if ($storedSignCount > 0 && $parsed['signCount'] > 0 && $parsed['signCount'] <= $storedSignCount) {
            throw new \RuntimeException('Signaturzähler ungültig (möglicher Klon des Geräts).');
        }

        $signedData = $authData . hash('sha256', $clientDataJSON, true);
        $publicKey = openssl_pkey_get_public($publicKeyPem);
        if ($publicKey === false) {
            throw new \RuntimeException('Öffentlicher Schlüssel konnte nicht geladen werden.');
        }
        $ok = openssl_verify($signedData, $signature, $publicKey, OPENSSL_ALGO_SHA256);
        if ($ok !== 1) {
            throw new \RuntimeException('Signaturprüfung fehlgeschlagen.');
        }

        return ['signCount' => $parsed['signCount']];
    }

    private static function verifyChallengeAndOrigin(array $clientData, string $expectedChallenge, string $rpId): void
    {
        $challenge = (string)($clientData['challenge'] ?? '');
        if (!hash_equals($expectedChallenge, $challenge)) {
            throw new \RuntimeException('Challenge stimmt nicht überein.');
        }
        $origin = (string)($clientData['origin'] ?? '');
        if ($origin !== 'https://' . $rpId) {
            throw new \RuntimeException('Herkunft (Origin) stimmt nicht überein: ' . $origin);
        }
    }

    /**
     * @return array{rpIdHash:string,userPresent:bool,userVerified:bool,signCount:int,credentialId:?string,publicKeyPem:?string}
     */
    private static function parseAuthData(string $authData, bool $expectAttestedCredentialData): array
    {
        if (strlen($authData) < 37) {
            throw new \RuntimeException('Authenticator-Daten sind zu kurz.');
        }
        $rpIdHash = substr($authData, 0, 32);
        $flags = ord($authData[32]);
        $signCountUnpacked = unpack('N', substr($authData, 33, 4));
        $signCount = $signCountUnpacked[1];
        $userPresent = (bool)($flags & 0x01);
        $userVerified = (bool)($flags & 0x04);
        $attestedDataIncluded = (bool)($flags & 0x40);

        $credentialId = null;
        $publicKeyPem = null;
        $aaguid = null;

        if ($attestedDataIncluded) {
            $offset = 37;
            $aaguidBytes = substr($authData, $offset, 16);
            $aaguid = self::formatAaguid($aaguidBytes);
            $offset += 16;
            if (strlen($authData) < $offset + 2) {
                throw new \RuntimeException('Authenticator-Daten unvollständig (Credential-Länge).');
            }
            $lengthUnpacked = unpack('n', substr($authData, $offset, 2));
            $credentialIdLength = $lengthUnpacked[1];
            $offset += 2;
            if (strlen($authData) < $offset + $credentialIdLength) {
                throw new \RuntimeException('Authenticator-Daten unvollständig (Credential-ID).');
            }
            $credentialId = substr($authData, $offset, $credentialIdLength);
            $offset += $credentialIdLength;

            $coseKey = (new Cbor($authData, $offset))->decode();
            if (!is_array($coseKey)) {
                throw new \RuntimeException('Öffentlicher Schlüssel konnte nicht dekodiert werden.');
            }
            $publicKeyPem = self::coseKeyToPem($coseKey);
        } elseif ($expectAttestedCredentialData) {
            throw new \RuntimeException('Keine Anmeldedaten in den Authenticator-Daten enthalten.');
        }

        return [
            'rpIdHash' => $rpIdHash,
            'userPresent' => $userPresent,
            'userVerified' => $userVerified,
            'signCount' => (int)$signCount,
            'credentialId' => $credentialId,
            'publicKeyPem' => $publicKeyPem,
            'aaguid' => $aaguid,
        ];
    }

    /**
     * Formatiert die 16 rohen AAGUID-Bytes als Standard-UUID-String.
     * Die AAGUID identifiziert das Authenticator-Modell (z.B. eine bestimmte
     * Plattform-/Betriebssystem-Version), aber ohne signierte FIDO-Metadaten
     * (Metadata Service) lässt sich daraus kein verlässlicher Klartextname
     * ableiten - deshalb wird hier bewusst nur der rohe Wert bereitgestellt.
     */
    private static function formatAaguid(string $bytes): ?string
    {
        if (strlen($bytes) !== 16) {
            return null;
        }
        if ($bytes === str_repeat("\x00", 16)) {
            return null;
        }
        $hex = bin2hex($bytes);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
    }

    private static function coseKeyToPem(array $coseKey): string
    {
        $kty = $coseKey[1] ?? null;

        if ($kty === 2) {
            $x = (string)($coseKey[-2] ?? '');
            $y = (string)($coseKey[-3] ?? '');
            if (strlen($x) !== 32 || strlen($y) !== 32) {
                throw new \RuntimeException('Ungültiger EC-Schlüssel.');
            }
            $prefix = (string)hex2bin('3059301306072a8648ce3d020106082a8648ce3d03010703420004');
            return self::derToPem($prefix . $x . $y);
        }

        if ($kty === 3) {
            $n = (string)($coseKey[-1] ?? '');
            $e = (string)($coseKey[-2] ?? '');
            if ($n === '' || $e === '') {
                throw new \RuntimeException('Ungültiger RSA-Schlüssel.');
            }
            return self::derToPem(self::rsaSpkiDer($n, $e));
        }

        throw new \RuntimeException('Nicht unterstützter Schlüsseltyp.');
    }

    private static function derToPem(string $der): string
    {
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    private static function rsaSpkiDer(string $n, string $e): string
    {
        $rsaPublicKey = self::derSequence(self::derInteger($n) . self::derInteger($e));
        $algorithmIdentifier = (string)hex2bin('300d06092a864886f70d0101010500');
        $bitString = "\x00" . $rsaPublicKey;
        $bitStringDer = "\x03" . self::derLength(strlen($bitString)) . $bitString;
        return self::derSequence($algorithmIdentifier . $bitStringDer);
    }

    private static function derInteger(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '') {
            $bytes = "\x00";
        }
        if ((ord($bytes[0]) & 0x80) !== 0) {
            $bytes = "\x00" . $bytes;
        }
        return "\x02" . self::derLength(strlen($bytes)) . $bytes;
    }

    private static function derSequence(string $content): string
    {
        return "\x30" . self::derLength(strlen($content)) . $content;
    }

    private static function derLength(int $length): string
    {
        if ($length < 128) {
            return chr($length);
        }
        $bytes = '';
        while ($length > 0) {
            $bytes = chr($length & 0xFF) . $bytes;
            $length >>= 8;
        }
        return chr(0x80 | strlen($bytes)) . $bytes;
    }

    public static function base64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function base64urlDecode(string $data): string
    {
        $padded = strtr($data, '-_', '+/');
        $padLength = 4 - (strlen($padded) % 4);
        if ($padLength < 4) {
            $padded .= str_repeat('=', $padLength);
        }
        $decoded = base64_decode($padded, true);
        return $decoded === false ? '' : $decoded;
    }
}
