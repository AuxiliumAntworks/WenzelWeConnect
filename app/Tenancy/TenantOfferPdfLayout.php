<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Views\ViewRenderer;
use DomainException;

/** Pure layout adapter for an internally captured PDF stand. No database, clock or asset lookups. */
final class TenantOfferPdfLayout
{
    public function build(array $stand): array
    {
        self::assertStand($stand);
        $offer=$stand['content']['offer'];
        $values=TenantDesignCatalog::validate($stand['design']['values']??[],true);
        $legacy=TenantOfferPdfSettings::legacyValues($stand);
        // Other tenants retain their explicit design; no implicit Wenzel settings inheritance.
        $settings=['margin_left'=>15.0,'margin_right'=>15.0,'margin_top'=>20.0,'margin_bottom'=>20.0,
            'font_family'=>$values['pdf_font_family'],'font_size_base'=>(float)$values['pdf_font_size_base'],
            'font_size_heading'=>(float)$values['pdf_font_size_heading']];
        // Eingestellte Mandantenränder (Nutzerentscheidung 10.11.2026); ältere Stände ohne Wert behalten 15/15/20/20 mm.
        $margins=$stand['pdf_settings']['margins']??null;
        if($legacy===null&&$margins!==null){
            if(!is_array($margins)||array_keys($margins)!==['left','right','top','bottom'])throw new DomainException('Ungültiger PDF-Randstand.');
            foreach($margins as $side=>$value)$settings['margin_'.$side]=\App\Services\TenantPdfFooterTemplateReader::marginValue($value);
        }
        if($legacy!==null){
            foreach(['left','right','top','bottom'] as $side)$settings['margin_'.$side]=(float)$legacy['pdf_margin_'.$side.'_mm'];
            $settings['font_family']=$legacy['pdf_font_family'];
            $settings['font_size_base']=(float)$legacy['pdf_font_size_base'];
            $settings['font_size_heading']=(float)$legacy['pdf_font_size_heading'];
        }
        $recipient=$stand['parties']['recipient'];
        $date=(string)(($offer['offer_date']??'')?:($stand['date_fallback']??''));
        if ($date!=='') {
            $parsed=\DateTimeImmutable::createFromFormat('!Y-m-d',$date);
            if (!$parsed || $parsed->format('Y-m-d')!==$date) throw new DomainException('Ungültiges Angebotsdatum.');
            $date=$parsed->format('d.m.Y');
        }
        $tokens=[];
        foreach (['offer_number'=>(string)($offer['offer_number']??''),'angebotsnummer'=>(string)($offer['offer_number']??''),
            'customer_name'=>(string)($recipient['name']??''),'kunde'=>(string)($recipient['name']??''),'offer_date'=>$date,'datum'=>$date] as $key=>$value) {
            $tokens['{'.$key.'}']=$value;$tokens['{{'.$key.'}}']=$value;
        }
        $template=$values['pdf_footer_left_template'];
        if($legacy!==null)$template=trim($legacy['pdf_footer_left_template'])?:'{offer_number} / {customer_name} / {offer_date}';
        if (array_key_exists('footer_template',$stand['pdf_settings']??[])) {
            $template=$stand['pdf_settings']['footer_template'];
            if(!is_string($template))throw new DomainException('Ungültiger PDF-Fußzeilenstand.');
            $template=trim($template)?:\App\Services\PdfFooterTemplateService::DEFAULT;
            $left=\App\Services\PdfFooterTemplateService::plain($template,$tokens);
            $leftHtml=\App\Services\PdfFooterTemplateService::html($template,$tokens);
        } else {
            // Existing captured stands retain their original plain-text interpretation.
            $left=strtr($template,$tokens);
            if($legacy!==null)$left=trim($left);
            $leftHtml=htmlspecialchars($left,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        }
        $views=new ViewRenderer();
        $footer=($legacy!==null&&$legacy['pdf_footer_enabled']!=='1')?'':$views->render('offers/pdf/footer',[
            'left'=>$left,'leftHtml'=>$leftHtml,'accent'=>$legacy['pdf_footer_accent_color']??$values['pdf_footer_accent_color'],
            'dark'=>$legacy!==null?'#111429':$values['pdf_footer_dark_color'],
            'fontSize'=>$legacy!==null?max(5.0,min(12.0,(float)str_replace(',','.',$legacy['pdf_font_size_footer']))):(float)$values['pdf_font_size_footer']]);
        $signatureSize=$legacy!==null?max(6.0,min(18.0,($size=(float)str_replace(',','.',$legacy['pdf_font_size_base']))>0?$size:10.0)):$settings['font_size_base'];
        $padding=$legacy!==null?number_format(max(0.0,min(10.0,(float)str_replace(',','.',$legacy['pdf_freight_matrix_row_padding_mm']))),2,'.',''):'2.00';
        $settings['cover_layout']=\App\Services\OfferPdfCoverLayout::fromStand($stand);
        $settings['pdf_template_kind']=\App\Services\OfferPdfTemplateLayout::kindFromStand($stand);
        $settings['block_lines_subheadings_only']=($stand['pdf_settings']['block_lines_subheadings_only']??false)===true;
        $settings['block_lines_all']=($stand['pdf_settings']['block_lines_all']??false)===true;
        $settings['line_styles']=\App\Services\PdfLineStyleService::captured($stand);
        $css=$views->render('offers/pdf/styles',['settings'=>$settings,'marginLeft'=>$settings['margin_left'],
            'marginRight'=>$settings['margin_right'],'fontFamily'=>$settings['font_family'],'fontSizeBase'=>$settings['font_size_base'],
            'signatureTextFontSize'=>$signatureSize,'freightMatrixRowPadding'=>$padding,
            'freightMatrixLargeRowPadding'=>\App\Services\FreightMatrixPdfSpacingService::capturedTiers($stand) === null ? \App\Services\FreightMatrixPdfSpacingService::captured($stand) : null]);
        $cover=\App\Services\OfferPdfCoverLayout::fromStand($stand);
        $pageHeading=\App\Services\OfferPdfPageHeading::fromStand($stand,$cover,$settings['font_size_heading']);
        $existingHeader=$legacy!==null||$values['pdf_header_text']===''?'':'<div>'.htmlspecialchars($values['pdf_header_text'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</div>';
        if($pageHeading!==null){
            $settings['margin_top']=\App\Services\OfferPdfPageHeading::contentTopMm($pageHeading,$settings['margin_top']);
            if($existingHeader!=='')$settings['margin_top']+=8;
        }
        $repeatedHeader=$pageHeading!==null?\App\Services\OfferPdfPageHeading::html($pageHeading,$settings['margin_left']).$existingHeader:$existingHeader;
        $deferred=\App\Services\OfferPdfPageHeading::skipsFirstPage($pageHeading);
        return ['settings'=>$settings,'css'=>$css,'footer_html'=>$footer,
            // Cover with its own heading position: page 1 keeps only the existing header, page 2+ the repeated heading.
            'header_html'=>$deferred?$existingHeader:$repeatedHeader,
            'deferred_header_html'=>$deferred?$repeatedHeader:null,
            'header_top_mm'=>$pageHeading['top_mm']??9,
            'repeat_page_heading'=>$pageHeading!==null];
    }
    /** Shared identity contract for pure presentation adapters. */
    public static function assertStand(array $stand): void
    {
        $tenant=(int)($stand['tenant_id']??0);
        $offer=$stand['content']['offer']??[];
        if ($tenant<1 || (int)($offer['tenant_id']??0)!==$tenant || (int)($stand['design']['tenant_id']??0)!==$tenant
            || (int)($offer['id']??0)<1 || (int)$offer['id']!==(int)($stand['offer_id']??0)) {
            throw new DomainException('Inkonsistenter PDF-Datenstand.');
        }
        $recipient=$stand['parties']['recipient']??null;
        if (!is_array($recipient) || (int)($recipient['id']??0)!==(int)($offer['customer_id']??0)) {
            throw new DomainException('PDF-Empfängerstand fehlt.');
        }
    }

}
