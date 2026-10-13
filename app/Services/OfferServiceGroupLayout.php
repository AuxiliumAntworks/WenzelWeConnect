<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;

/** Pure projection shared by editor, numbering and PDF; ownership is independent of print position. */
final class OfferServiceGroupLayout
{
    public static function hasGroups(array $blocks): bool
    {
        foreach ($blocks as $block) if (OfferServiceGroupPolicy::isGroup($block) || (int)($block['service_group_id']??0)>0) return true;
        return false;
    }

    public static function ordered(array $blocks): array
    {
        usort($blocks,static fn($a,$b)=>[(int)($a['service_group_order']??0),(int)$a['id']] <=> [(int)($b['service_group_order']??0),(int)$b['id']]);
        return OfferManualOrder::rows($blocks);
    }

    /** Explicit destination/freight ordering leaves every other structure slot intact. */
    public static function sortChildren(array $children, array $parent, OfferStructureLayout $layout): array
    {
        $children = $layout->sortBlocks($children);
        if (!self::hasDestinationFreightOrder($parent)) return $children;
        $slots = []; $pairs = [];
        foreach ($children as $index => $child) {
            if (empty($child['service_group_terms']) && in_array($layout->area($child), ['road_destination', 'road_freight'], true)) {
                $slots[] = $index; $pairs[] = $child;
            }
        }
        foreach (self::ordered($pairs) as $index => $child) $children[$slots[$index]] = $child;
        return $children;
    }

    public static function hasDestinationFreightOrder(array $parent): bool
    {
        $data = json_decode((string)($parent['data_json'] ?? '{}'), true);
        return OfferServiceGroupPolicy::isGroup($parent) && is_array($data)
            && ($data['destination_freight_manual_order'] ?? false) === true;
    }

    public static function units(array $blocks, OfferStructureLayout $layout): array
    {
        $parents=[];$legacyParents=[];$children=[];$legacy=[];
        foreach ($blocks as $block) if (OfferServiceGroupPolicy::isLegacyGroup($block)) $legacyParents[(int)$block['id']]=$block;
        foreach ($blocks as $b) if (OfferServiceGroupPolicy::isGroup($b)) $parents[(int)$b['id']]=$b;
        foreach ($blocks as $b) {
            if (OfferServiceGroupPolicy::isGroup($b)) continue;
            $parent=(int)($b['service_group_id']??0);
            if ($parent>0) {
                $target=$parents[$parent]??$legacyParents[$parent]??null;
                if (!$target || $parent===(int)$b['id']
                    || (isset($b['offer_id'],$target['offer_id']) && (int)$b['offer_id']!==(int)$target['offer_id'])) {
                    throw new DomainException('Leistungsgruppe eines Bausteins fehlt oder gehört zu einem anderen Angebot.');
                }
                $children[$parent][]=$b;
            } else $legacy[]=$b;
        }
        $units=$layout->units($legacy);$groups=[];$terms=[];
        // Keep legacy ownership and titles; explicit drops share the same central
        // structure order as the existing children of that group.
        foreach ($units as &$unit) {
            $id=(int)$unit['parent']['id'];
            if (!isset($legacyParents[$id])) continue;
            foreach (self::ordered($children[$id]??[]) as $child) {
                $child['_service_group_title']=(string)$unit['parent']['title'];
                if (!empty($child['service_group_terms'])) $terms[]=['parent'=>$child,'children'=>[],'area'=>$layout->area($child)];
                else $unit['children'][]=$child;
            }
            $unit['children']=$layout->sortBlocks($unit['children']);
        }
        unset($unit);
        foreach (self::ordered(array_values($parents)) as $parent) {
            $id=(int)$parent['id'];$body=[];
            foreach (self::sortChildren($children[$id]??[], $parent, $layout) as $child) {
                $child['_service_group_title']=(string)$parent['title'];
                if (!empty($child['service_group_terms'])) {
                    $terms[]=['parent'=>$child,'children'=>[],'area'=>$layout->area($child)];
                } else $body[]=$child;
            }
            $groups[]=['parent'=>$parent,'children'=>$body,'area'=>'logistics_container'];
        }
        // Insert new service groups after existing logistics/front units, before common closing blocks.
        $insert=0;
        foreach ($units as $i=>$unit) if (in_array($unit['area'],['front','logistics_container'],true)) $insert=$i+1;
        array_splice($units,$insert,0,$groups);
        return OfferManualOrder::units(array_merge($units,$terms));
    }

    public static function flatten(array $units): array
    {
        $rows=[];
        foreach ($units as $unit) foreach (array_merge([$unit['parent']],$unit['children']) as $block) $rows[]=$block;
        return $rows;
    }

    public static function children(array $blocks, int $group, bool $includeTerms=false): array
    {
        return self::ordered(array_values(array_filter($blocks,static fn($b)=>(int)($b['service_group_id']??0)===$group
            && ($includeTerms || empty($b['service_group_terms'])))));
    }
}
