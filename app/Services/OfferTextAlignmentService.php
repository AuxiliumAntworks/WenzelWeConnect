<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Audit;
use Throwable;

final class OfferTextAlignmentService
{
    public static function justifyAll(?int $userId): array
    {
        $blocks = self::applyToDefaultBlocks(null, 'justify', $userId);
        $instances = self::applyToExistingInstances(null, 'justify', $userId);
        Audit::log('offer.text_align.bulk_justify', $userId, 'offer_text_settings', 'bulk', ['blocks'=>$blocks,'instances'=>$instances]);
        return ['blocks'=>$blocks, 'instances'=>$instances];
    }

    public static function options(): array {
        return [
            'left' => 'Linksbündig',
            'justify' => 'Blocksatz',
            'center' => 'Zentriert',
            'right' => 'Rechtsbündig',
        ];
    }

    public static function normalize(?string $align): string {
        $align = trim((string)$align);
        return array_key_exists($align, self::options()) ? $align : 'left';
    }

    public static function applyToDefaultBlocks(?int $blockId, string $align, ?int $userId): int {
        $align = self::normalize($align);
        try { $pdo = Database::pdo(); } catch (Throwable) { return 0; }
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_blocks')) { return 0; }
        $where = $blockId ? ' WHERE id=:id' : '';
        $stmt = $pdo->prepare('SELECT id, default_data_json FROM offer_blocks'.$where);
        $stmt->execute($blockId ? [':id'=>(int)$blockId] : []);
        $rows = $stmt->fetchAll();
        $count = 0;
        foreach ($rows as $row) {
            $data = [];
            if (!empty($row['default_data_json'])) {
                $decoded = json_decode((string)$row['default_data_json'], true);
                if (is_array($decoded)) { $data = $decoded; }
            }
            $data['text_align'] = $align;
            $set = ['default_data_json=:data', 'updated_by=:updated_by', 'updated_at=NOW()'];
            $params = [':data'=>json_encode($data, JSON_UNESCAPED_UNICODE), ':updated_by'=>$userId, ':id'=>(int)$row['id']];
            if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks', 'default_text_align')) {
                $set[] = 'default_text_align=:align';
                $params[':align'] = $align;
            }
            $upd = $pdo->prepare('UPDATE offer_blocks SET '.implode(', ', $set).' WHERE id=:id');
            $upd->execute($params);
            $count += $upd->rowCount() >= 0 ? 1 : 0;
        }
        return $count;
    }

    public static function applyToExistingInstances(?int $blockId, string $align, ?int $userId): int {
        $align = self::normalize($align);
        try { $pdo = Database::pdo(); } catch (Throwable) { return 0; }
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances')) { return 0; }
        $where = $blockId ? ' WHERE block_id=:block_id' : '';
        $stmt = $pdo->prepare('SELECT id, data_json FROM offer_block_instances'.$where);
        $stmt->execute($blockId ? [':block_id'=>(int)$blockId] : []);
        $rows = $stmt->fetchAll();
        $count = 0;
        foreach ($rows as $row) {
            $data = [];
            if (!empty($row['data_json'])) {
                $decoded = json_decode((string)$row['data_json'], true);
                if (is_array($decoded)) { $data = $decoded; }
            }
            $data['text_align'] = $align;
            $upd = $pdo->prepare('UPDATE offer_block_instances SET data_json=:data, updated_by=:updated_by, updated_at=NOW() WHERE id=:id');
            $upd->execute([':data'=>json_encode($data, JSON_UNESCAPED_UNICODE), ':updated_by'=>$userId, ':id'=>(int)$row['id']]);
            $count += $upd->rowCount() >= 0 ? 1 : 0;
        }
        return $count;
    }
}
