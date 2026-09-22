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
        // Geometry is explicit renderer policy until tenant-specific geometry settings exist.
        $settings=['margin_left'=>15.0,'margin_right'=>15.0,'margin_top'=>20.0,'margin_bottom'=>20.0,
            'font_family'=>$values['pdf_font_family'],'font_size_base'=>(float)$values['pdf_font_size_base'],
            'font_size_heading'=>(float)$values['pdf_font_size_heading']];
        $recipient=$stand['parties']['recipient'];
        $date=(string)($offer['offer_date']??'');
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
        $left=strtr($values['pdf_footer_left_template'],$tokens);
        $views=new ViewRenderer();
        $footer=$views->render('offers/pdf/footer',['left'=>$left,'accent'=>$values['pdf_footer_accent_color'],
            'dark'=>$values['pdf_footer_dark_color'],'fontSize'=>(float)$values['pdf_font_size_footer']]);
        $css=$views->render('offers/pdf/styles',['settings'=>$settings,'marginLeft'=>$settings['margin_left'],
            'marginRight'=>$settings['margin_right'],'fontFamily'=>$settings['font_family'],'fontSizeBase'=>$settings['font_size_base'],
            'signatureTextFontSize'=>$settings['font_size_base'],'freightMatrixRowPadding'=>'2.00']);
        return ['settings'=>$settings,'css'=>$css,'footer_html'=>$footer,
            'header_html'=>$values['pdf_header_text']===''?'':'<div>'.htmlspecialchars($values['pdf_header_text'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</div>'];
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
