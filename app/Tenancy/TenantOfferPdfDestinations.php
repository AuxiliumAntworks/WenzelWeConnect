<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferDestinationService;
use App\Views\OfferDestinationRenderer;
use DomainException;

/** Stored address text only: no customer/address lookup and no global icon files. */
final class TenantOfferPdfDestinations
{
    public function data(array $block,array $data): array
    {
        if(!isset($data['destinations'])||$data['destinations']===[]||$data['destinations']===''){
            $raw=$block['library_default_data_json']??$block['default_data_json']??'';
            if($raw!==''){
                try{$defaults=json_decode($raw,true,64,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Ungültiger Adressvorlagenstand.',0,$error);}
                if(!is_array($defaults))throw new DomainException('Ungültiger Adressvorlagenstand.');
                $data['destinations']=$defaults['destinations']??[];
            }
        }
        $dest=$data['destinations']??null;
        if(!is_array($dest)||array_diff(array_keys($dest),['pickup','delivery']))throw new DomainException('Ungültige PDF-Destinationen.');
        foreach(['pickup','delivery'] as $role){
            $row=$dest[$role]??null;if(!is_array($row))throw new DomainException('Erfasste Abhol- oder Lieferadresse fehlt.');
            foreach(['label','name','street','zip','city','country'] as $field){
                $value=$row[$field]??'';
                if(!is_scalar($value)||strlen((string)$value)>4000||!mb_check_encoding((string)$value,'UTF-8'))throw new DomainException('Ungültiger PDF-Adresswert.');
            }
            $country=strtoupper(trim((string)($row['country']??'')));
            if($country!==''&&!preg_match('/^[A-Z]{2}$/D',$country))throw new DomainException('Ungültiges PDF-Länderkürzel.');
            $dest[$role]['country']=$country;
        }
        $data['destinations']=OfferDestinationService::normalize(['destinations'=>$dest]);
        return $data;
    }

    public function render(array $stand,array $data): string
    {
        TenantOfferPdfLayout::assertStand($stand);$countries=$stand['destination_countries']??[];
        foreach($data['destinations'] as $row){
            $code=$row['country'];
            if(!isset($countries[$code])||!is_string($countries[$code])||trim($countries[$code])==='')throw new DomainException('Erfasster Ländername für Destination fehlt.');
        }
        // 27.11.2026: im Stand erfasste Design-Symbole wie im bisherigen Weg (TenantOfferPdfDestinationIcons).
        return OfferDestinationRenderer::pdfHtml($data,['countries'=>$countries,'icons'=>TenantOfferPdfDestinationIcons::sources($stand)]);
    }
}
