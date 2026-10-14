<?php
// Frozen GET data assembly from live OfferServiceGroupController, 2026-10-13.
// Source SHA-256 ac4a1e0c0c135dc87acc9dfa5ec3c7913b1bf5a7bcae5392625732d49af8ed1e.
use App\Services\OfferServiceGroupService;
use App\Services\OfferServiceGroupPolicy;
use App\Services\OfferServiceGroupLayout;
function groupFormReference(PDO $pdo,array $offer,string $action):array {
$offerId=(int)$offer['id'];$error='';$service=new OfferServiceGroupService($pdo);
        $rows=$service->rows($offerId);$revision=$service::revision($rows);
        $groups=OfferServiceGroupLayout::ordered(array_values(array_filter($rows,fn($r)=>OfferServiceGroupPolicy::isGroup($r)&&(int)$r['is_enabled']===1)));
        $id=(int)($_POST['group_id']??$_GET['group_id']??0);$blockId=(int)($_POST['block_id']??$_GET['block_id']??0);
        $affected=$id>0?$service::affected($rows,$id):[];
        $block=null;foreach($rows as $r)if((int)$r['id']===$blockId&&(int)$r['is_enabled']===1)$block=$r;
        $catalog=[];foreach($pdo->query('SELECT id,code,service_group_kinds,service_group_terms FROM offer_blocks')->fetchAll(\PDO::FETCH_ASSOC) as $library)$catalog[(int)$library['id']]=$library;
        $legacyGroups=array_filter($rows,fn($r)=>!OfferServiceGroupPolicy::isGroup($r)&&OfferServiceGroupPolicy::code($r)==='logistics.services'&&(int)$r['is_enabled']===1);
        if($action==='assign')$groups=array_merge($groups,array_values($legacyGroups));
        return compact('offer','offerId','action','error','revision','groups','rows','id','blockId','affected','block','legacyGroups','catalog');
}
