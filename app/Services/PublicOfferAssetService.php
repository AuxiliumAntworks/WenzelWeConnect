<?php
declare(strict_types=1);
namespace App\Services;
use Throwable;
final class PublicOfferAssetService
{
    public static function photo(\PDO $pdo,string $token,int $contactId,string $projectRoot): ?array
    {
        $offer = \App\Services\OfferPortalTokenService::find($pdo, $token);
        if (!$offer || $contactId <= 0) {
            return null;
        }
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
