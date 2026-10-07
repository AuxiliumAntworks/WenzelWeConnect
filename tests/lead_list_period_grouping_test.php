<?php
declare(strict_types=1);

namespace App\Admin {
    class Ui {
        public static function button(...$args): string { return ''; }
        public static function badge(...$args): string { return ''; }
    }
}
namespace App\Auth {
    class Auth { public static function can(...$args): bool { return false; } }
}
namespace App\Services {
    class LeadCatalogService {
        public static function typeIcon($type): string { return 'mail'; }
        public static function typeLabel($type): string { return 'Mail'; }
        public static function label($labels, $code): string { return $code; }
    }
}
namespace {
    require dirname(__DIR__).'/vendor/autoload.php';
    function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES); }
    function csrf_field(): string { return ''; }
    function check(bool $condition, string $message): void {
        if (!$condition) { throw new \RuntimeException($message); }
    }
    function row(int $id, string $date, array $extra = []): array {
        return $extra + ['id'=>$id, 'start_at'=>$date, 'list_date_kind'=>'activity',
            'subject'=>'Lead '.$id, 'lead_type_code'=>'mail', 'status_code'=>'open',
            'customer_id'=>1, 'customer_name'=>'Test', 'offer_number'=>'', 'user_name'=>''];
    }
    $now = new \DateTimeImmutable('2026-09-22 12:00:00', new \DateTimeZone('Europe/Vienna'));
    $input = [row(1, '2026-07-28 10:00:00'), row(2, '2026-09-22 00:00:00'),
        row(3, '2026-07-24 10:00:00'), row(4, '2026-09-25 10:00:00'),
        row(5, '2026-07-06 10:00:00'), row(6, '2026-09-23 00:00:00'),
        row(7, '2026-07-01 10:00:00', ['list_date_kind'=>'follow_up',
            'follow_up_at'=>'2026-10-01 10:00:00', 'list_follow_up_at'=>'2026-09-22 19:24:00']),
        row(8, '2026-09-21 23:59:59'), row(9, '2026-09-22 23:59:59')];
    $prepared = \App\Services\LeadListPeriodService::prepare($input, $now);
    $rows = $prepared['rows'];
    check(array_column($rows, 'id') === [9,7,2,6,4,8,1,3,5], 'Group and chronological order');
    check($prepared['counts'] === ['current'=>3,'future'=>2,'past'=>4], 'Accurate group counts');
    check(count(array_unique(array_column($rows, 'id'))) === count($input), 'No duplicates or lost rows');
    check($rows[1]['list_timestamp'] === $now->setTime(19,24)->getTimestamp(), 'Entry follow-up controls displayed date');
    $leadPeriodCounts = $prepared['counts'];
    $leadTodayStart = $prepared['today'];
    $leadTomorrowStart = $prepared['tomorrow'];
    $leadPeriodMeta = [
        'current'=>['label'=>'Heute','description'=>'Heute','icon'=>'calendar'],
        'future'=>['label'=>'Zukünftig','description'=>'Zukünftig','icon'=>'clock'],
        'past'=>['label'=>'Vergangen','description'=>'Vergangen','icon'=>'history'],
    ];
    $leadStatusLabels = [];
    $showDeleted = false;
    $leadListReturnParam = '';
    $leadUrl=static fn(string $url):string=>$url;
    $source = file_get_contents(dirname(__DIR__).'/app/Views/leads/index.php');
    preg_match('~<tbody>(.*?)</tbody>~s', $source, $match);
    date_default_timezone_set('UTC');
    ob_start();
    eval('use App\\Admin\\Ui; ?>'.$match[1]);
    $html = ob_get_clean();
    preg_match_all('/id="lead-period-([a-z]+)"/', $html, $headers);
    check($headers[1] === ['current','future','past'], 'Exactly one rendered heading per group in order');
    preg_match_all('/<tr id="lead-(\d+)"/', $html, $renderedIds);
    check(array_map('intval', $renderedIds[1]) === [9,7,2,6,4,8,1,3,5], 'Rendered row order');
    check(str_contains($html, '>19:24</div>'), 'Display uses Vienna time even if server timezone differs');

    foreach (['2026-03-29'=>23, '2026-10-25'=>25] as $day=>$hours) {
        $result = \App\Services\LeadListPeriodService::prepare([], new \DateTimeImmutable($day, new \DateTimeZone('Europe/Vienna')));
        check(($result['tomorrow']->getTimestamp()-$result['today']->getTimestamp()) === $hours*3600, 'DST calendar-day boundary');
        check($result['rows'] === [] && array_sum($result['counts']) === 0, 'Empty page');
    }
    $legacy = \App\Services\LeadListPeriodService::prepare([
        row(10, '2026-09-21 22:30:00', ['source'=>'outlook_mail']),
        row(11, '2026-07-01 10:00:00', ['list_date_kind'=>'follow_up', 'follow_up_at'=>'2026-09-23 09:00:00']),
    ], $now);
    check(array_column($legacy['rows'], 'list_period') === ['current','future'], 'Legacy UTC mail and direct follow-up fallback');
    $ties = \App\Services\LeadListPeriodService::prepare([row(1,'2026-09-23 09:00:00'),row(2,'2026-09-23 09:00:00')], $now);
    check(array_column($ties['rows'],'id') === [2,1], 'Deterministic ties');
    echo "lead_list_period_grouping_test: ok\n";
}
