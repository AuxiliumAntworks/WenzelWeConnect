<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;
use PDO;

/** Explicit per-offer order, applied only to slots the user has moved. */
final class OfferManualOrder
{
    public static function rank(array $row): int
    {
        $data = json_decode((string)($row['data_json'] ?? '{}'), true);
        return max(0, (int)($data['offer_manual_order'] ?? 0));
    }

    public static function rows(array $rows): array
    {
        $slots = []; $manual = [];
        foreach ($rows as $index => $row) if (self::rank($row) > 0) {
            $slots[] = $index; $manual[] = $row;
        }
        usort($manual, static fn($a, $b) => [self::rank($a), (int)$a['id']] <=> [self::rank($b), (int)$b['id']]);
        foreach ($slots as $index => $slot) $rows[$slot] = $manual[$index];
        return $rows;
    }

    public static function units(array $units): array
    {
        $byId = [];
        foreach ($units as $unit) {
            $unit['children'] = self::rows($unit['children']);
            if (OfferContactBlockService::isGroup($unit['parent'])) {
                $signatures = []; $contacts = [];
                foreach ($unit['children'] as $child) {
                    if (OfferBlockEditorRegistry::kind($child) === 'acceptance_signature') $signatures[] = $child;
                    else $contacts[] = $child;
                }
                $unit['children'] = array_merge($contacts, $signatures);
            }
            $byId[(int)$unit['parent']['id']] = $unit;
        }
        return array_map(static fn($row) => $byId[(int)$row['id']], self::rows(array_column($units, 'parent')));
    }

    /** Front matter keeps its existing fixed document position. */
    public static function siblings(array $units, int $id): array
    {
        foreach ($units as $unit) {
            if ((int)$unit['parent']['id'] === $id) {
                if ($unit['area'] === 'front') return [];
                return array_column(array_values(array_filter($units, static fn($u) => $u['area'] !== 'front')), 'parent');
            }
            foreach ($unit['children'] as $child) if ((int)$child['id'] === $id) {
                if (!OfferContactBlockService::isGroup($unit['parent'])) return $unit['children'];
                if (OfferBlockEditorRegistry::kind($child) === 'acceptance_signature') return [];
                return array_values(array_filter($unit['children'], static fn(array $row): bool => OfferBlockEditorRegistry::kind($row) !== 'acceptance_signature'));
            }
        }
        throw new DomainException('Baustein gehört nicht zum aktiven Angebot.');
    }

    public static function directions(array $units): array
    {
        $result = [];
        foreach (OfferServiceGroupLayout::flatten($units) as $row) {
            $id = (int)$row['id']; $siblings = self::siblings($units, $id);
            $index = array_search($id, array_map('intval', array_column($siblings, 'id')), true);
            $result[$id] = ['up'=>$index !== false && $index > 0, 'down'=>$index !== false && $index < count($siblings)-1];
        }
        return $result;
    }

    /** Caller holds offer/row locks and commits together with the audit event. */
    public static function save(PDO $pdo, int $offer, int $actor, array $rows, ?array $ranks = null): void
    {
        $statement = $pdo->prepare('UPDATE offer_block_instances SET data_json=?,updated_by=?,updated_at=NOW() WHERE offer_id=? AND id=?');
        foreach ($rows as $index => $row) {
            $data = json_decode((string)($row['data_json'] ?: '{}'), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($data)) throw new DomainException('Ungültige Bausteindaten.');
            $data['offer_manual_order'] = $ranks[$index] ?? ($index+1)*10;
            $statement->execute([json_encode($data, JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE), $actor, $offer, (int)$row['id']]);
        }
    }

    public static function layout(PDO $pdo, ?int $tenant): OfferStructureLayout
    {
        if ($tenant !== null) return new OfferStructureLayout((new \App\Tenancy\TenantOfferStructureRules($pdo))->capture($tenant));
        $rules = array_column(OfferStructureService::defaultRules(), null, 'area_key');
        foreach ($pdo->query('SELECT * FROM offer_structure_rules WHERE is_active=1 ORDER BY sort_order,id')->fetchAll(PDO::FETCH_ASSOC) as $rule) $rules[(string)$rule['area_key']] = $rule;
        return new OfferStructureLayout(OfferStructureService::canonicalRules($rules));
    }

    public static function move(PDO $pdo, int $offer, int $actor, array $rows, array $input, ?int $tenant): array
    {
        $id = (int)($input['block_id'] ?? 0); $direction = (string)($input['direction'] ?? '');
        if (!in_array($direction, ['up','down'], true)) throw new DomainException('Ungültige Verschieberichtung.');
        $active = array_values(array_filter($rows, static fn($row) => (int)$row['is_enabled'] === 1));
        $siblings = self::siblings(self::layout($pdo, $tenant)->units($active), $id);
        $index = array_search($id, array_map('intval', array_column($siblings, 'id')), true);
        $next = $index === false ? -1 : $index + ($direction === 'up' ? -1 : 1);
        if (!isset($siblings[$next])) return ['block_id'=>$id, 'direction'=>$direction, 'moved'=>false];
        [$siblings[$index], $siblings[$next]] = [$siblings[$next], $siblings[$index]];
        self::save($pdo, $offer, $actor, $siblings);
        return ['block_id'=>$id, 'direction'=>$direction, 'moved'=>true];
    }

    /**
     * Mouse drop: same sibling scope and saved order as the arrows, but to any
     * position before/after a sibling. Groups only move among groups; offer-wide
     * units (front matter, terms, contacts) keep their existing arrow-only order.
     */
    public static function moveTo(PDO $pdo, int $offer, int $actor, array $rows, array $input, ?int $tenant): array
    {
        $id = (int)($input['block_id'] ?? 0); $target = (int)($input['target_id'] ?? 0); $position = (string)($input['position'] ?? '');
        if ($id <= 0 || $target <= 0 || $target === $id || !in_array($position, ['before','after'], true)) throw new DomainException('Ungültige Zielposition.');
        $active = array_values(array_filter($rows, static fn($row) => (int)$row['is_enabled'] === 1));
        $units = self::layout($pdo, $tenant)->units($active);
        $siblings = self::siblings($units, $id);
        $ids = array_map('intval', array_column($siblings, 'id'));
        $from = array_search($id, $ids, true);
        if ($from === false || !in_array($target, $ids, true)) throw new DomainException('Der Baustein kann nur innerhalb seines Bereichs verschoben werden.');
        $topLevel = in_array($id, array_map(static fn($unit) => (int)$unit['parent']['id'], $units), true);
        $moving = $siblings[$from];
        if ($topLevel && (!OfferServiceGroupPolicy::isGroup($moving) || !OfferServiceGroupPolicy::isGroup($siblings[array_search($target, $ids, true)]))) {
            throw new DomainException('Leistungsgruppen können nur vor oder hinter andere Leistungsgruppen gezogen werden.');
        }
        array_splice($siblings, $from, 1);
        $index = array_search($target, array_map('intval', array_column($siblings, 'id')), true) + ($position === 'after' ? 1 : 0);
        array_splice($siblings, $index, 0, [$moving]);
        if (array_map('intval', array_column($siblings, 'id')) === $ids) return ['block_id'=>$id, 'target_id'=>$target, 'position'=>$position, 'moved'=>false];
        self::save($pdo, $offer, $actor, $siblings);
        return ['block_id'=>$id, 'target_id'=>$target, 'position'=>$position, 'moved'=>true];
    }
}
