<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
/** Existing order-code contract, without loading unused address/contact catalogs or runtime DDL. */
final class TransportOrderAccess
{
    public static function resolve(PDO $pdo,string $code): ?array
    {
        $normalized=CustomerAccessCodeService::normalize($code);
        if (strlen($normalized)!==19 || !str_starts_with($normalized,'WZL')) return null;
        $hash=hash_hmac('sha256',$normalized,CustomerAccessCipher::key($pdo));
        $q=$pdo->prepare("SELECT t.id,t.customer_id,t.access_type,t.token_hash,c.name,c.email,c.phone,c.street,c.zip,c.city,c.country_code,c.uid_number FROM customer_request_access_tokens t JOIN customers c ON c.id=t.customer_id WHERE t.token_hash=? AND t.access_type IN ('order','document_order') AND t.is_active=1 AND (t.expires_at IS NULL OR t.expires_at>=NOW()) AND COALESCE(c.status,'active') NOT IN ('blocked','archived') LIMIT 1");
        $q->execute([$hash]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if (!$row || !hash_equals($hash,$row['token_hash'])) return null;
        $row['code']=CustomerAccessCodeService::display($code);
        return $row;
    }
}
