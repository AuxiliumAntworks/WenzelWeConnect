<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/** Read hints only for the customer and address candidates authorized by the caller. */
final class OfferAddressScheduleService
{
    public static function hints(PDO $pdo, int $customerId, array $addresses): array
    {
        if ($customerId <= 0) { return []; }
        $hints = [];
        foreach (['customers', 'customer_addresses'] as $table) {
            $ids = $table === 'customers' ? [$customerId] : array_values(array_filter(array_map('intval', array_column($addresses, 'id'))));
            if (!$ids) { continue; }
            $columns = ['id'];
            foreach (['default_loading_schedule_json', 'default_loading_time_from', 'default_loading_time_to', 'default_loading_note'] as $column) {
                if (DatabaseSchema::hasColumn($pdo, $table, $column)) { $columns[] = $column; }
            }
            if (count($columns) === 1) { continue; }
            $params = $ids;
            $sql = 'SELECT '.implode(',', $columns).' FROM '.$table.' WHERE id IN ('.implode(',', array_fill(0, count($ids), '?')).')';
            if ($table === 'customer_addresses') { $sql .= ' AND customer_id=?'; $params[] = $customerId; }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $hints[$table === 'customers' ? 0 : (int)$row['id']] = self::summary($row);
            }
        }
        return $hints;
    }

    public static function summary(array $row): string
    {
        $schedule = LoadingScheduleService::normalize($row['default_loading_schedule_json'] ?? '', (string)($row['default_loading_time_from'] ?? ''), (string)($row['default_loading_time_to'] ?? ''));
        $lines = [];
        foreach (LoadingScheduleService::days() as $day => $label) {
            if (empty($schedule[$day])) { continue; }
            $windows = array_map(static fn(array $window): string => $window['from'].'–'.$window['to'], $schedule[$day]);
            $lines[] = $label.': '.implode(', ', $windows).' Uhr';
        }
        $note = trim(\editorjs_plain_text((string)($row['default_loading_note'] ?? '')));
        if ($note !== '') { $lines[] = $note; }
        return implode("\n", $lines);
    }
}
