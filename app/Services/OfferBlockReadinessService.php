<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

/** Checks the existing block, editor and template-set schema without modifying it. */
final class OfferBlockReadinessService
{
    public static function blocks(PDO $pdo): bool {
        try {
            foreach (['offer_block_categories','offer_blocks','offer_block_instances','offer_locations','offer_surcharge_types','wenzel_contact_departments','wenzel_contacts','offer_contact_assignments'] as $table) {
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

    public static function editor(PDO $pdo): bool {
        try {
            $stmt = $pdo->query("SHOW TABLES LIKE " . $pdo->quote('offer_block_groups'));
            if (!$stmt || !$stmt->fetchColumn()) {
                return false;
            }

            foreach ([
                'offer_blocks' => ['group_code','default_display_number'],
                'offer_block_instances' => ['group_code','display_number','document_sort_order','edit_status','required_hint'],
            ] as $table => $columns) {
                foreach ($columns as $column) {
                    $stmt = $pdo->query("SHOW COLUMNS FROM {$table} LIKE " . $pdo->quote($column));
                    if (!$stmt || !$stmt->fetchColumn()) {
                        return false;
                    }
                }
            }

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public static function templates(PDO $pdo): bool {
        try {
            foreach (['offer_block_template_sets', 'offer_block_template_items'] as $table) {
                $stmt = $pdo->query('SHOW TABLES LIKE '.$pdo->quote($table));
                if (!$stmt || !$stmt->fetchColumn()) { return false; }
            }
            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
