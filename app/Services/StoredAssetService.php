<?php
namespace App\Services;
use PDO;
use Throwable;
use App\Core\Env;
use App\Core\Database;
use App\Admin\Layout;

final class StoredAssetService
{
    public static function branding(?PDO $pdo, string $key): ?string {
    if ($pdo === null) { return null; }
    try {
        $stmt = $pdo->prepare('SELECT file_path FROM branding_assets WHERE asset_key=:k AND is_active=1 LIMIT 1');
        $stmt->execute([':k'=>$key]);
        $path = $stmt->fetchColumn();
        if (!$path) {
            return null;
        }
        $file = realpath((dirname(__DIR__, 2).'/public') . '/../' . (string)$path);
        $root = realpath((dirname(__DIR__, 2).'/public') . '/../storage/branding');
        if (!$file || !$root || !str_starts_with($file, $root) || !is_file($file)) {
            return null;
        }
        return $file;
    } catch (Throwable) {
        return null;
    }
}

    public static function contact(?array $contact, string $field): ?string {
    if (!$contact || empty($contact[$field])) {
        return null;
    }
    $rel = (string)$contact[$field];
    $file = realpath((dirname(__DIR__, 2).'/public') . '/../' . $rel);
    $root = realpath((dirname(__DIR__, 2).'/public') . '/../storage/contacts');
    if (!$file || !$root || !str_starts_with($file, $root) || !is_file($file)) {
        return null;
    }
    return $file;
}

    public static function customerLogo(?array $customer): ?string {
    if (!$customer || empty($customer['customer_logo_path'])) {
        return null;
    }
    $rel = ltrim((string)$customer['customer_logo_path'], '/');
    if ($rel === '' || str_contains($rel, '..')) {
        return null;
    }

    // Serverstände waren bereits unterschiedlich aufgebaut: storage/ kann neben public/
    // liegen oder direkt unter public/. Für die PDF-Erzeugung muss daher der echte
    // lokale Dateipfad robust aufgelöst werden; eine Admin-URL reicht mPDF nicht.
    $candidates = [
        (dirname(__DIR__, 2).'/public') . '/../' . $rel,
        (dirname(__DIR__, 2).'/public') . '/' . $rel,
    ];
    $roots = array_filter([
        realpath((dirname(__DIR__, 2).'/public') . '/../storage/customers/logos'),
        realpath((dirname(__DIR__, 2).'/public') . '/storage/customers/logos'),
    ]);

    foreach ($candidates as $candidate) {
        $file = realpath($candidate);
        if (!$file || !is_file($file)) {
            continue;
        }
        foreach ($roots as $root) {
            if (str_starts_with($file, $root)) {
                return $file;
            }
        }
    }
    return null;
}

    public static function customerLogoUrl(int $customerId): string {
    return '/system/customers/logo?id=' . $customerId;
}

    public static function contactUrl(?array $contact, string $type): string {
    $id = (int)($contact['id'] ?? 0);
    if ($id <= 0 || !in_array($type, ['photo','signature'], true)) {
        return '';
    }
    return '/system/offers/contact-asset?id=' . $id . '&type=' . $type;
}

}
