<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;

/** Current outcomes grouped by offer date and enabled document block kinds. */
final class OfferTypeStatisticsService
{
    public const CATEGORIES = [
        'freight_spot'=>'Tagespreisofferte', 'sea_freight'=>'Seefracht',
        'intermodal_route'=>'Intermodal', 'warehouse_logistics'=>'Lagerlogistik',
        'general'=>'Allgemein / Straße',
    ];
    public const STATUSES = ['accepted'=>'Angenommen', 'rejected'=>'Abgelehnt', 'open'=>'Offen', 'expired'=>'Abgelaufen', 'cancelled'=>'Storniert', 'other'=>'Sonstige / archiviert'];

    public static function presets(?int $selectedYear = null): array
    {
        $year = (int)(new DateTimeImmutable('today', new DateTimeZone('Europe/Vienna')))->format('Y');
        $selectedYear ??= $year;
        $ranges = [
            'previous_year'=>['Vorjahr', $year - 1, '01-01', '12-31', 'year'],
            'current_year'=>['Aktuelles Jahr', $year, '01-01', '12-31', 'year'],
            'full_year'=>['Ganzes Jahr', $selectedYear, '01-01', '12-31', 'year'],
            'q1'=>['Q1', $selectedYear, '01-01', '03-31', 'quarter'],
            'q2'=>['Q2', $selectedYear, '04-01', '06-30', 'quarter'],
            'q3'=>['Q3', $selectedYear, '07-01', '09-30', 'quarter'],
            'q4'=>['Q4', $selectedYear, '10-01', '12-31', 'quarter'],
            'h1'=>['1. HJ', $selectedYear, '01-01', '06-30', 'custom'],
            'h2'=>['2. HJ', $selectedYear, '07-01', '12-31', 'custom'],
        ];
        $presets = [];
        foreach ($ranges as $key=>[$label, $rangeYear, $from, $to, $period]) {
            $presets[$key] = ['label'=>$label, 'from'=>$rangeYear.'-'.$from, 'to'=>$rangeYear.'-'.$to, 'period'=>$period];
        }
        return $presets;
    }

    public static function selection(array $input): array
    {
        $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Vienna'));
        if (array_key_exists('preset', $input)) {
            $key = $input['preset'];
            if (!is_string($key) || !isset(self::presets()[$key])) {
                throw new InvalidArgumentException('Bitte eine gültige Zeitraum-Vorauswahl wählen.');
            }
            $baseInput = $input;
            unset($baseInput['preset']);
            $yearButton = in_array($key, ['previous_year','current_year'], true);
            try {
                $base = self::selection($baseInput);
            } catch (InvalidArgumentException $e) {
                if (!$yearButton) { throw $e; }
                $base = self::selection([]);
            }
            $selectedYear = (int)substr($base['from'], 0, 4);
            $presets = self::presets($selectedYear);
            if ($yearButton) {
                $targetYear = (int)substr($presets[$key]['from'], 0, 4);
                $part = 'full_year';
                foreach ($presets as $partKey=>$range) {
                    if (!in_array($partKey, ['previous_year','current_year'], true)
                        && $base['from'] === $range['from'] && $base['to'] === $range['to']) {
                        $part = $partKey;
                        break;
                    }
                }
                $range = self::presets($targetYear)[$part];
            } else {
                $range = $presets[$key];
            }
            $input = array_replace($input, $range);
        }

        $period = $input['period'] ?? (isset($input['from']) || isset($input['to']) ? 'custom' : 'year');
        if (!is_string($period) || !in_array($period, ['custom','month','quarter','year'], true)) {
            throw new InvalidArgumentException('Bitte einen gültigen Zeitraumtyp auswählen.');
        }
        $dates = CommercialStatusAnalysisService::selection('offers', [
            'from'=>$input['from'] ?? $today->format('Y-01-01'),
            'to'=>$period === 'custom' ? ($input['to'] ?? $today->format('Y-12-31')) : ($input['from'] ?? $today->format('Y-01-01')),
        ]);
        $from = new DateTimeImmutable($dates['from']);
        if ($period !== 'custom') {
            $month = (int)$from->format('n');
            $startMonth = match ($period) { 'year'=>1, 'quarter'=>1 + 3 * intdiv($month - 1, 3), default=>$month };
            $from = $from->setDate((int)$from->format('Y'), $startMonth, 1);
            $end = $from->modify(match ($period) { 'year'=>'+1 year', 'quarter'=>'+3 months', default=>'+1 month' });
            $dates = CommercialStatusAnalysisService::selection('offers', ['from'=>$from->format('Y-m-d'), 'to'=>$end->modify('-1 day')->format('Y-m-d')]);
        }
        // Bound chart size and reporting work while permitting multi-year comparisons.
        if (new DateTimeImmutable($dates['end']) > $from->modify('+10 years')) {
            throw new InvalidArgumentException('Bitte höchstens zehn Jahre pro Auswertung auswählen.');
        }
        $selection = ['period'=>$period, 'from'=>$dates['from'], 'to'=>$dates['to'], 'end'=>$dates['end']];
        foreach (['created_by','customer_id'] as $field) {
            $value = $input[$field] ?? '';
            if ((!is_string($value) && !is_int($value)) || ($value !== '' && (!ctype_digit((string)$value) || (int)$value < 1 || strlen((string)$value) > 10))) {
                throw new InvalidArgumentException('Bitte gültige Sachbearbeiter- und Kundenfilter auswählen.');
            }
            $selection[$field] = $value === '' ? '' : (string)(int)$value;
        }
        return $selection;
    }

