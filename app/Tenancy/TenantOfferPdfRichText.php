<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;

/** Block-level signatures only: inline/list signatures remain explicitly unsupported. */
final class TenantOfferPdfRichText
{
    public function render(string $content,array $stand,?float $listFontSize=null,?float $listIconSize=null): string
    {
        if(strlen($content)>2*1024*1024)throw new DomainException('PDF-Text überschreitet die erlaubte Größe.');
        $text=new TenantOfferPdfText();$signature=new TenantOfferPdfSignature();
        if(preg_match('/^\s*\{\s*"/',$content)){
            try{$document=json_decode($content,true,64,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Beschädigter PDF-Editorinhalt.',0,$error);}
            if(!is_array($document)||!is_array($document['blocks']??null)||!array_is_list($document['blocks'])||count($document['blocks'])>2000)throw new DomainException('Ungültiger PDF-Editorinhalt.');
            $html='';
            foreach($document['blocks'] as $block){
                $role=is_array($block)&&($block['type']??'')==='paragraph'&&is_string($block['data']['text']??null)?$this->role($block['data']['text']):null;
                $html.=$role!==null?$signature->render($stand,$role):$text->render(json_encode(['blocks'=>[$block]],JSON_THROW_ON_ERROR),$stand,$listFontSize,$listIconSize);
            }
            return $html;
        }
        $html='';$pending=[];
        $lines=preg_split('/\R/u',$content);
        if($lines===false)throw new DomainException('Ungültige PDF-Textkodierung.');
        if(!array_filter($lines,fn($line)=>$this->role($line)!==null))return $text->render($content,$stand,$listFontSize,$listIconSize);
        foreach($lines as $line){
            $role=$this->role($line);
            if($role===null){$pending[]=$line;continue;}
            if($pending){$html.=$text->render(implode("\n",$pending),$stand,$listFontSize,$listIconSize);$pending=[];}
            $html.=$signature->render($stand,$role);
        }
        return $html.($pending?$text->render(implode("\n",$pending),$stand,$listFontSize,$listIconSize):'');
    }

    private function role(string $text): ?string
    {
        if(!preg_match('/^\s*(?:\{\{([a-z_.]+)\}\}|\{([a-z_.]+)\})\s*$/D',$text,$match))return null;
        $key=$match[1]!==''?$match[1]:$match[2];
        $key=preg_replace('/^mandant(?=[._])/', 'wenzel', $key);
        return match($key){
            'wenzel.signature','wenzel_signature','wenzel_signatur'=>'combined',
            'wenzel.signatur.innendienst','wenzel.innendienst.signatur','wenzel.signature.processor','wenzel_signatur_innendienst','wenzel_innendienst_signatur','wenzel_signature_processor'=>'processor',
            'wenzel.signatur.aussendienst','wenzel.aussendienst.signatur','wenzel.signature.sales','wenzel_signatur_aussendienst','wenzel_aussendienst_signatur','wenzel_signature_sales'=>'sales',
            default=>null,
        };
    }
}
