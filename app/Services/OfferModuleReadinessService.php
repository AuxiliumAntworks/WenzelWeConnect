<?php
namespace App\Services;
use PDO;
use Throwable;
use App\Core\Env;
use App\Core\Database;
use App\Admin\Layout;

final class OfferModuleReadinessService
{
    public static function ready(PDO $pdo): bool {
    try {
        foreach (['offer_settings','offer_templates','offers','offer_sections','offer_items','offer_documents'] as $table) {
            $stmt = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table));
            if (!$stmt || !$stmt->fetchColumn()) {
                return false;
            }
        }
        return true;
    } catch (Throwable) {
        return false;
    }
}

    public static function insuranceScale(PDO $pdo): bool {
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE " . $pdo->quote('offer_svs_insurance_scale'));
        return $stmt && (bool)$stmt->fetchColumn();
    } catch (Throwable) {
        return false;
    }
}

    public static function isBlockDeleted(array $block): bool {
    return array_key_exists('deleted_at', $block) && !empty($block['deleted_at']);
}

}