    public static function options(PDO $pdo): array
    {
        // Include inactive people and customers if they still have offers.
        return [
            'created_by'=>$pdo->query('SELECT DISTINCT u.id,u.name FROM users u JOIN offers o ON o.created_by=u.id ORDER BY u.name,u.id')->fetchAll(PDO::FETCH_ASSOC),
            'customer_id'=>$pdo->query('SELECT DISTINCT c.id,c.name FROM customers c JOIN offers o ON o.customer_id=c.id ORDER BY c.name,c.id')->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    public static function report(PDO $pdo, array $input): array
    {
        $selection = self::selection($input);
        $where = 'o.offer_date >= :start AND o.offer_date < :end';
        $params = [':start'=>$selection['from'], ':end'=>$selection['end']];
        if (DatabaseSchema::hasColumn($pdo, 'offers', 'hidden_at')) { $where .= ' AND o.hidden_at IS NULL'; }
        foreach (['created_by','customer_id'] as $field) {
            if ($selection[$field] !== '') { $where .= " AND o.$field=:$field"; $params[':'.$field] = (int)$selection[$field]; }
        }
        // Select only classification metadata; never fetch large block contents or data_json.
        // The library aliases and group fallback match OfferShowDataService.
        $query = $pdo->prepare("SELECT o.id,o.offer_date,o.status,o.sent_at,
            COALESCE(NULLIF(o.rejection_reason_label,''),r.label,'Ohne Angabe') AS reason,
            b.block_code,b.title,COALESCE(NULLIF(b.group_code,''),NULLIF(l.group_code,'')) AS group_code,
            l.code AS library_code,l.name AS library_name,l.block_type,l.config_json,l.group_code AS library_group_code
            FROM offers o
            LEFT JOIN offer_rejection_reasons r ON r.id=o.rejection_reason_id
            LEFT JOIN offer_block_instances b ON b.offer_id=o.id AND b.is_enabled=1
            LEFT JOIN offer_blocks l ON l.id=b.block_id
            WHERE $where ORDER BY o.id,b.id");
        $query->execute($params);
        $report = ['total'=>0, 'assignments'=>0, 'multiple'=>0, 'totals'=>self::emptyCounts(), 'categories'=>[], 'months'=>[]];
        foreach (self::CATEGORIES as $key=>$label) { $report['categories'][$key] = self::emptyCounts() + ['label'=>$label, 'reasons'=>[]]; }
        $month = (new DateTimeImmutable($selection['from']))->modify('first day of this month');
        while ($month->format('Y-m-d') < $selection['end']) {
            $report['months'][$month->format('Y-m')] = array_fill_keys(array_keys(self::CATEGORIES), self::emptyCounts());
            $month = $month->modify('+1 month');
        }
        $offer = null;
        $kinds = [];
        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            if ($offer !== null && (int)$offer['id'] !== (int)$row['id']) {
                self::addOffer($report, $offer, $kinds);
                $kinds = [];
            }
            $offer = $row;
            $kind = OfferBlockEditorRegistry::kind($row);
            if (isset(self::CATEGORIES[$kind])) { $kinds[$kind] = true; }
        }
        if ($offer !== null) { self::addOffer($report, $offer, $kinds); }
        foreach ($report['categories'] as &$category) { arsort($category['reasons']); }
        unset($category);
        return $report;
    }

    /** Always show the complete calendar year of the selected start date. */
    public static function yearlyTrend(PDO $pdo, array $input): array
    {
        $selection = self::selection($input);
        $year = substr($selection['from'], 0, 4);
        $annual = self::report($pdo, array_replace($selection, [
            'period'=>'year', 'from'=>$year.'-01-01', 'to'=>$year.'-12-31',
        ]));
        return ['year'=>$year, 'months'=>$annual['months']];
    }

    public static function rate(array $counts, bool $sent = false): ?float
    {
        $denominator = $sent ? $counts['sent'] : $counts['accepted'] + $counts['rejected'];
        return $denominator > 0 ? 100 * $counts['accepted'] / $denominator : null;
    }

    private static function emptyCounts(): array
    {
        return ['total'=>0, 'sent'=>0] + array_fill_keys(array_keys(self::STATUSES), 0);
    }

    private static function addOffer(array &$report, array $offer, array $kinds): void
    {
        $kinds = $kinds ?: ['general'=>true];
        $status = OfferStatusService::key((string)$offer['status']);
        $knownOpen = ['draft','created','review','approval_pending','approved','sent','delivered','downloaded','viewed','change_requested','calculation'];
        $bucket = isset(self::STATUSES[$status]) ? $status : (in_array($status, $knownOpen, true) ? 'open' : 'other');
        $sent = $offer['sent_at'] !== null && trim((string)$offer['sent_at']) !== '';
        $increment = static function(array &$counts) use ($bucket, $sent): void {
            ++$counts['total']; ++$counts[$bucket]; $counts['sent'] += (int)$sent;
        };
        ++$report['total'];
        $report['assignments'] += count($kinds);
        $report['multiple'] += (int)(count($kinds) > 1);
        $increment($report['totals']);
        foreach (array_keys($kinds) as $kind) {
            $increment($report['categories'][$kind]);
            $increment($report['months'][substr((string)$offer['offer_date'], 0, 7)][$kind]);
            if ($bucket === 'rejected') {
                $reason = trim((string)$offer['reason']) ?: 'Ohne Angabe';
                $report['categories'][$kind]['reasons'][$reason] = ($report['categories'][$kind]['reasons'][$reason] ?? 0) + 1;
            }
        }
    }
}
