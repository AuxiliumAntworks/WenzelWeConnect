<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/** Compare business content, excluding save timestamps and integration bookkeeping. */
final class LeadChangeSnapshotService
{
    public static function snapshot(PDO $pdo, int $leadId): array
    {
        $stmt = $pdo->prepare('SELECT * FROM leads WHERE id=?');
        $stmt->execute([$leadId]);
        $lead = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$lead) return [];
        $fields = ['customer_id','customer_address_id','customer_contact_id','offer_id','tender_id','responsible_user_id',
            'parent_lead_id','lead_type_code','status_code','subject','description','result_text','start_at','end_at',
            'follow_up_at','location','is_teams_meeting','expected_revenue','expected_revenue_period','offer_types_json',
            'pdf_page_break_after_attendees','metadata_json'];
        $snapshot = ['lead'=>self::values($lead, $fields)];
        $tables = [
            'lead_attendees'=>['attendee_type','reference_id','display_name','email'],
            'lead_contacts'=>['customer_contact_id','sort_order'],
            'lead_entries'=>['id','entry_text','result_code','follow_up_at'],
            'lead_entry_comments'=>['id','lead_entry_id','comment_text'],
            'lead_documents'=>['id','original_name','storage_path'],
        ];
        foreach ($tables as $table=>$columns) {
            $rows = [];
            if (DatabaseSchema::tableExists($pdo, $table)) {
                $stmt = $pdo->prepare('SELECT * FROM '.$table.' WHERE lead_id=?');
                $stmt->execute([$leadId]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $rows[] = self::values($row, $columns);
            }
            usort($rows, static fn(array $a, array $b): int => strcmp(json_encode($a), json_encode($b)));
            $snapshot[$table] = $rows;
        }
        return $snapshot;
    }

    public static function changed(PDO $pdo, int $leadId, array $before): bool
    {
        return $before !== self::snapshot($pdo, $leadId);
    }

    private static function values(array $row, array $fields): array
    {
        $result = [];
        foreach ($fields as $field) {
            $value = trim(str_replace(["\r\n", "\r"], "\n", (string)($row[$field] ?? '')));
            if (str_ends_with($field, '_id') || in_array($field, ['id','reference_id','is_teams_meeting','pdf_page_break_after_attendees'], true)) $value = (string)(int)$value;
            if ($field === 'email') $value = mb_strtolower($value);
            if ($field === 'expected_revenue' && $value !== '') $value = number_format((float)$value, 2, '.', '');
            if ($field === 'offer_types_json') {
                $types = json_decode($value, true) ?: [];
                sort($types);
                $value = json_encode(array_values(array_unique($types)));
            }
            if ($field === 'metadata_json') $value = json_decode($value, true) ?: [];
            if ($field === 'description') $value = LeadContentService::text($value);
            if (in_array($field, ['result_text','entry_text','comment_text'], true)) {
                $editor = json_decode($value, true);
                if (is_array($editor) && isset($editor['blocks']) && is_array($editor['blocks'])) {
                    // Editor.js regenerates time/version/block IDs even when the content is unchanged.
                    $blocks = [];
                    foreach ($editor['blocks'] as $block) {
                        if (is_array($block)) unset($block['id']);
                        $blocks[] = $block;
                    }
                    $value = $blocks;
                }
            }
            $result[$field] = $value;
        }
        return $result;
    }
}
