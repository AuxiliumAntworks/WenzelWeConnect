<?php
declare(strict_types=1);
namespace App\Tenancy;

use InvalidArgumentException;

/** Editors keep the existing plain-text storage and pipe-separated document rows. */
final class TenantDesignParameterText
{
    public static function variables(string $field): array
    {
        $labels=$field==='customer_document_meta_rows' ? [
            'customer.name'=>'Kundenname','customer.number'=>'Kundennummer','customer.contact'=>'Ansprechpartner Kunde',
            'contact.name'=>'Kontaktname','document.number'=>'Dokumentnummer','document.title'=>'Dokumenttitel',
            'document.subject'=>'Betreff','document.date'=>'Dokumentdatum','document.place'=>'Dokumentort','user.name'=>'Benutzername',
        ] : ['company.name'=>'Unternehmensname','customer.name'=>'Kundenname','offer.number'=>'Angebotsnummer'];
        $items=[];
        foreach($labels as $token=>$label)$items[]=['token'=>'{'.$token.'}','label'=>$label,'group'=>$field==='customer_document_meta_rows'?'Datenblock':'Portalvorlage'];
        return $items;
    }
    public static function plain(string $value): string
    {
        $data=json_decode($value,true);
        if(!is_array($data)||!array_key_exists('blocks',$data))return trim($value);
        if(!is_array($data['blocks'])||count($data['blocks'])>500)throw new InvalidArgumentException('Ungültiger Editorinhalt.');
        $lines=[];
        foreach($data['blocks'] as $block){
            if(!is_array($block)||!is_array($block['data']??null))throw new InvalidArgumentException('Ungültiger Editorblock.');
            $body=$block['data'];
            if(isset($body['text']))$lines[]=self::text($body['text']);
            elseif(isset($body['items']))$lines=[...$lines,...self::items($body['items'])];
        }
        return trim(implode("\n",$lines));
    }
    private static function text(mixed $text): string
    {
        if(!is_string($text))throw new InvalidArgumentException('Ungültiger Editortext.');
        $text=preg_replace('~<br\s*/?>|</(?:p|div|li)>~i',"\n",$text)??$text;
        return html_entity_decode(strip_tags($text),ENT_QUOTES|ENT_HTML5,'UTF-8');
    }
    private static function items(mixed $items,int $depth=0): array
    {
        if(!is_array($items)||$depth>10)throw new InvalidArgumentException('Ungültige Editorliste.');
        $lines=[];
        foreach($items as $item){
            if(!is_string($item)&&!is_array($item))throw new InvalidArgumentException('Ungültiger Listeneintrag.');
            $lines[]=self::text(is_string($item)?$item:($item['content']??$item['text']??''));
            if(is_array($item)&&isset($item['items']))$lines=[...$lines,...self::items($item['items'],$depth+1)];
        }
        return $lines;
    }
}
