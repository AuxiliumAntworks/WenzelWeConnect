<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferBlockDataService;
use App\Services\OfferBlockEditorRegistry;
use App\Services\OfferContactBlockService;
use App\Services\OfferStructureLayout;
use App\Views\OfferContactRenderer;
use DomainException;

/** Existing contact views over captured, tenant-bound output rows. No database or URL reads. */
final class TenantOfferPdfContactOutput
{
    public function prepare(array $stand,array $blocks): ?array
    {
        $captured=$stand['contact_presentation']??null;
        if($captured===null)return null;
        TenantOfferPdfLayout::assertStand($stand);
        if(!is_array($captured)||(int)($captured['tenant_id']??0)!==(int)$stand['tenant_id']||(int)($captured['offer_id']??0)!==(int)$stand['offer_id'])throw new DomainException('Fremder PDF-Kontaktstand.');
        $font=TenantOfferPdfSettings::typography($stand)['base'];
        $processorLabel=\App\Services\OfferContactPdfDefaults::processorLabelFromStand($stand);
        $company=$stand['company_contact']??null;
        if($company!==null){
            // Reuse the existing company validation before passing the same values to shared views.
            (new TenantOfferPdfCompanyContact())->render($stand,['block_code'=>'wenzel.contact_placeholder'],[]);
            $company=['central'=>$company['central'],'branches'=>$company['branches'],'baseFontSize'=>$font,'graphics'=>TenantOfferPdfCompanyContact::graphics($stand)];
        }
        // Angebotsweise Auswahl „Funktion im Kontaktbaustein“ aus dem erfassten Angebotsstand.
        $functionSelection=\App\Services\OfferContactFunctionPdfService::fromJson($stand['content']['offer']['contact_pdf_roles_json']??null)??\App\Services\OfferContactFunctionPdfService::DEFAULTS;
        $defaults=$this->context($captured['default']??null,$stand,$functionSelection)+['processorLabel'=>$processorLabel,'company'=>$company,'baseFontSize'=>$font];
        $defaults['company_hidden']=!\App\Services\OfferPdfCompanySection::fromStand($stand);
        $options=$this->textOptions($stand);
        $defaults['bookingTextOptions']=$options;
        foreach($blocks as $block)if($company===null&&(OfferContactBlockService::isCompany($block)||(OfferContactBlockService::isGroup($block)&&empty($defaults['suppressed']['company'])&&empty($defaults['company_hidden']))))throw new DomainException('Erfasste Firmenkontaktdaten fehlen.');
        foreach($blocks as &$block){
            if(OfferBlockEditorRegistry::kind($block)==='acceptance_signature'){
                $raw=(string)($block['data_json']??'');
                $data=$raw===''?[]:json_decode($raw,true,512,JSON_THROW_ON_ERROR);
                if(!is_array($data))throw new DomainException('Ungültige PDF-Bausteindaten.');
                $align=(string)($data['text_align']??$block['default_text_align']??'left');
                if(!in_array($align,['left','center','right','justify'],true))throw new DomainException('Ungültige PDF-Textausrichtung.');
                $block[\App\Views\OfferAcceptanceSignatureRenderer::PARTY_KEY]=TenantOfferPdfParties::companyName($stand);
                $block['_acceptanceHtml']=\App\Views\OfferAcceptanceSignatureRenderer::bodyHtml($block,$data,
                    static fn(string $content):string=>(new TenantOfferPdfRichText())->render($content,$stand));
                continue;
            }
            if(!OfferBlockEditorRegistry::isContactPlaceholder($block))continue;
            $block['_contactPresentation']=$this->context($captured['blocks'][(int)$block['id']]??null,$stand,$functionSelection)+['processorLabel'=>$processorLabel,'company'=>$company,'baseFontSize'=>$font,'bookingTextOptions'=>$options];
            $data=OfferContactBlockService::pdfData($block);
            $block['_contactPresentation']['blockData']=$data;
            foreach(['booking_intro_text','booking_footer_text'] as $field)$this->assertText((string)($data[$field]??''),$options);
        }unset($block);
        return ['blocks'=>$blocks,'_contactPresentation'=>$defaults];
    }

