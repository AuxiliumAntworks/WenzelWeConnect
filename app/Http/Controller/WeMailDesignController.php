<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\TenantWeMailDesign;
use DomainException;

final class WeMailDesignController
{
    public function media(): string
    {
        Auth::requireLogin();
        Auth::requirePermission('customers.edit');
        header('Cache-Control: private, no-store');
        try {
            $tenant = filter_var($_GET['tenant'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $key = $_GET['key'] ?? '';
            if ($tenant === false || !is_string($key)) throw new DomainException('Ungültiger Designbezug.');
            $asset = (new TenantWeMailDesign(Database::pdo()))->media((int)Auth::user()['id'], $_SESSION, $tenant, $key);
            header('Content-Type: '.$asset['mime_type']);
            header('X-Content-Type-Options: nosniff');
            header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
            return $asset['contents'];
        } catch (DomainException) {
            http_response_code(404);
            return '';
        }
    }
}
