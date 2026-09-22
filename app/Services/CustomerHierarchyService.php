<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class CustomerHierarchyService
{
    private static function source(PDO $pdo): \App\Tenancy\TenantCustomerQuerySource {
        $context=\App\Tenancy\TenantCustomerRelation::context($pdo);
        return new \App\Tenancy\TenantCustomerQuerySource($context['tenant']??null,'customers');
    }
    public static function find(PDO $pdo, int $customerId): array {
        if ($customerId <= 0 || !DatabaseSchema::tableExists($pdo, 'customers')) { return []; }
        try {
            $source=self::source($pdo);
            $stmt = $pdo->prepare('SELECT id,parent_customer_id,name,main_customer_number,city,country_code,'.$source->field('status').' AS status FROM customers'.$source->join().' WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$customerId]);
            return $stmt->fetch() ?: [];
        } catch (Throwable $e) {
            error_log('Customer company row failed: '.$e->getMessage());
            return [];
        }
    }

    public static function parentError(PDO $pdo, int $customerId, int $parentCustomerId): ?string {
        if ($parentCustomerId <= 0) { return null; }
        if ($customerId > 0 && $customerId === $parentCustomerId) {
            return 'Ein Unternehmen kann nicht seine eigene Muttergesellschaft sein.';
        }
        $visited = [];
        $currentId = $parentCustomerId;
        for ($depth = 0; $depth < 100 && $currentId > 0; $depth++) {
            if (isset($visited[$currentId])) {
                return 'Die ausgewählte Gesellschaft befindet sich bereits in einer fehlerhaften zyklischen Konzernstruktur.';
            }
            if ($customerId > 0 && $currentId === $customerId) {
                return 'Diese Zuordnung würde einen Kreis in der Konzernstruktur erzeugen.';
            }
            $visited[$currentId] = true;
            try {
                $stmt = $pdo->prepare('SELECT parent_customer_id FROM customers WHERE id=:id LIMIT 1');
                $stmt->execute([':id'=>$currentId]);
                $row = $stmt->fetch();
            } catch (Throwable $e) {
                error_log('Customer company parent validation failed: '.$e->getMessage());
                return 'Die Datenbankstruktur für Unternehmensbeziehungen ist noch nicht verfügbar.';
            }
            if (!$row) {
                return 'Die ausgewählte Muttergesellschaft wurde nicht gefunden.';
            }
            $currentId = (int)($row['parent_customer_id'] ?? 0);
        }
        if ($currentId > 0) {
            return 'Die Konzernstruktur überschreitet die zulässige Hierarchietiefe.';
        }
        return null;
    }

    public static function ancestors(PDO $pdo, int $customerId, int $maxDepth = 50): array {
        $result = [];
        $row = \App\Services\CustomerHierarchyService::find($pdo, $customerId);
        $currentId = (int)($row['parent_customer_id'] ?? 0);
        $visited = [$customerId => true];
        for ($depth = 1; $currentId > 0 && $depth <= $maxDepth; $depth++) {
            if (isset($visited[$currentId])) { break; }
            $visited[$currentId] = true;
            $parent = \App\Services\CustomerHierarchyService::find($pdo, $currentId);
            if (!$parent) { break; }
            $parent['relation_depth'] = $depth;
            $result[] = $parent;
            $currentId = (int)($parent['parent_customer_id'] ?? 0);
        }
        return $result;
    }

    public static function descendants(PDO $pdo, int $customerId, int $maxDepth = 50, int $maxRows = 1000): array {
        if ($customerId <= 0) { return []; }
        $result = [];
        $frontier = [$customerId];
        $visited = [$customerId => true];
        for ($depth = 1; $frontier && $depth <= $maxDepth && count($result) < $maxRows; $depth++) {
            $frontier = array_values(array_unique(array_filter(array_map('intval', $frontier), static fn(int $v): bool => $v > 0)));
            if (!$frontier) { break; }
            $placeholders = implode(',', array_fill(0, count($frontier), '?'));
            try {
                $source=self::source($pdo);
            $stmt = $pdo->prepare('SELECT id,parent_customer_id,name,main_customer_number,city,country_code,'.$source->field('status').' AS status FROM customers'.$source->join().' WHERE parent_customer_id IN ('.$placeholders.') ORDER BY name,id');
                $stmt->execute($frontier);
                $rows = $stmt->fetchAll() ?: [];
            } catch (Throwable $e) {
                error_log('Customer company descendants failed: '.$e->getMessage());
                break;
            }
            $next = [];
            foreach ($rows as $child) {
                $childId = (int)($child['id'] ?? 0);
                if ($childId <= 0 || isset($visited[$childId])) { continue; }
                $visited[$childId] = true;
                $child['relation_depth'] = $depth;
                $result[] = $child;
                $next[] = $childId;
                if (count($result) >= $maxRows) { break; }
            }
            $frontier = $next;
        }
        return $result;
    }

    public static function hierarchy(PDO $pdo, int $customerId): array {
        $current = \App\Services\CustomerHierarchyService::find($pdo, $customerId);
        if (!$current) {
            return ['current'=>[], 'ancestors'=>[], 'parent'=>[], 'siblings'=>[], 'children'=>[], 'descendants'=>[], 'root'=>[], 'group'=>[]];
        }
        $ancestors = \App\Services\CustomerHierarchyService::ancestors($pdo, $customerId);
        $parent = $ancestors[0] ?? [];
        $descendants = \App\Services\CustomerHierarchyService::descendants($pdo, $customerId);
        $children = array_values(array_filter($descendants, static fn(array $row): bool => (int)($row['relation_depth'] ?? 0) === 1));
        $siblings = [];
        $parentId = (int)($current['parent_customer_id'] ?? 0);
        if ($parentId > 0) {
            try {
                $source=self::source($pdo);
            $stmt = $pdo->prepare('SELECT id,parent_customer_id,name,main_customer_number,city,country_code,'.$source->field('status').' AS status FROM customers'.$source->join().' WHERE parent_customer_id=:parent_id AND id<>:id ORDER BY name,id');
                $stmt->execute([':parent_id'=>$parentId, ':id'=>$customerId]);
                $siblings = $stmt->fetchAll() ?: [];
            } catch (Throwable $e) {
                error_log('Customer company siblings failed: '.$e->getMessage());
            }
        }
        $root = $ancestors ? $ancestors[count($ancestors)-1] : $current;
        $rootId = (int)($root['id'] ?? $customerId);
        $group = [$root];
        $rootDescendants = $rootId === $customerId ? $descendants : \App\Services\CustomerHierarchyService::descendants($pdo, $rootId);
        foreach ($rootDescendants as $row) { $group[] = $row; }
        $dedup = [];
        foreach ($group as $row) {
            $rowId = (int)($row['id'] ?? 0);
            if ($rowId > 0) { $dedup[$rowId] = $row; }
        }
        return [
            'current'=>$current,
            'ancestors'=>$ancestors,
            'parent'=>$parent,
            'siblings'=>$siblings,
            'children'=>$children,
            'descendants'=>$descendants,
            'root'=>$root,
            'group'=>array_values($dedup),
        ];
    }
}
