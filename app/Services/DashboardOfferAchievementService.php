<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\Auth;
use App\Core\DatabaseSchema;
use App\Tenancy\OfferReadMode;
use DateTimeImmutable;
use PDO;
use Throwable;

/** Personal highlights from completed days; never compare employees with one another. */
final class DashboardOfferAchievementService
{
    public static function load(PDO $pdo, array $user, ?DateTimeImmutable $now = null): array
    {
        if ((int)($user['id'] ?? 0) < 1 || OfferReadMode::enabled() || !Auth::can('offers.view')) return [];
        if (!DatabaseSchema::tableExists($pdo, 'offers')) return [];
        $now ??= new DateTimeImmutable();
        $scope = DashboardOfferScopeService::scope((int)$user['id'], $pdo, $user);
        $where = '('.implode(' OR ', $scope['where']).')';
        $metrics = [];
        if (DatabaseSchema::hasColumn($pdo, 'offers', 'sent_at')) $metrics['sent'] = ['o.sent_at', ''];
        $accepted = DatabaseSchema::hasColumn($pdo, 'offers', 'accepted_at');
        $response = DatabaseSchema::hasColumn($pdo, 'offers', 'customer_response_at');
        if ($accepted || $response) {
            $date = $accepted && $response ? 'COALESCE(o.accepted_at,o.customer_response_at)' : ($accepted ? 'o.accepted_at' : 'o.customer_response_at');
            $metrics['accepted'] = [$date, " AND o.status='accepted'"];
        }
        $result = [];
        foreach ($metrics as $metric => [$date, $extra]) {
            try {
                $stmt = $pdo->prepare("SELECT DATE($date) AS day, COUNT(*) AS total FROM offers o WHERE $where $extra AND $date < :achievement_today AND $date IS NOT NULL GROUP BY DATE($date)");
                $stmt->execute($scope['params'] + [':achievement_today'=>$now->setTime(0,0)->format('Y-m-d H:i:s')]);
                $days = [];
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    if (is_string($row['day']) && $row['day'] >= '2000-01-01') $days[$row['day']] = (int)$row['total'];
                }
                $highlight = self::evaluate($metric, $days, $now);
                if ($highlight !== null) $result[] = $highlight;
            } catch (Throwable $error) {
                // A supplementary dashboard card must not make the dashboard unavailable.
                error_log('Dashboard offer achievement unavailable: '.get_class($error));
            }
        }
        return $result;
    }

    public static function evaluate(string $metric, array $days, DateTimeImmutable $now): ?array
    {
        $yesterday = $now->setTime(0,0)->modify('-1 day');
        $day = $yesterday->format('Y-m-d');
        $start = $yesterday->modify('-28 days')->format('Y-m-d');
        $count = (int)($days[$day] ?? 0);
        $history = array_filter($days, static fn($key) => $key < $day, ARRAY_FILTER_USE_KEY);
        if ($count < 1 || !$history || min(array_keys($history)) > $start) return null;
        $previousBest = max($history);
        $sum = 0;
        foreach ($history as $date=>$total) if ($date >= $start) $sum += $total;
        $average = $sum / 28;
        $record = $count > $previousBest;
        if (!$record && $count <= $average) return null;
        $number = number_format($count, 0, ',', '.');
        $verb = $metric === 'sent' ? 'versendet' : 'angenommen';
        return [
            'metric'=>$metric, 'count'=>$count, 'record'=>$record,
            'title'=>$record ? 'Neuer Tagesbestwert!' : 'Über deinem Durchschnitt!',
            'message'=>($record ? 'Wow, ' : 'Super, ').'gestern '.($count === 1 ? 'wurde' : 'wurden').' '.$number.' deiner Angebote '.$verb.'!',
            'comparison'=>$record
                ? 'Bisheriger Tagesbestwert: '.number_format($previousBest,0,',','.').' · Im erfassten Bestand'
                : 'Dein Tagesdurchschnitt zuvor: '.number_format($average,1,',','.').' · 28 Kalendertage inklusive Tagen ohne Aktivität',
            'date'=>$yesterday->format('d.m.Y'),
        ];
    }
}
