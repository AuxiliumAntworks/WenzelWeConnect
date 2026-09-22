<?php
declare(strict_types=1);

namespace App\Views;


final class CustomerHierarchyRenderer
{
    public static function meta(array $company): string {
        $parts = [];
        $number = trim((string)($company['main_customer_number'] ?? ''));
        $city = trim((string)($company['city'] ?? ''));
        if ($number !== '') { $parts[] = $number; }
        if ($city !== '') { $parts[] = $city; }
        return implode(' · ', $parts);
    }

    public static function tree(array $group, int $rootId, int $currentId): string {
        $byId = [];
        $byParent = [];
        foreach ($group as $row) {
            $id = (int)($row['id'] ?? 0);
            if ($id <= 0) { continue; }
            $byId[$id] = $row;
            $parentId = (int)($row['parent_customer_id'] ?? 0);
            $byParent[$parentId][] = $id;
        }
        if (!isset($byId[$rootId])) { return ''; }
        $render = function (int $id, int $depth, array $visited) use (&$render, $byId, $byParent, $currentId): string {
            if (!isset($byId[$id]) || isset($visited[$id]) || $depth > 50) { return ''; }
            $visited[$id] = true;
            $row = $byId[$id];
            $isCurrent = $id === $currentId;
            $meta = \App\Views\CustomerHierarchyRenderer::meta($row);
            $html = '<li class="w-company-tree-item'.($isCurrent ? ' is-current' : '').'">';
            $html .= '<div class="w-company-tree-node"><span class="w-company-tree-marker"></span><div><a href="/system/customers/show?id='.$id.'"><strong>'.e((string)($row['name'] ?? 'Unternehmen')).'</strong></a>'.($isCurrent ? ' <span class="uk-label w-company-current-label">Aktuelles Unternehmen</span>' : '').($meta !== '' ? '<div class="w-small w-muted">'.e($meta).'</div>' : '').'</div></div>';
            $children = $byParent[$id] ?? [];
            if ($children) {
                usort($children, static fn(int $a, int $b): int => strnatcasecmp((string)($byId[$a]['name'] ?? ''), (string)($byId[$b]['name'] ?? '')));
                $html .= '<ul>';
                foreach ($children as $childId) { $html .= $render($childId, $depth + 1, $visited); }
                $html .= '</ul>';
            }
            return $html.'</li>';
        };
        return '<ul class="w-company-tree">'.$render($rootId, 0, []).'</ul>';
    }
}
