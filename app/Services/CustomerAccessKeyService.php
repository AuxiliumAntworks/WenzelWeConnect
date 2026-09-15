<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Core\Env;
use PDO;
use RuntimeException;

/** APP_KEY protects legacy keys; new installations need no database key. */
final class CustomerAccessKeyService
{
    private const SETTING = 'customer_request_access_crypto_secret';
    private const PREFIX = 'wrapped:v1:';

    public static function key(PDO $pdo): string
    {
        $secret = trim((string)Env::get('APP_KEY',''));
        if (strlen($secret) < 32 || str_starts_with(strtolower($secret),'change-me')) {
            throw new RuntimeException('Für Kundencodes ist ein sicherer APP_KEY mit mindestens 32 Zeichen erforderlich.');
        }
        $wrappingKey = hash_hkdf('sha256',$secret,32,'weconnect/customer-access/key-wrap/v1');
        if (!DatabaseSchema::tableExists($pdo,'offer_settings')) { return hash('sha256',$secret,true); }
        for ($attempt=0; $attempt<3; $attempt++) {
            $read=$pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=:key LIMIT 1');
            $read->execute([':key'=>self::SETTING]);
            $original=$read->fetchColumn();
            $stored=trim((string)($original === false ? '' : $original));
            if ($stored === '') { return hash('sha256',$secret,true); }
            if (str_starts_with($stored,self::PREFIX)) {
                $raw=base64_decode(substr($stored,strlen(self::PREFIX)),true);
                if ($raw === false || strlen($raw)!==60) { throw new RuntimeException('Der geschützte Kundenschlüssel ist beschädigt.'); }
                $key=openssl_decrypt(substr($raw,28),'aes-256-gcm',$wrappingKey,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'weconnect/customer-access/legacy-key');
                if (!is_string($key) || strlen($key)!==32) { throw new RuntimeException('Der Kundenschlüssel kann mit diesem APP_KEY nicht geöffnet werden.'); }
                return $key;
            }
            $key=base64_decode($stored,true);
            if ($key===false || strlen($key)!==32) { throw new RuntimeException('Ungültiger bestehender Kundenschlüssel; keine automatische Ersetzung.'); }
            $iv=random_bytes(12);$tag='';
            $cipher=openssl_encrypt($key,'aes-256-gcm',$wrappingKey,OPENSSL_RAW_DATA,$iv,$tag,'weconnect/customer-access/legacy-key');
            if ($cipher===false || strlen($tag)!==16) { throw new RuntimeException('Kundenschlüssel konnte nicht geschützt werden.'); }
            $wrapped=self::PREFIX.base64_encode($iv.$tag.$cipher);
            // Avoid copying plaintext key parameters into SQL audit records.
            $update=static function(PDO $db) use($original,$wrapped): void {
                $stmt=$db->prepare('UPDATE offer_settings SET setting_value=:wrapped WHERE setting_key=:key AND setting_value=:previous');
                $stmt->execute([':wrapped'=>$wrapped,':key'=>self::SETTING,':previous'=>$original]);
            };
            if (method_exists($pdo,'withoutAudit')) { $pdo->withoutAudit($update); } else { $update($pdo); }
            // Re-read the winning value after concurrent upgrades. Never return an
            // unpersisted replacement or change token hashes/encrypted codes.
        }
        throw new RuntimeException('Der Kundenschlüssel konnte nicht sicher aktualisiert werden.');
    }
}
