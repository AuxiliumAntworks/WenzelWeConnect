<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferBlockSectorService
{
    public static function options(PDO $pdo): array {
        $fallback = [
            ['code'=>'basis','name'=>'Basis','sort_order'=>5],
            ['code'=>'general','name'=>'Allgemein','sort_order'=>10],
            ['code'=>'road','name'=>'Straße','sort_order'=>20],
            ['code'=>'rail','name'=>'Schiene','sort_order'=>30],
            ['code'=>'sea','name'=>'Schiff','sort_order'=>40],
            ['code'=>'air','name'=>'Flug','sort_order'=>50],
            ['code'=>'warehouse','name'=>'Lager','sort_order'=>60],
        ];
        try {
            if (OfferBlockSectorSchemaService::tableExists($pdo, 'offer_block_sectors')) {
                $stmt = $pdo->query('SELECT code, name, sort_order FROM offer_block_sectors WHERE is_active=1 ORDER BY sort_order, name');
                $rows = $stmt ? $stmt->fetchAll() : [];
                return $rows ?: $fallback;
            }
        } catch (Throwable) {}
        return $fallback;
    }

    public static function codeFromName(string $name): string {
        $name = trim($name);
        if ($name === '') { return ''; }
        $map = ['ä'=>'ae','ö'=>'oe','ü'=>'ue','Ä'=>'ae','Ö'=>'oe','Ü'=>'ue','ß'=>'ss'];
        $code = strtr($name, $map);
        $code = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $code) ?: '');
        $code = trim($code, '_');
        return substr($code !== '' ? $code : 'sector', 0, 80);
    }

    public static function name(PDO $pdo, ?string $code): string {
        return self::nameFromOptions(self::options($pdo), $code);
    }

    public static function codes(PDO $pdo, int $blockId, ?string $fallback = 'general'): array {
        $codes = [];
        try {
            if ($blockId > 0 && OfferBlockSectorSchemaService::tableExists($pdo, 'offer_block_sector_map')) {
                $stmt = $pdo->prepare('SELECT sector_code FROM offer_block_sector_map WHERE block_id=:block_id ORDER BY sort_order, sector_code');
                $stmt->execute([':block_id' => $blockId]);
                foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $code) {
                    $code = trim((string)$code);
                    if ($code !== '' && !in_array($code, $codes, true)) { $codes[] = $code; }
                }
            }
        } catch (Throwable) {}
        $fallback = trim((string)$fallback);
        if (!$codes && $fallback !== '') { $codes[] = $fallback; }
        if (!$codes) { $codes[] = 'general'; }
        return $codes;
    }

    public static function namesForCodes(PDO $pdo, array $codes): string {
        $names = [];
        foreach ($codes as $code) {
            $name = self::name($pdo, (string)$code);
            if ($name !== '' && !in_array($name, $names, true)) { $names[] = $name; }
        }
        return implode(', ', $names);
    }

    public static function namesForBlock(PDO $pdo, array $block): string {
        $id = (int)($block['id'] ?? 0);
        $fallback = (string)($block['sector_code'] ?? 'general');
        return self::namesForCodes($pdo, self::codes($pdo, $id, $fallback));
    }

    public static function saveCodes(PDO $pdo, int $blockId, array $codes, ?string $fallback = 'general'): string {
        $valid = [];
        foreach (self::options($pdo) as $sector) { $valid[(string)$sector['code']] = true; }
        $clean = [];
        foreach ($codes as $code) {
            $code = trim((string)$code);
            if ($code !== '' && isset($valid[$code]) && !in_array($code, $clean, true)) { $clean[] = $code; }
        }
        $fallback = trim((string)$fallback);
        if (!$clean && $fallback !== '' && isset($valid[$fallback])) { $clean[] = $fallback; }
        if (!$clean) { $clean[] = 'general'; }
        // Basis denotes offer-wide content, including in the legacy single-sector column.
        if (in_array('basis', $clean, true)) {
            $clean = array_merge(['basis'], array_values(array_diff($clean, ['basis'])));
        }
        if ($blockId <= 0) { return $clean[0]; }
        try {
            if (OfferBlockSectorSchemaService::tableExists($pdo, 'offer_block_sector_map')) {
                $pdo->prepare('DELETE FROM offer_block_sector_map WHERE block_id=:block_id')->execute([':block_id'=>$blockId]);
                $ins = $pdo->prepare('INSERT INTO offer_block_sector_map (block_id, sector_code, sort_order, created_at, updated_at) VALUES (:block_id, :sector_code, :sort_order, NOW(), NOW())');
                $pos = 10;
                foreach ($clean as $code) {
                    $ins->execute([':block_id'=>$blockId, ':sector_code'=>$code, ':sort_order'=>$pos]);
                    $pos += 10;
                }
            }
            if (OfferBlockSectorSchemaService::hasLegacyColumn($pdo)) {
                $pdo->prepare('UPDATE offer_blocks SET sector_code=:sector_code WHERE id=:id')->execute([':sector_code'=>$clean[0], ':id'=>$blockId]);
            }
        } catch (Throwable) {}
        return $clean[0];
    }

    /** Prepared labels for catalog, templates and the offer picker. */
    public static function forBlocks(PDO $pdo, array $blocks): array
    {
        $options = self::options($pdo);
        $result = [];
        foreach ($blocks as $block) {
            $id = (int)($block['id'] ?? 0);
            $codes = self::codes($pdo, $id, (string)($block['sector_code'] ?? 'general'));
            $names = [];
            foreach ($codes as $code) { $names[] = self::nameFromOptions($options, $code); }
            $label = implode(', ', array_values(array_unique(array_filter($names, static fn(string $name): bool => $name !== ''))));
            // The offer picker historically trims names and drops "0", unlike catalog labels.
            $pickerNames = array_values(array_unique(array_filter(array_map('trim', $names))));
            $result[$id] = [
                'codes' => $codes,
                'label' => $label,
                'picker_label' => $pickerNames ? implode(', ', $pickerNames) : trim((string)($block['sector_name'] ?? 'Allgemein')),
            ];
        }
        return $result;
    }

    private static function nameFromOptions(array $options, ?string $code): string
    {
        $code = trim((string)$code);
        foreach ($options as $sector) {
            if ((string)$sector['code'] === $code) { return (string)$sector['name']; }
        }
        return $code !== '' ? $code : 'Allgemein';
    }
}
