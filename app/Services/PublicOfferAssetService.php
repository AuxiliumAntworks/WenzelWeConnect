<?php
declare(strict_types=1);
namespace App\Services;
use Throwable;
final class PublicOfferAssetService
{
    public static function photo(\PDO $pdo,string|\App\Tenancy\TenantOfferLinkGrant $token,int $contactId,string $projectRoot): ?array
    {
        // A customer link grant always uses the tenant path (no login, fix 27.11.2026).
        if (is_string($token) && !\App\Tenancy\OfferReadMode::enabled()) {
            $offer = OfferPortalTokenService::find($pdo, $token);
            return $offer && $contactId > 0 ? self::photoForOffer($pdo, $offer, $contactId, $projectRoot) : null;
        }
        // A bearer link is the sole authority here; an authenticated session cannot widen it.
        if ($contactId <= 0 || $pdo->inTransaction()) { return null; }
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION READ ONLY');
        try {
            $offer = \App\Tenancy\TenantPublicOfferAccess::find($pdo, $token);
            $asset = null;
            if ($offer) {
                (new \App\Tenancy\TenantOfferAccess($pdo))->contact((int)$offer['tenant_id'], $contactId);
                $asset = self::photoForOffer($pdo, $offer, $contactId, $projectRoot);
            }
            $pdo->commit();
            return $asset;
        } catch (Throwable) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            return null;
        }
    }

    private static function photoForOffer(\PDO $pdo, array $offer, int $contactId, string $projectRoot): ?array
    {
        $allowed = [];
        foreach (['processor', 'sales'] as $role) {
            $contact = \App\Services\OfferContactAssignmentService::visibleContactByRole((int) $offer['id'], $role, $pdo);
            if ($contact && (int) ($contact['id'] ?? 0) > 0) {
                $allowed[(int) $contact['id']] = true;
            }
        }
        if (!isset($allowed[$contactId])) {
            return null;
        }
        try {
            $statement = $pdo->prepare('SELECT photo_path FROM wenzel_contacts WHERE id=:id AND is_active=1 LIMIT 1');
            $statement->execute([':id' => $contactId]);
            $relativePath = (string) ($statement->fetchColumn() ?: '');
            $file = realpath($projectRoot.'/'.$relativePath);
            $storageRoot = realpath($projectRoot.'/storage/contacts');
            if ($relativePath === '' || !$file || !$storageRoot || !str_starts_with($file, $storageRoot.DIRECTORY_SEPARATOR) || !is_file($file)) {
                return null;
            }
            $mime = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
                'svg' => 'image/svg+xml',
                'png' => 'image/png',
                'jpg', 'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
                default => 'application/octet-stream',
            };
            return ['path'=>$file,'mime'=>$mime];
        } catch (Throwable) {
            return null;
        }
        return null;
    }

}
