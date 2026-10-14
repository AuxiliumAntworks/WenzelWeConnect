<?php
declare(strict_types=1);
namespace App\Views;

use App\Tenancy\TenantOfferBlockRemovalLink;
use DomainException;

/** Optional binding for the existing links in an already authorized complete overview snapshot. */
final class OfferBlockRemovalLinks
{
    private function __construct(private readonly array $urls,private readonly int $offer) {}

    public static function fromOverview(array $overview,array $workspace,string $secret): self
    {
        $actor=(int)($workspace['actor']??0);$tenant=(int)($workspace['tenant']??0);$offer=(int)($overview['o']['id']??0);
        if($actor<1 || strlen($secret)<64 || $tenant<1 || $offer<1 || (int)($overview['o']['tenant_id']??0)!==$tenant || (!is_string($workspace['workspace']??null) || $workspace['workspace']==='')) {
            throw new DomainException('Angebotslinks gehören nicht zum gewählten Arbeitsbereich.');
        }
        $data=$overview['blockRemovalUi']??null;
        if(!is_array($data) || !is_array($data['instance_ids']??null) || (!is_string($data['revision']??null) || !preg_match('/^[a-f0-9]{64}$/D',$data['revision'])))throw new DomainException('Angebotsversion für Entfernen-Links fehlt.');
        $urls=[];
        foreach($data['instance_ids'] as $id){
            if(!is_int($id)||$id<1)throw new DomainException('Ungültiger Bausteinbezug.');
            $signed=TenantOfferBlockRemovalLink::sign($actor,$tenant,$offer,$id,$workspace['workspace'],$data['revision'],$secret);
            $urls[$id]='/system/offers/remove-block?'.http_build_query(['offer_id'=>$offer,'id'=>$id,'tenant'=>$tenant,'tenant_context'=>$signed['context'],'tenant_signature'=>$signed['signature']],'','&',PHP_QUERY_RFC3986);
        }
        return new self($urls,$offer);
    }

    /** Legacy bytes remain unchanged when the prepared tenant caller supplies no binding. */
    public static function href(?self $context,int $offer,int $id,string $suffix=''): string
    {
        if(!$context)return '/system/offers/remove-block?offer_id='.$offer.'&id='.$id.$suffix;
        if($offer!==$context->offer || !isset($context->urls[$id]))throw new DomainException('Entfernen-Link gehört nicht zur Angebotsmomentaufnahme.');
        if(!in_array($suffix,['','&confirm_sent_block_edit=1'],true))throw new DomainException('Ungültiger Bearbeitungskontext.');
        return htmlspecialchars($context->urls[$id].$suffix,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }
}
