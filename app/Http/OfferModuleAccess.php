<?php
namespace App\Http;
use App\Core\Database;
use App\Services\OfferModuleReadinessService;
use App\Views\ViewRenderer;

final class OfferModuleAccess
{
    public static function requireReady(): void
    {
        $pdo = Database::optionalPdo();
        if ($pdo && OfferModuleReadinessService::ready($pdo)) { return; }
        echo (new ViewRenderer())->render('offers/not-installed');
        exit;
    }
}
