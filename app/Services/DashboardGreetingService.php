<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;
use DateTimeImmutable;
use DateTimeInterface;

final class DashboardGreetingService
{
    public static function pick(PDO $pdo, int $userId, string $scope, ?DateTimeInterface $now = null): ?array {
        if (!\App\Services\DashboardGreetingSchemaService::schemaReady($pdo)) { return null; }
        try {
            $today = $now ?: new DateTimeImmutable('now', \App\Services\DashboardGreetingTimeService::timezone());
            $seed = (int)($today->format('Ymd') . substr((string)max(0, $userId), -2));
            if (!\App\Services\DashboardGreetingSchemaService::triggerSchemaReady($pdo)) {
                $stmt = $pdo->prepare("SELECT * FROM dashboard_greeting_quotes WHERE is_active=1 AND time_scope IN (:scope,'all') ORDER BY CASE WHEN time_scope=:scope_rank THEN 0 ELSE 1 END, RAND(:seed) LIMIT 1");
                $stmt->execute([':scope'=>$scope, ':scope_rank'=>$scope, ':seed'=>$seed]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                return $row ?: null;
            }
            $weekday = \App\Services\DashboardGreetingTimeService::weekdayScope($today);
            $month = \App\Services\DashboardGreetingTimeService::monthScope($today);
            $season = \App\Services\DashboardGreetingTimeService::seasonScope($today);
            $stmt = $pdo->prepare(
                "SELECT * FROM dashboard_greeting_quotes
                 WHERE is_active=1
                   AND time_scope IN (:time_scope,'all')
                   AND weekday_scope IN (:weekday_scope,'all')
                   AND month_scope IN (:month_scope,'all')
                   AND season_scope IN (:season_scope,'all')
                 ORDER BY (
                     (CASE WHEN time_scope=:time_rank THEN 1 ELSE 0 END) +
                     (CASE WHEN weekday_scope=:weekday_rank THEN 1 ELSE 0 END) +
                     (CASE WHEN month_scope=:month_rank THEN 1 ELSE 0 END) +
                     (CASE WHEN season_scope=:season_rank THEN 1 ELSE 0 END)
                 ) DESC, RAND(:seed)
                 LIMIT 1"
            );
            $stmt->execute([
                ':time_scope'=>$scope,
                ':weekday_scope'=>$weekday,
                ':month_scope'=>$month,
                ':season_scope'=>$season,
                ':time_rank'=>$scope,
                ':weekday_rank'=>$weekday,
                ':month_rank'=>$month,
                ':season_rank'=>$season,
                ':seed'=>$seed,
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function saveQuote(?int $actorId,
        PDO $pdo,
        int $id,
        string $quoteText,
        string $timeScope,
        string $weekdayScope,
        string $monthScope,
        string $seasonScope,
        string $category,
        bool $isActive
    ): void {
        if (!\App\Services\DashboardGreetingSchemaService::schemaReady($pdo)) { throw new RuntimeException('Die Tabelle dashboard_greeting_quotes fehlt. Bitte Migration 194 ausführen.'); }
        if (!\App\Services\DashboardGreetingSchemaService::triggerSchemaReady($pdo)) { throw new RuntimeException('Die Begrüßungs-Trigger fehlen. Bitte Migration 200 ausführen.'); }
        $quoteText = trim($quoteText);
        if ($quoteText === '') { throw new RuntimeException('Bitte einen Spruch erfassen.'); }
        $allowed = array_keys(\App\Services\DashboardGreetingTimeService::scopes($pdo));
        if (!in_array($timeScope, $allowed, true)) { $timeScope = 'all'; }
        $allowed = array_keys(\App\Services\DashboardGreetingTimeService::weekdayScopes());
        if (!in_array($weekdayScope, $allowed, true)) { $weekdayScope = 'all'; }
        $allowed = array_keys(\App\Services\DashboardGreetingTimeService::monthScopes());
        if (!in_array($monthScope, $allowed, true)) { $monthScope = 'all'; }
        $allowed = array_keys(\App\Services\DashboardGreetingTimeService::seasonScopes());
        if (!in_array($seasonScope, $allowed, true)) { $seasonScope = 'all'; }
        $category = trim($category) !== '' ? trim($category) : 'Alltag';
        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE dashboard_greeting_quotes SET quote_text=:quote_text, time_scope=:time_scope, weekday_scope=:weekday_scope, month_scope=:month_scope, season_scope=:season_scope, category=:category, is_active=:is_active, updated_at=NOW() WHERE id=:id');
            $stmt->execute([':quote_text'=>$quoteText, ':time_scope'=>$timeScope, ':weekday_scope'=>$weekdayScope, ':month_scope'=>$monthScope, ':season_scope'=>$seasonScope, ':category'=>$category, ':is_active'=>$isActive ? 1 : 0, ':id'=>$id]);
            return;
        }
        $stmt = $pdo->prepare('INSERT INTO dashboard_greeting_quotes (quote_text, time_scope, weekday_scope, month_scope, season_scope, category, is_active, sort_order, created_by, created_at, updated_at) VALUES (:quote_text,:time_scope,:weekday_scope,:month_scope,:season_scope,:category,:is_active,100,:created_by,NOW(),NOW())');
        $stmt->execute([':quote_text'=>$quoteText, ':time_scope'=>$timeScope, ':weekday_scope'=>$weekdayScope, ':month_scope'=>$monthScope, ':season_scope'=>$seasonScope, ':category'=>$category, ':is_active'=>$isActive ? 1 : 0, ':created_by'=>(int)($actorId ?? 0)]);
    }
}
