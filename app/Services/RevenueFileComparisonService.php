<?php
namespace App\Services;
use PDO;
use RuntimeException;
use Throwable;
use App\Services\RevenueReportingService;
use App\Services\CustomerExternalMappingService;

final class RevenueFileComparisonService
{
    public static function revenueCheckDirectory(): string
    {
        $configured = trim((string)($_ENV['REVENUE_ADDRESS_IMPORT_DIR'] ?? getenv('REVENUE_ADDRESS_IMPORT_DIR') ?: ''));
        if ($configured !== '') { return rtrim($configured, '/\\'); }
        return dirname(__DIR__, 2) . '/import/import_adressen';
    }

    public static function revenueCheckFiles(string $directory): array
    {
        if (!is_dir($directory)) { return []; }
        $files = glob($directory . '/*.{sql,SQL,csv,CSV}', GLOB_BRACE) ?: [];
        $files = array_values(array_filter($files, static fn(string $file): bool => is_file($file) && filesize($file) > 0));
        usort($files, static fn(string $a, string $b): int => ((int)filemtime($b) <=> (int)filemtime($a)) ?: strnatcasecmp(basename($a), basename($b)));
        return $files;
    }

    public static function revenueCheckDbSummary(PDO $pdo, string $from, string $exclusiveTo, ?array $tenantScope = null): array
    {
        $stmt = $pdo->prepare('SELECT DATE_FORMAT(period_month, "%Y-%m") AS period_key, COUNT(*) AS row_count, COALESCE(SUM(revenue),0) AS revenue, COALESCE(SUM(costs),0) AS costs, COALESCE(SUM(contribution_margin),0) AS margin FROM revenue_facts rf WHERE period_month >= :from AND period_month < :to'.($tenantScope !== null ? ' AND '.$tenantScope['where'] : '').' GROUP BY DATE_FORMAT(period_month, "%Y-%m") ORDER BY period_key');
        $stmt->execute([':from'=>$from, ':to'=>$exclusiveTo] + ($tenantScope['params'] ?? []));
        $rows = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $rows[(string)$row['period_key']] = [
                'count'=>(int)$row['row_count'],
                'revenue'=>(float)$row['revenue'],
                'costs'=>(float)$row['costs'],
                'margin'=>(float)$row['margin'],
            ];
        }
        return $rows;
    }

    public static function revenueCheckFileSummary(string $file, string $from, string $exclusiveTo): array
    {
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        try {
            return $extension === 'sql'
                ? self::revenueCheckSqlFileSummary($file, $from, $exclusiveTo)
                : self::revenueCheckCsvFileSummary($file, $from, $exclusiveTo);
        } catch (Throwable $e) {
            return ['rows'=>[], 'total'=>self::emptyRevenueCheckBucket(), 'read'=>0, 'skipped'=>0, 'malformed'=>0, 'error'=>$e->getMessage()];
        }
    }

    public static function revenueCheckSqlFileSummary(string $file, string $from, string $exclusiveTo): array
    {
        $handle = fopen($file, 'rb');
        if (!$handle) { throw new RuntimeException('Datei konnte nicht geöffnet werden.'); }
        $columns = [];
        $index = [];
        $rows = [];
        $read = 0;
        $skipped = 0;
        $malformed = 0;
        try {
            while (($line = fgets($handle)) !== false) {
                if (str_starts_with($line, 'INSERT INTO ')) {
                    $columns = self::parseRevenueSqlColumns($line);
                    $index = array_flip($columns);
                    continue;
                }
                if ($columns === [] || !str_starts_with(ltrim($line), '(')) { continue; }
                $values = self::parseRevenueSqlTuple($line);
                if ($values === null || count($values) !== count($columns)) { $malformed++; continue; }
                $record = static function (string $name) use ($values, $index): string {
                    $position = $index[$name] ?? null;
                    return $position === null ? '' : (string)($values[$position] ?? '');
                };
                $date = $record('S_DATE');
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $malformed++; continue; }
                $read++;
                if ($date < $from || $date >= $exclusiveTo) { $skipped++; continue; }
                self::addRevenueCheckRow($rows, $date, [
                    'revenue'=>(float)$record('S_TOTAL_SALES'),
                    'costs'=>(float)$record('S_TOTAL_COSTS'),
                    'margin'=>(float)$record('S_CONTRIBUTIONMARGIN'),
                ]);
            }
        } finally {
            fclose($handle);
        }
        return ['rows'=>$rows, 'total'=>self::sumRevenueCheckBuckets($rows), 'read'=>$read, 'skipped'=>$skipped, 'malformed'=>$malformed, 'error'=>''];
    }

    public static function revenueCheckCsvFileSummary(string $file, string $from, string $exclusiveTo): array
    {
        $handle = fopen($file, 'rb');
        if (!$handle) { throw new RuntimeException('Datei konnte nicht geöffnet werden.'); }
        $rows = [];
        $read = 0;
        $skipped = 0;
        $malformed = 0;
        try {
            $header = fgetcsv($handle, 0, ',', '"', '\\') ?: [];
            $header = array_map(static fn(mixed $value): string => trim((string)$value, "\xEF\xBB\xBF \t\r\n"), $header);
            $index = array_flip($header);
            $tailHeaders = ['S_DISPATCHER','S_CONTRIBUTIONMARGIN','S_TOTAL_COSTS','S_TOTAL_SALES','S_CONTRIBUTIONMARGIN_PERCENT','S_TEAM','S_DATE','S_CUSTOMERNO','S_KUNDE','S_UMSATZ_ID','S_ID_TRANSLOGICA_ADR','S_SOURCE','S_ID_SHIPPINGNET_ADR','S_DATEMONTH'];
            while (($line = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
                if ($line === [null] || (count($line) === 1 && trim((string)$line[0]) === '')) { continue; }
                $record = [];
                if (isset($index['S_DATE'])) {
                    foreach ($header as $i => $name) { $record[(string)$name] = (string)($line[$i] ?? ''); }
                } elseif (count($line) >= count($tailHeaders)) {
                    $tail = array_slice($line, -count($tailHeaders));
                    foreach ($tailHeaders as $i => $name) { $record[$name] = (string)($tail[$i] ?? ''); }
                } else {
                    $malformed++;
                    continue;
                }
                $date = (string)($record['S_DATE'] ?? '');
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $malformed++; continue; }
                $read++;
                if ($date < $from || $date >= $exclusiveTo) { $skipped++; continue; }
                self::addRevenueCheckRow($rows, $date, [
                    'revenue'=>(float)str_replace(',', '.', (string)($record['S_TOTAL_SALES'] ?? '0')),
                    'costs'=>(float)str_replace(',', '.', (string)($record['S_TOTAL_COSTS'] ?? '0')),
                    'margin'=>(float)str_replace(',', '.', (string)($record['S_CONTRIBUTIONMARGIN'] ?? '0')),
                ]);
            }
        } finally {
            fclose($handle);
        }
        return ['rows'=>$rows, 'total'=>self::sumRevenueCheckBuckets($rows), 'read'=>$read, 'skipped'=>$skipped, 'malformed'=>$malformed, 'error'=>''];
    }

    public static function parseRevenueSqlColumns(string $line): array
    {
        if (!preg_match('/\((.*)\)\s+VALUES\s*$/i', trim($line), $match)) { return []; }
        return array_map(static fn(string $column): string => trim($column, " \t\r\n[]`\""), explode(',', $match[1]));
    }

    public static function parseRevenueSqlTuple(string $line): ?array
    {
        $line = rtrim(trim($line), ",;\r\n\t ");
        if ($line === '' || $line[0] !== '(' || substr($line, -1) !== ')') { return null; }
        $inner = substr($line, 1, -1);
        $values = [];
        $token = '';
        $inString = false;
        $length = strlen($inner);
        for ($i = 0; $i < $length; $i++) {
            $char = $inner[$i];
            if ($inString) {
                if ($char === "'") {
                    if ($i + 1 < $length && $inner[$i + 1] === "'") { $token .= "''"; $i++; continue; }
                    $inString = false;
                }
                $token .= $char;
                continue;
            }
            if ($char === "'") { $inString = true; $token .= $char; continue; }
            if ($char === ',') { $values[] = self::decodeRevenueSqlValue($token); $token = ''; continue; }
            $token .= $char;
        }
        if ($inString) { return null; }
        $values[] = self::decodeRevenueSqlValue($token);
        return $values;
    }

    public static function decodeRevenueSqlValue(string $token): string
    {
        $token = trim($token);
        if ($token === '' || strcasecmp($token, 'NULL') === 0) { return ''; }
        if ((str_starts_with($token, "N'") || str_starts_with($token, "n'")) && str_ends_with($token, "'")) { return str_replace("''", "'", substr($token, 2, -1)); }
        if (str_starts_with($token, "'") && str_ends_with($token, "'")) { return str_replace("''", "'", substr($token, 1, -1)); }
        return $token;
    }

    public static function addRevenueCheckRow(array &$rows, string $date, array $values): void
    {
        $period = substr($date, 0, 7);
        $rows[$period] ??= self::emptyRevenueCheckBucket();
        $rows[$period]['count']++;
        $rows[$period]['revenue'] += (float)$values['revenue'];
        $rows[$period]['costs'] += (float)$values['costs'];
        $rows[$period]['margin'] += (float)$values['margin'];
    }

    public static function emptyRevenueCheckBucket(): array
    {
        return ['count'=>0, 'revenue'=>0.0, 'costs'=>0.0, 'margin'=>0.0];
    }

    public static function sumRevenueCheckBuckets(array $rows): array
    {
        $total = self::emptyRevenueCheckBucket();
        foreach ($rows as $row) {
            $total['count'] += (int)($row['count'] ?? 0);
            $total['revenue'] += (float)($row['revenue'] ?? 0);
            $total['costs'] += (float)($row['costs'] ?? 0);
            $total['margin'] += (float)($row['margin'] ?? 0);
        }
        return $total;
    }

}
