<?php
declare(strict_types=1);

namespace App\Http;

use App\Core\Database;
use App\Services\OfferBlockReadinessService;
use App\Views\ViewRenderer;
use PDO;
use Throwable;

final class OfferBlockPrerequisites
{
    public static function requireBlocks(?PDO $pdo = null): void {
        try { $ready = OfferBlockReadinessService::blocks($pdo ?? Database::pdo()); }
        catch (Throwable) { $ready = false; }
        if ($ready) { return; }
        echo (new ViewRenderer())->render('settings/offer-blocks-missing');
        exit;
    }

    public static function requireEditor(?PDO $pdo = null): void {
        try { $ready = OfferBlockReadinessService::editor($pdo ?? Database::pdo()); }
        catch (Throwable) { $ready = false; }
        if ($ready) { return; }
        echo (new ViewRenderer())->render('settings/offer-block-editor-missing');
        exit;
    }
}
