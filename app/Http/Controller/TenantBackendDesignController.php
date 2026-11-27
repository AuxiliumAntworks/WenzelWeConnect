<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Core\Database;
use App\Tenancy\TenantBackendDesign;
use DomainException;

/** Logos and favicon of the current tenant in the backend (user decision 09.11.2026; legacy owner included since GM-3b-2, 26.11.2026). */
final class TenantBackendDesignController
{
    public function media(): string
    {
        \require_login();
        // The URL carries the content hash; access stays bound to the current session and tenant.
        header('Cache-Control: private, max-age=3600');
        $key = $_GET['key'] ?? '';
        try {
            $asset = is_string($key) ? TenantBackendDesign::media(Database::pdo(), $key) : null;
        } catch (DomainException) {
            $asset = null;
        }
        if ($asset === null) {
            header('Cache-Control: private, no-store');
            http_response_code(404);
            return '';
        }
        header('Content-Type: '.$asset['mime_type']);
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
        return (string)$asset['contents'];
    }
}
