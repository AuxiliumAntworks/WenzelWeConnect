<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Core\DatabaseSchema;

final class DashboardGreetingSchemaService
{
    public static function schemaReady(PDO $pdo): bool {
        return DatabaseSchema::tableExists($pdo, 'dashboard_greeting_quotes');
    }

    public static function triggerSchemaReady(PDO $pdo): bool {
        return DatabaseSchema::hasColumn($pdo, 'dashboard_greeting_quotes', 'weekday_scope')
            && DatabaseSchema::hasColumn($pdo, 'dashboard_greeting_quotes', 'month_scope')
            && DatabaseSchema::hasColumn($pdo, 'dashboard_greeting_quotes', 'season_scope');
    }
}
