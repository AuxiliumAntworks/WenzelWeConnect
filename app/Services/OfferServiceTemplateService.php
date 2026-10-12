<?php
declare(strict_types=1);
namespace App\Services;
use DomainException;
use PDO;

final class OfferServiceTemplateService
{
    /** A proposal for existing single-service templates. Never applied to existing offers. */
    public static function proposal(array $blocks): array
    {
        $kinds=[];$ids=[];
        foreach($blocks as $b){
            if(OfferServiceGroupPolicy::isGeneral($b)||OfferServiceGroupPolicy::code($b)==='logistics.services')continue;
            $ids[]=(int)$b['id'];$allowed=OfferServiceGroupPolicy::kinds($b);
            if(count($allowed)===1)$kinds[$allowed[0]]=true;
            elseif(!isset($b['service_group_kinds']) && OfferServiceGroupPolicy::code($b)==='freight.table')$kinds['piece_goods']=true;
            elseif(!isset($b['service_group_kinds']) && OfferServiceGroupPolicy::code($b)==='freight.tl')$kinds['ltl_ftl']=true;
        }
        if(count($kinds)!==1||!$ids)return [];
        $kind=array_key_first($kinds);
        return [['kind'=>$kind,'title'=>OfferServiceGroupPolicy::KINDS[$kind],'block_ids'=>$ids]];
    }

    public static function fromPost(PDO $pdo,array $post,array $libraries): array
    {
        $definitions=(array)($post['service_groups']??[]);$membership=(array)($post['service_membership']??[]);
        $selected=array_map('intval',(array)($post['block_ids']??[]));$plan=[];
        foreach($definitions as $key=>$group){
            if(!is_array($group))throw new DomainException('Ungültige Vorlagengruppe.');
            $ids=[];
            foreach($membership as $bid=>$keys)if(in_array((string)$key,array_map('strval',(array)$keys),true)&&in_array((int)$bid,$selected,true))$ids[]=(int)$bid;
            if(!$ids && trim((string)($group['title']??''))==='' && (string)($group['kind']??'')==='')continue;
            usort($ids,fn($a,$b)=>(int)($post['service_order'][$a][$key]??100)<=>(int)($post['service_order'][$b][$key]??100));
            $plan[]=['kind'=>(string)($group['kind']??''),'title'=>(string)($group['title']??''),'block_ids'=>$ids];
        }
        $result=(new OfferServiceGroupService($pdo))->templatePlan(['service_groups_json'=>json_encode($plan,JSON_THROW_ON_ERROR)],$libraries);
        $assigned=[];foreach($result as $g)$assigned=array_merge($assigned,$g['block_ids']);
        foreach($selected as $bid)if(!in_array($bid,$assigned,true))throw new DomainException('Jeder ausgewählte Leistungsbaustein muss mindestens einer Vorlagengruppe zugeordnet sein.');
        return $result;
    }
}
