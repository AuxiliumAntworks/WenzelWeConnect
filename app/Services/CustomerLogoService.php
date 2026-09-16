<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Database;

final class CustomerLogoService
{
    public function stream(): never
    {
        require_login();
        Auth::requirePermission('customers.view');
        $id = (int)($_GET['id'] ?? 0);
        $statement = Database::pdo()->prepare('SELECT id, customer_logo_path FROM customers WHERE id=:id');
        $statement->execute([':id' => $id]);
        $customer = $statement->fetch();
        $file = \App\Services\StoredAssetService::customerLogo($customer ?: null);
        if (!$file) {
            http_response_code(404);
            exit('Logo nicht gefunden.');
        }

        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'jpg', 'jpeg' => 'image/jpeg',
            default => 'application/octet-stream',
        };
        try {
            $svg = $extension === 'svg' ? SvgSanitizer::sanitizeFile($file) : null;
        } catch (\Throwable) {
            http_response_code(404);
            exit('Logo nicht verfügbar.');
        }
        header('Content-Type: '.$mime);
        header('Cache-Control: private, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        if ($svg !== null) {
            header("Content-Security-Policy: sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:");
            echo $svg;
        } else {
            readfile($file);
        }
        exit;
    }
}
