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
        $profile = \App\Services\TenantPdfFooterTemplateReader::profile($pdo,$tenant);
        $extra = $profile === null ? [] : ['footer_template'=>\App\Services\TenantPdfFooterTemplateReader::footerTemplate($profile)];
        $matrixSpacing=\App\Services\FreightMatrixPdfSpacingService::readSettings($pdo,$tenant,$code==='wenzel');
        $extra['freight_matrix_large_row_padding_mm']=$matrixSpacing['legacy_mm'];
        if ($matrixSpacing['tiers'] !== null) $extra['freight_matrix_row_spacing_tiers']=json_encode($matrixSpacing['tiers'],JSON_THROW_ON_ERROR);
        $extra['block_lines_subheadings_only']=true;
        $extra['block_lines_all']=true; // Capture rollout version; historical stands keep their original headings.
        $extra['line_styles']=\App\Services\PdfLineStyleService::read($pdo,$tenant,$code==='wenzel');
        if ($code === 'wenzel' || \App\Services\TenantPdfFooterTemplateReader::active($pdo)) {
            $extra['customer_logo_limits'] = \App\Services\OfferCustomerLogoService::read($pdo, $tenant, $code === 'wenzel');
        }
        // Eingestellte Seitenränder gelten für Mandanten-PDFs (Nutzerentscheidung 10.11.2026). Wenzel liest seine Ränder
        // seit 27.11.2026 (OP-017, Nutzerentscheidung) über wenzelRaw() ebenfalls aus dem Mandantendesign.
        if ($code!=='wenzel' && $profile!==null) $extra['margins']=\App\Services\TenantPdfFooterTemplateReader::margins($profile);
        if ($code!=='wenzel') return ['tenant_id'=>$tenant,'source'=>'tenant_design'] + $extra + self::captureTenantTerms($pdo,$tenant);
        $raw=self::wenzelRaw($pdo,$tenant);$values=[];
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

    /**
     * 27.11.2026 (OP-017, Wenzel-Umschaltung): Die Werte kommen aus dem Mandantendesign des Mandanten (eigener Wert vor
     * Grundwert), sobald die Design-Parameter aktiv sind – wie bei Matrixabständen, Linienstilen und Kundenlogo-Grenzen.
     * Die Wenzel-Darstellungslogik bleibt unverändert. Ohne aktives Profil gilt wie bisher offer_settings.
     */
    private static function wenzelRaw(PDO $pdo,int $tenant): array
    {
        $keys=array_keys(self::DEFAULTS);
        if(\App\Services\TenantPdfFooterTemplateReader::active($pdo)){
            $values=TenantDesignParameters::effectiveValues($pdo,$tenant);
            if($values===null)throw new DomainException('PDF-Einstellungsprofil fehlt.');
            $raw=[];
            foreach($keys as $key)if(array_key_exists($key,$values)){
                if(!is_scalar($values[$key])&&$values[$key]!==null)throw new DomainException('Ungültiger PDF-Einstellungswert.');
                $raw[$key]=(string)$values[$key];
            }
            return $raw;
        }
        $query=$pdo->prepare('SELECT setting_key,setting_value FROM offer_settings WHERE is_active=1 AND setting_key IN ('.implode(',',array_fill(0,count($keys),'?')).')');
        $query->execute($keys);return $query->fetchAll(PDO::FETCH_KEY_PAIR);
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

    /**
     * Nutzerauftrag 10.11.2026: Schriftgröße und Listenpunkt der Offert-/Übernahmebedingungen für
     * Mandanten außer Wenzel aus dem Mandanten-Design (Grundwert/eigene Werte), gilt für alle PDF-Vorlagen.
     * Nur diese zwei Designparameter werden angebunden; fehlen sie, bleibt die bisherige Typografie.
     * @return array{terms_typography?:array{font_size_pt:?string,list_icon_size_mm:?string}}
     */
    private static function captureTenantTerms(PDO $pdo,int $tenant): array
    {
        if(!TenantDesignParameters::enabled()||!\App\Core\DatabaseSchema::tableExists($pdo,'tenant_design_parameter_profiles'))return [];
        $q=$pdo->prepare('SELECT b.values_json base_values,p.values_json own_values FROM tenant_design_parameter_profiles b LEFT JOIN tenant_design_parameter_profiles p ON p.scope_id=? WHERE b.scope_id=0');
        $q->execute([$tenant]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if(!$row)return [];
        $base=json_decode((string)$row['base_values'],true,512,JSON_THROW_ON_ERROR);$own=json_decode((string)($row['own_values']??'{}'),true,512,JSON_THROW_ON_ERROR);
        if(!is_array($base)||!is_array($own))throw new DomainException('Ungültiges Mandanten-Design.');
        $values=array_replace($base,$own);$terms=[];
        foreach(self::TENANT_TERMS_KEYS as $source=>$target){
            $value=$values[$source]??null;
            if($value===null||$value===''){$terms[$target]=null;continue;}
            TenantDesignParameterCatalog::validate([$source=>$value]);
            $terms[$target]=(string)$value;
        }
        return $terms['font_size_pt']===null&&$terms['list_icon_size_mm']===null?[]:['terms_typography'=>$terms];
    }

    private const TENANT_TERMS_KEYS=['pdf_font_size_offer_terms'=>'font_size_pt','pdf_terms_list_icon_size_mm'=>'list_icon_size_mm'];

    /** Erfasster Mandantenwert der Bedingungstypografie; ältere Stände ohne Wert liefern null. */
    private static function tenantTerms(array $stand,string $key,float $min,float $max): ?float
    {
        $terms=$stand['pdf_settings']['terms_typography']??null;
        if($terms===null)return null;
        if(!is_array($terms)||array_keys($terms)!==array_values(self::TENANT_TERMS_KEYS))throw new DomainException('Ungültiger PDF-Bedingungsstand.');
        $value=$terms[$key];
        if($value===null)return null;
        if(!is_string($value)||!is_numeric($value)||(float)$value<$min||(float)$value>$max)throw new DomainException('Ungültiger PDF-Bedingungswert.');
        return (float)$value;
    }

    /** Existing Wenzel terms font; other tenants use their captured design value (null = current typography). */
    public static function termsFontSize(array $stand): ?float
    {
        $legacy=self::legacyValues($stand);
        if($legacy===null)return self::tenantTerms($stand,'font_size_pt',5.0,18.0);
        $default=self::typography($stand)['base'];
        $size=(float)str_replace(',','.',$legacy['pdf_font_size_offer_terms']);
        return max(5.0,min(18.0,$size>0?$size:$default));
    }

    /** Existing general/terms list geometry; other tenants: 3.2 mm, terms from their captured design value. */
    public static function listIconSize(array $stand,bool $terms=false): float
    {
        $legacy=self::legacyValues($stand);
        if($legacy===null)return $terms?(self::tenantTerms($stand,'list_icon_size_mm',1.0,12.0)??3.2):3.2;
        $general=max(1.0,min(12.0,(float)str_replace(',','.',$legacy['pdf_list_icon_size_mm'])));
        if(!$terms)return $general;
        $size=(float)str_replace(',','.',$legacy['pdf_terms_list_icon_size_mm']);
        return max(1.0,min(12.0,$size>0?$size:$general));
    }

}
