<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Transitional Wenzel document settings; never inherited by another tenant. */
final class TenantOfferPdfSettings
{
    private const DEFAULTS = [
        'pdf_margin_left_mm'=>'15', 'pdf_margin_right_mm'=>'15', 'pdf_margin_top_mm'=>'20', 'pdf_margin_bottom_mm'=>'20',
        'pdf_font_family'=>'Helvetica', 'pdf_font_size_base'=>'10', 'pdf_font_size_heading'=>'16',
        'pdf_footer_enabled'=>'1', 'pdf_font_size_footer'=>'', 'pdf_footer_accent_color'=>'#82BC21',
        'pdf_footer_left_template'=>'{offer_number} / {customer_name} / {offer_date}',
        'pdf_freight_matrix_row_padding_mm'=>'2',
        'pdf_font_size_description'=>'', 'pdf_use_letterhead'=>'1', 'pdf_toc_enabled'=>'0',
        'pdf_font_size_offer_terms'=>'',
        'pdf_list_icon_size_mm'=>'3.2','pdf_terms_list_icon_size_mm'=>'',
    ];

    public function capture(PDO $pdo, int $tenant): array
    {
        if (!$pdo->inTransaction()) throw new \LogicException('PDF settings require snapshot transaction');
        $query=$pdo->prepare('SELECT code FROM app_tenants WHERE id=?');$query->execute([$tenant]);
        $code=$query->fetchColumn();
        if ($code===false) throw new DomainException('PDF-Mandant fehlt.');
        $footer = \App\Services\TenantPdfFooterTemplateReader::read($pdo,$tenant);
        $extra = $footer === null ? [] : ['footer_template'=>$footer];
        $matrixSpacing=\App\Services\FreightMatrixPdfSpacingService::readSettings($pdo,$tenant,$code==='wenzel');
        $extra['freight_matrix_large_row_padding_mm']=$matrixSpacing['legacy_mm'];
        if ($matrixSpacing['tiers'] !== null) $extra['freight_matrix_row_spacing_tiers']=json_encode($matrixSpacing['tiers'],JSON_THROW_ON_ERROR);
        $extra['block_lines_subheadings_only']=true;
        $extra['block_lines_all']=true; // Capture rollout version; historical stands keep their original headings.
        $extra['line_styles']=\App\Services\PdfLineStyleService::read($pdo,$tenant,$code==='wenzel');
        if ($code === 'wenzel' || \App\Services\TenantPdfFooterTemplateReader::active($pdo)) {
            $extra['customer_logo_limits'] = \App\Services\OfferCustomerLogoService::read($pdo, $tenant, $code === 'wenzel');
        }
        if ($code!=='wenzel') return ['tenant_id'=>$tenant,'source'=>'tenant_design'] + $extra;
        $keys=array_keys(self::DEFAULTS);
        $query=$pdo->prepare('SELECT setting_key,setting_value FROM offer_settings WHERE is_active=1 AND setting_key IN ('.implode(',',array_fill(0,count($keys),'?')).')');
        $query->execute($keys);$raw=$query->fetchAll(PDO::FETCH_KEY_PAIR);$values=[];
        foreach(self::DEFAULTS as $key=>$default){
            $value=(string)($raw[$key]??'');
            $values[$key]=$value!==''?$value:$default;
        }
        // Preserve the existing older-installation footer-size fallback, only for Wenzel.
        if ($values['pdf_font_size_footer']==='') {
            if (\App\Core\DatabaseSchema::tableExists($pdo,'design_settings')) {
                $query=$pdo->prepare('SELECT setting_value FROM design_settings WHERE setting_key=? LIMIT 1');
                $query->execute(['pdf_font_size_footer']);
                $fallback=$query->fetchColumn();
                $values['pdf_font_size_footer']=$fallback===false||$fallback===null?'':(string)$fallback;
            }
            if ($values['pdf_font_size_footer']==='') $values['pdf_font_size_footer']='7.5';
        }
        return ['tenant_id'=>$tenant,'source'=>'wenzel_offer_settings','values'=>$values]
            + $extra + ['footer_template'=>$values['pdf_footer_left_template']];
    }

    public static function legacyValues(array $stand): ?array
    {
        $captured=$stand['pdf_settings']??null;
        if ($captured===null) return null;
        if (!is_array($captured)||(int)($captured['tenant_id']??0)!==(int)($stand['tenant_id']??0)) throw new DomainException('Fremder PDF-Einstellungsstand.');
        if (($captured['source']??'')==='tenant_design') return null;
        $values=$captured['values']??null;
        if (($captured['source']??'')!=='wenzel_offer_settings'||!is_array($values)||array_diff(array_keys(self::DEFAULTS),array_keys($values))) throw new DomainException('Unvollständiger PDF-Einstellungsstand.');
        foreach ($values as $value) if (!is_string($value)) throw new DomainException('Ungültiger PDF-Einstellungswert.');
        return $values;
    }

    /** Existing component font rules, evaluated solely from the captured settings. */
    public static function typography(array $stand): array
    {
        $legacy=self::legacyValues($stand);
        if($legacy===null){
            $design=TenantDesignCatalog::validate($stand['design']['values'],true);
            return ['base'=>(float)$design['pdf_font_size_base'],'description'=>(float)$design['pdf_font_size_base'],'color'=>$design['color_text'],'legacy'=>false];
        }
        $base=(float)str_replace(',','.',$legacy['pdf_font_size_base']);
        $base=max(6.0,min(18.0,$base>0?$base:10.0));
        $default=max(5.0,$base-1.0);
        $description=(float)str_replace(',','.',$legacy['pdf_font_size_description']);
        $description=max(5.0,min($base,$description>0?$description:$default));
        return ['base'=>$base,'description'=>$description,'color'=>'#111429','legacy'=>true];
    }

    /** Existing Wenzel terms font; null preserves the other tenants' current typography. */
    public static function termsFontSize(array $stand): ?float
    {
        $legacy=self::legacyValues($stand);
        if($legacy===null)return null;
        $default=self::typography($stand)['base'];
        $size=(float)str_replace(',','.',$legacy['pdf_font_size_offer_terms']);
        return max(5.0,min(18.0,$size>0?$size:$default));
    }

    /** Existing general/terms list geometry; other tenants retain their current 3.2 mm. */
    public static function listIconSize(array $stand,bool $terms=false): float
    {
        $legacy=self::legacyValues($stand);
        if($legacy===null)return 3.2;
        $general=max(1.0,min(12.0,(float)str_replace(',','.',$legacy['pdf_list_icon_size_mm'])));
        if(!$terms)return $general;
        $size=(float)str_replace(',','.',$legacy['pdf_terms_list_icon_size_mm']);
        return max(1.0,min(12.0,$size>0?$size:$general));
    }

}
