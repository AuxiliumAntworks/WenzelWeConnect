<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferBlockEditorRegistry;
use App\Views\OfferContentRenderer;
use DomainException;

/** Plain text and the supported Editor.js text subset, using only captured scalar values. */
final class TenantOfferPdfText
{
    public function renderBlock(array $stand,int $blockId): string
    {
        $structure=(new TenantOfferPdfStructure())->build($stand);
        foreach($structure['blocks'] as $block){
            if((int)$block['id']!==$blockId)continue;
            if(OfferBlockEditorRegistry::kind($block)!=='free_text')throw new DomainException('Dieser Spezialbaustein ist noch nicht an die PDF-Textausgabe angeschlossen.');
            return $this->render((string)($block['content']??''),$stand);
        }
        throw new DomainException('PDF-Textbaustein nicht verfügbar.');
    }

    public function render(string $content,array $stand,?float $listFontSize=null,?float $listIconSize=null): string
    {
        TenantOfferPdfLayout::assertStand($stand);
        require_once dirname(__DIR__).'/Helpers/helpers.php';
        if(strlen($content)>2*1024*1024)throw new DomainException('PDF-Text überschreitet die erlaubte Größe.');
        // Angebotsweise Auswahl „Funktion in der Signatur“ aus dem erfassten Stand; gilt auch für die Funktions-Variablen.
        if(\App\Services\OfferContactFunctionPdfService::containsFunctionVariable($content)&&!(\App\Services\OfferContactFunctionPdfService::fromJson($stand['content']['offer']['contact_pdf_roles_json']??null)??\App\Services\OfferContactFunctionPdfService::DEFAULTS)['signature'])$content=\App\Services\OfferContactFunctionPdfService::removeFunctionVariables($content);
        [$content,$contactColumnMarker]=\App\Views\OfferMiniTableRenderer::prepareContactColumns($content);
        [$content,$signatureImages]=\App\Services\OfferSignatureImageVariable::prepare($content,
            static fn(string $role): string => (new TenantOfferPdfSignature())->roleGraphicSource($stand, $role));
        $offer=$stand['content']['offer'];$recipient=$stand['parties']['recipient'];
        $values=['offer.number'=>$offer['offer_number']??'','offer.title'=>$offer['title']??'',
            'offer.project_name'=>$offer['project_name']??'','offer.date'=>$offer['offer_date']??'',
            'offer.valid_until'=>$offer['valid_until']??'','offer.version'=>$offer['version_label']??'',
            'customer.name'=>$recipient['name']??''];
        foreach(['offer_number'=>'offer.number','angebotsnummer'=>'offer.number','customer_name'=>'customer.name',
            'kunde'=>'customer.name','project_name'=>'offer.project_name','projekt'=>'offer.project_name'] as $alias=>$key)$values[$alias]=$values[$key];
        $values+=(new TenantOfferPdfPaymentTerms())->values($stand);
        $values+=(new TenantOfferPdfCustomerVariables())->values($stand);
        $values+=(new TenantOfferPdfContactVariables())->values($stand);
        $values+=(new TenantOfferPdfTenantName())->values($stand);
        $values+=TenantOfferPdfGlobalVariables::values($stand);
        $phoneMap=[];foreach($values as $key=>$value)$phoneMap['{'.$key.'}']=$value;
        $content=\App\Services\PhoneClearLineService::prepare($content,$phoneMap);
        foreach($values as $value)if(!is_scalar($value)&&$value!==null)throw new DomainException('Ungültiger PDF-Textwert.');
        $replace=static function(string $text,bool $inline)use($values):string{
            $text=OfferContentRenderer::markPageBreakPlaceholders($text);
            return preg_replace_callback('/\{\{([A-Za-z_][A-Za-z0-9_.]*)\}\}|\{([A-Za-z_][A-Za-z0-9_.]*)\}/u',static function($match)use($values,$inline){
                $key=$match[1]!==''?$match[1]:$match[2];
                // 27.11.2026 (Wenzel-Umschaltung, alle Mandanten): Unbekannte Platzhalter bleiben wie im bisherigen Weg (strtr) als Text
                // stehen. Systemnamensräume, die der bisherige Weg mit Werten ersetzt, werden nicht still als Rohtext ausgegeben.
                if(!array_key_exists($key,$values)){
                    if(preg_match('/^(?:user|wenzel|mandant|offer|customer)[._]/',$key))throw new DomainException('PDF-Platzhalter noch nicht angeschlossen: '.$key);
                    return $match[0];
                }
                $value=(string)$values[$key];
                return $inline?htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'):$value;
            },$text)??throw new DomainException('Ungültige PDF-Textkodierung.');
        };
        $isEditor=false;
        $trim=trim($content);
        if(str_starts_with($trim,'{')&&preg_match('/^\{\s*"/',$trim)){
            $isEditor=true;
            try{$document=json_decode($content,true,64,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Beschädigter PDF-Editorinhalt.',0,$error);}
            if(!is_array($document)||!isset($document['blocks'])||!is_array($document['blocks'])||!array_is_list($document['blocks'])||count($document['blocks'])>2000)throw new DomainException('Ungültiger PDF-Editorinhalt.');
            $text=static function(mixed $value)use($replace):string{
                if(!is_string($value))throw new DomainException('Ungültiger PDF-Editorwert.');
                if(preg_match('~<\s*/?\s*(?:script|style|img|svg|iframe|object|embed|link|video|audio)\b~i',$value))throw new DomainException('Medien oder aktive Inhalte sind im PDF-Text nicht freigegeben.');
                return $replace(\App\Services\EditorVariableTokenService::joinFormattingRuns($value),true);
            };
            // Separate recursive list handler; bound nesting prevents pathological editor input.
            $list=function(array $entries,int $depth=0)use(&$list,$text):array{
                if($depth>16||count($entries)>2000)throw new DomainException('PDF-Liste ist zu groß.');
                foreach($entries as &$entry){
                    if(is_string($entry)){$entry=$text($entry);continue;}
                    if(!is_array($entry))throw new DomainException('Ungültiger PDF-Listeneintrag.');
                    $key=array_key_exists('content',$entry)?'content':'text';$entry[$key]=$text($entry[$key]??'');
                    if(isset($entry['items'])){if(!is_array($entry['items']))throw new DomainException('Ungültige PDF-Unterliste.');$entry['items']=$list($entry['items'],$depth+1);}
                }unset($entry);return $entries;
            };
            foreach($document['blocks'] as &$block){
                if(!is_array($block)||!is_array($block['data']??null))throw new DomainException('Ungültiger PDF-Editorbaustein.');
                $type=$block['type']??'';
                if(in_array($type,['paragraph','header'],true))$block['data']['text']=$text($block['data']['text']??'');
                elseif(in_array($type,['list','checklist'],true)){
                    if(!is_array($block['data']['items']??null))throw new DomainException('Ungültige PDF-Liste.');
                    $block['data']['items']=$list($block['data']['items']);
                }elseif($type!=='delimiter')throw new DomainException('PDF-Editorbaustein noch nicht angeschlossen.');
            }unset($block);
            $content=json_encode($document,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        }else{$content=$replace($content,false);}
        // Resolve only captured bytes; never let the helper fetch a global asset URL.
        $iconSource=$isEditor&&TenantOfferPdfListIcon::needed($content)?(new TenantOfferPdfListIcon())->source($stand):'';
        $values=TenantDesignCatalog::validate($stand['design']['values']??[],true);
        $html=$isEditor?editorjs_html($content,['unordered_list_icon_src'=>$iconSource,'unordered_list_icon_size_mm'=>$listIconSize??TenantOfferPdfSettings::listIconSize($stand),'unordered_list_bullet_color'=>$values['color_primary'],'unordered_list_font_size_pt'=>$listFontSize??0]):nl2br(e($content));
        // Match the existing plain-text paragraph conversion before the shared mini-table renderer.
        if(!$isEditor&&str_contains($html,'|'))$html='<p>'.$html.'</p>';
        $html=OfferContentRenderer::applyPageBreakTokensToHtml($html);
        $html=\App\Views\OfferMiniTableRenderer::html($html, $contactColumnMarker);
        return strtr(OfferContentRenderer::normalizePageBreakHtml($html),$signatureImages);
    }
}