    public function block(array $block): string
    {
        if(OfferBlockEditorRegistry::kind($block)==='acceptance_signature')return $block['_acceptanceHtml'];
        return OfferContactRenderer::childPdfHtml($block,OfferContactBlockService::pdfData($block),[],[]);
    }

    public function group(array $rows,array $block,OfferStructureLayout $layout,?array &$acceptanceTitles=null): string
    {
        return OfferContactRenderer::groupPdfHtml($rows['blocks'],[], $rows,$block,$layout,null,$acceptanceTitles);
    }

    private function context(mixed $context,array $stand,array $functionSelection): array
    {
        if(!is_array($context))throw new DomainException('Erfasste Kontaktpräsentation fehlt.');
        foreach(['persons','booking'] as $kind){
            if(!is_array($context[$kind]??null)||!array_is_list($context[$kind])||count($context[$kind])>2000)throw new DomainException('Ungültige PDF-Kontaktzeilen.');
            foreach($context[$kind] as $row){
                if(!is_array($row))throw new DomainException('Ungültige PDF-Kontaktzeile.');
                foreach($row as $value)if($value!==null&&(!is_scalar($value)||strlen((string)$value)>200000||!mb_check_encoding((string)$value,'UTF-8')))throw new DomainException('Ungültiger PDF-Kontaktwert.');
                if($kind==='persons'&&(int)($row['id']??0)<1)throw new DomainException('Erfasster Ansprechpartner fehlt.');
                if($kind==='booking')$this->assertText((string)($row['note']??''),$this->textOptions($stand));
            }
        }
        $context['persons']=\App\Services\OfferContactFunctionPdfService::contactBlockPersons($context['persons'],$functionSelection);
        return $context;
    }

    private function textOptions(array $stand): array
    {
        return ['require_captured_icon'=>TenantOfferPdfSettings::legacyValues($stand)!==null,'unordered_list_icon_src'=>isset($stand['list_icon'])?(new TenantOfferPdfListIcon())->source($stand):'',
            'unordered_list_icon_size_mm'=>3.2,'unordered_list_bullet_color'=>$stand['design']['values']['color_primary']];
    }

    private function assertText(string $text,array $options): void
    {
        if(strlen($text)>200000)throw new DomainException('Auftragstext ist zu umfangreich.');
        // Validate the actual shared formatter output, preserving supported plain/HTML/editor formatting.
        if(TenantOfferPdfListIcon::needed($text)&&!empty($options['require_captured_icon'])&&$options['unordered_list_icon_src']==='')throw new DomainException('Gesicherter Listenbildstand für Auftragstext fehlt.');
        $html=OfferContactRenderer::bookingTextHtml($text,$options);
        $document=new \DOMDocument();$previous=libxml_use_internal_errors(true);
        try{$document->loadHTML('<?xml encoding="utf-8" ?><html><body>'.$html.'</body></html>',LIBXML_NONET);}finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
        foreach($document->getElementsByTagName('*') as $element){
            if(!in_array(strtolower($element->tagName),['html','body','p','br','b','strong','em','i','u','s','del','a','ul','ol','li','div','span','h1','h2','h3','h4','h5','h6','blockquote','table','tbody','thead','tr','td','th','hr','img'],true))throw new DomainException('Nicht unterstützter Auftragstext.');
            foreach($element->attributes as $attribute){
                $name=strtolower($attribute->name);$value=$attribute->value;
                if(str_starts_with($name,'on')||in_array($name,['srcset','background','action','formaction'],true)||($name==='style'&&preg_match('/url\s*\(|expression\s*\(|@import/i',$value)))throw new DomainException('Aktiver Auftragstext ist nicht freigegeben.');
                if($name==='href'&&!preg_match('~^(?:https?://|mailto:|#)~i',$value))throw new DomainException('Ungültiger Link im Auftragstext.');
                if($name==='src'&&($element->tagName!=='img'||$value===''||$value!==$options['unordered_list_icon_src']))throw new DomainException('Nicht erfasstes Bild im Auftragstext.');
            }
        }
    }
}
