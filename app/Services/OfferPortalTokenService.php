<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class OfferPortalTokenService
{
    public static function ready(PDO $pdo): bool {
        return DatabaseSchema::hasColumn($pdo, 'offers', 'public_access_token') && DatabaseSchema::tableExists($pdo, 'offer_customer_actions');
    }

    public static function token(PDO $pdo, int $offerId): string {
        // No implicit token creation or reactivation from legacy callers in the tenant pilot.
        if(\App\Tenancy\OfferReadMode::enabled())return '';
        if ($offerId <= 0 || !DatabaseSchema::hasColumn($pdo, 'offers', 'public_access_token')) { return ''; }
        $stmt = $pdo->prepare('SELECT public_access_token FROM offers WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$offerId]);
        $stored = $stmt->fetchColumn();
        if ($stored === false) { return ''; }
        $token = trim((string)$stored);
        if ($token !== '') { return $token; }
        for ($i=0; $i<8; $i++) {
            $token = bin2hex(random_bytes(24));
            try {
                $pdo->prepare('UPDATE offers SET public_access_token=:token, public_access_enabled=1, public_access_created_at=COALESCE(public_access_created_at,NOW()), updated_at=NOW() WHERE id=:id AND (public_access_token IS NULL OR TRIM(public_access_token)="")')->execute([':token'=>$token, ':id'=>$offerId]);
                $stmt->execute([':id'=>$offerId]);
                return trim((string)$stmt->fetchColumn());
            } catch (Throwable) {}
        }
        return '';
    }

    public static function url(PDO $pdo, int $offerId, array $server = []): string {
        $token = self::token($pdo, $offerId);
        return $token !== '' ? \App\Services\ApplicationUrlService::publicBase($server) . '/angebot?token=' . rawurlencode($token) : '';
    }

    public static function downloadUrl(PDO $pdo, int $offerId, array $server = []): string {
        $token = self::token($pdo, $offerId);
        return $token !== '' ? \App\Services\ApplicationUrlService::publicBase($server) . '/angebot/download?token=' . rawurlencode($token) : '';
    }

    public static function find(PDO $pdo, string $token, bool $lock=false): ?array {
        // Legacy side-effect services must not consume the new public read grant.
        if(\App\Tenancy\OfferReadMode::enabled())return null;
        $token = trim($token);
        if ($token === '' || strlen($token) < 32) { return null; }
        if (!DatabaseSchema::hasColumn($pdo, 'offers', 'public_access_token')) { return null; }
        $stmt = $pdo->prepare('SELECT o.*, c.name AS customer_name, c.email AS customer_email, c.phone AS customer_phone, c.main_customer_number, cc.salutation AS contact_salutation, cc.title AS contact_title, cc.first_name AS contact_first_name, cc.last_name AS contact_last_name, cc.position AS contact_position, cc.department AS contact_department, cc.email AS contact_email, cc.phone AS contact_phone, cc.mobile AS contact_mobile FROM offers o JOIN customers c ON c.id=o.customer_id LEFT JOIN customer_contacts cc ON cc.id=o.customer_contact_id WHERE o.public_access_token=:token AND COALESCE(o.public_access_enabled,1)=1 LIMIT 1'.($lock?' FOR UPDATE':''));
        $stmt->execute([':token'=>$token]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}
