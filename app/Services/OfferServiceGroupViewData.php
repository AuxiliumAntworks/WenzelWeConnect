<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
final class OfferServiceGroupViewData
{
    public static function forOffer(PDO $pdo,int $offer,bool $canEdit): array
    {
        if(!OfferServiceGroupPolicy::ready($pdo))return [];
        $rows=(new OfferServiceGroupService($pdo))->rows($offer);
        $catalog=[];foreach($pdo->query('SELECT id,code,service_group_kinds,service_group_terms FROM offer_blocks')->fetchAll(PDO::FETCH_ASSOC) as $b)$catalog[(int)$b['id']]=['kinds'=>OfferServiceGroupPolicy::kinds($b),'terms'=>OfferServiceGroupPolicy::terms($b)];
        $groups=OfferServiceGroupLayout::ordered(array_values(array_filter($rows,fn($r)=>OfferServiceGroupPolicy::isGroup($r)&&(int)$r['is_enabled']===1)));
        // Load targets: unchanged legacy logistics headings (decision 08.10.2026) precede named groups, as in the document.
        $legacy=array_values(array_filter($rows,fn($r)=>OfferServiceGroupPolicy::isLegacyGroup($r)&&(int)$r['is_enabled']===1));
        return ['catalog'=>$catalog,'revision'=>OfferServiceGroupService::revision($rows),'canEdit'=>$canEdit,
            'groups'=>$groups,'targets'=>array_merge($legacy,$groups),
            'deleted'=>array_values(array_filter($rows,fn($r)=>OfferServiceGroupPolicy::isGroup($r)&&(int)$r['is_enabled']===0&&!empty($r['service_group_deleted_token'])))];
    }
    /** Display only: use the existing topology, never infer or persist new ownership. */
    public static function markers(array $blocks, array $units): array
    {
        $prefixes = ['piece_goods'=>'SG', 'warehouse'=>'LL', 'ltl'=>'Teilladung ', 'ftl'=>'Komplettladung ',
            'ltl_ftl'=>'Teil- und Komplettladung ', 'spot'=>'TP', 'intermodal'=>'IM', 'sea'=>'SF', 'air'=>'LF', 'special_transport'=>'PS', 'custom'=>'WL'];
        $groups = []; $counts = []; $markers = [];
        foreach ($units as $unit) {
            $group = $unit['parent'];
            if (isset($group['is_enabled']) && !(int)$group['is_enabled']) continue;
            $kind = (string)($group['service_group_kind'] ?? '');
            if (!OfferServiceGroupPolicy::isGroup($group) && !OfferServiceGroupPolicy::isLegacyGroup($group)) continue;
            $prefix = $prefixes[$kind] ?? 'LO';
            $counts[$prefix] = ($counts[$prefix] ?? 0) + 1;
            $label = trim((string)($group['title'] ?? '')) ?: (OfferServiceGroupPolicy::KINDS[$kind] ?? 'Logistik-Leistungen');
            $marker = ['text'=>$prefix.$counts[$prefix], 'title'=>$label];
            if (in_array($kind, ['ltl','ftl','ltl_ftl'], true)) $marker['full_label'] = true;
            $groups[(int)$group['id']] = $marker;
            $markers[(int)$group['id']] = $marker;
            foreach ($unit['children'] as $child) {
                if (!isset($child['is_enabled']) || (int)$child['is_enabled']) $markers[(int)$child['id']] = $marker;
            }
        }
        // Includes assigned conditions printed outside their group's body.
        foreach ($blocks as $block) {
            if (isset($block['is_enabled']) && !(int)$block['is_enabled']) continue;
            $parent = (int)($block['service_group_id'] ?? 0);
            if ($parent > 0 && isset($groups[$parent])) $markers[(int)$block['id']] = $groups[$parent];
        }
        return $markers;
    }
}
