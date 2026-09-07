<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class CooperationTemplateService
{
    public static function defaultTemplate(): string {
        return "Sehr geehrte Damen und Herren,\n\nauf Basis des angenommenen Angebots {offer_number} halten wir die nachfolgende Kooperationsvereinbarung fest. Die Leistungen, Konditionen und Rahmenbedingungen ergeben sich aus den folgenden Vereinbarungsbestandteilen.";
    }

    public static function ensureBlock(PDO $pdo): void {
        if (!DatabaseSchema::tableExists($pdo, 'offer_blocks') || !DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'default_data_json')) {
            return;
        }
        $stmt = $pdo->prepare("SELECT id, default_data_json FROM offer_blocks WHERE code='intro.signature' LIMIT 1");
        $stmt->execute();
        $row = $stmt->fetch();
        if (!$row) {
            return;
        }
        $data = [];
        if (!empty($row['default_data_json'])) {
            $decoded = json_decode((string)$row['default_data_json'], true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }
        if (trim((string)($data['cooperation_intro_template'] ?? '')) !== '') {
            return;
        }
        $data['cooperation_intro_template'] = OfferSettingStore::get($pdo, 'cooperation_intro_template', \App\Services\CooperationTemplateService::defaultTemplate());
        $pdo->prepare('UPDATE offer_blocks SET default_data_json=:default_data_json, updated_at=NOW() WHERE id=:id')->execute([
            ':default_data_json' => json_encode($data, JSON_UNESCAPED_UNICODE),
            ':id' => (int)$row['id'],
        ]);
    }

    public static function fromBlock(PDO $pdo): string {
        $fallback = OfferSettingStore::get($pdo, 'cooperation_intro_template', \App\Services\CooperationTemplateService::defaultTemplate());
        try {
            if (!DatabaseSchema::tableExists($pdo, 'offer_blocks') || !DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'default_data_json')) {
                return $fallback;
            }
            $deletedFilter = DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'deleted_at') ? ' AND deleted_at IS NULL' : '';
            $stmt = $pdo->query("SELECT default_data_json FROM offer_blocks WHERE (code='intro.signature' OR group_code='intro' OR block_type='intro_text')" . $deletedFilter . " ORDER BY CASE WHEN code='intro.signature' THEN 0 WHEN group_code='intro' THEN 1 ELSE 2 END, sort_order, id LIMIT 1");
            $raw = $stmt ? (string)($stmt->fetchColumn() ?: '') : '';
            if ($raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded) && trim((string)($decoded['cooperation_intro_template'] ?? '')) !== '') {
                    return (string)$decoded['cooperation_intro_template'];
                }
            }
        } catch (Throwable $e) {
            return $fallback;
        }
        return $fallback;
    }

    public static function intro(PDO $pdo, array $offer): string {
        $tpl = \App\Services\CooperationTemplateService::fromBlock($pdo);
        return strtr($tpl, [
            '{offer_number}' => (string)($offer['offer_number'] ?? ''),
            '{customer_name}' => (string)($offer['customer_name'] ?? ''),
            '{offer_title}' => (string)($offer['title'] ?? ''),
        ]);
    }
}
