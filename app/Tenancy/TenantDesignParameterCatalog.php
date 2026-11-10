<?php
declare(strict_types=1);
namespace App\Tenancy;

use InvalidArgumentException;
use App\Services\LeadPdfDesignService;

/** Full catalog of the existing five design pages. Secrets and crawler policy are not design values. */
final class TenantDesignParameterCatalog
{
    public const DESIGN_KEYS = [
        'color_primary', 'color_main_action_light', 'color_background_dark', 'color_background_light', 'color_text', 'color_surface', 'color_card_circle',
        'button_text_color', 'button_background_color', 'button_border_color', 'button_hover_text_color',
        'button_hover_background_color', 'button_hover_border_color', 'button_focus_color',
        'button_primary_text_color', 'button_primary_background_color', 'button_primary_border_color',
        'button_primary_hover_text_color', 'button_primary_hover_background_color', 'button_primary_hover_border_color',
        'button_main_action_text_color', 'button_main_action_background_color', 'button_main_action_border_color',
        'button_main_action_hover_text_color', 'button_main_action_hover_background_color', 'button_main_action_hover_border_color',
        'button_danger_text_color', 'button_danger_background_color', 'button_danger_border_color',
        'button_danger_hover_text_color', 'button_danger_hover_background_color', 'button_danger_hover_border_color',
        'button_ghost_text_color', 'button_ghost_hover_text_color', 'button_ghost_hover_background_color', 'button_ghost_hover_border_color',
        'color_success', 'color_warning', 'color_danger', 'color_info', 'chart_revenue_color', 'chart_margin_color',
        'chart_team_color_1', 'chart_team_color_2', 'chart_team_color_3', 'chart_team_color_4',
        'chart_team_color_5', 'chart_team_color_6', 'chart_team_color_7', 'chart_team_color_8',
        'font_family', 'header_logo_height', 'login_logo_height', 'public_request_logo_height',
        'public_request_logo_height_mobile', 'main_nav_item_spacing', 'button_height_px', 'button_font_size_px',
        'button_font_weight', 'button_line_height_percent', 'button_text_transform', 'button_padding_horizontal_px',
        'button_content_gap_px', 'button_border_width_px', 'button_border_radius_px', 'button_icon_size_px',
        'button_shadow_x_px', 'button_shadow_y_px', 'button_shadow_blur_px', 'button_shadow_spread_px',
        'button_shadow_color', 'button_shadow_opacity_percent', 'button_hover_lift_px', 'button_transition_ms',
        'button_focus_width_px', 'button_disabled_opacity_percent',
        'toast_duration_ms', 'admin_brand_title',
        'admin_brand_subtitle', 'login_brand_subtitle', 'tab_design_style', 'tab_design_alignment',
        'tab_design_size', 'admin_footer_company_name', 'admin_footer_template', 'seo_noindex_nofollow',
    ];
    public const OFFER_KEYS = [
        'outlook_addin_font_size_pt',
        'pdf_margin_left_mm', 'pdf_margin_right_mm', 'pdf_margin_top_mm', 'pdf_margin_bottom_mm',
        'pdf_font_family', 'pdf_font_size_base', 'pdf_font_size_heading', 'pdf_engine', 'pdf_use_letterhead',
        'report_pdf_use_letterhead', 'pdf_footer_enabled', 'pdf_footer_left_template', 'pdf_footer_accent_color',
        'pdf_footer_dark_color', 'pdf_font_size_footer', 'pdf_font_size_description', 'pdf_font_size_offer_terms',
        'pdf_list_icon_size_mm', 'pdf_terms_list_icon_size_mm', 'pdf_freight_matrix_row_padding_mm', 'pdf_freight_matrix_large_row_padding_mm', 'pdf_freight_matrix_row_spacing_tiers',
        'pdf_customer_logo_max_width_mm', 'pdf_customer_logo_max_height_mm',
        'pdf_destination_pickup_icon', 'pdf_destination_delivery_icon', 'pdf_toc_enabled',
        'customer_document_font_family', 'customer_document_bold_font_family',
        'customer_document_heading_font_family', 'customer_document_heading_alignment',
        'customer_document_body_alignment',
        'customer_document_body_font_cut', 'customer_document_heading_font_cut',
        'customer_document_address_font_cut', 'customer_document_sender_font_cut',
        'customer_document_meta_label_font_cut',
        'customer_document_meta_value_font_cut',
        'customer_document_heading_italic', 'customer_document_heading_underline',
        'customer_document_font_size_pt', 'customer_document_heading_size_pt',
        'customer_document_line_height', 'customer_document_paragraph_spacing_mm',
        'customer_document_address_font_size_pt', 'customer_document_address_line_height_mm',
        'customer_document_sender_font_size_pt', 'customer_document_sender_margin_bottom_mm',
        'customer_document_first_margin_left_mm', 'customer_document_first_margin_right_mm',
        'customer_document_first_margin_top_mm', 'customer_document_first_margin_bottom_mm',
        'customer_document_following_margin_left_mm', 'customer_document_following_margin_right_mm',
        'customer_document_following_margin_top_mm', 'customer_document_following_margin_bottom_mm',
        'customer_document_meta_x_mm', 'customer_document_meta_y_mm',
        'customer_document_meta_width_mm', 'customer_document_meta_height_mm',
        'customer_document_meta_font_size_pt', 'customer_document_meta_line_height_mm',
        'customer_document_meta_date_gap_mm',
        'customer_document_meta_rows', 'customer_document_place', 'customer_document_sender_line',
    ];
    public const ASSET_KEYS = [
        'main_logo', 'main_logo_mail', 'main_logo_mail_dark', 'main_logo_dark', 'main_icon', 'site_favicon', 'login_background_image',
        'offer_letterhead_pdf', 'cooperation_letterhead_pdf', 'report_letterhead_pdf',
        'pdf_destination_pickup_icon_asset', 'pdf_destination_delivery_icon_asset',
        'pdf_intermodal_truck_icon_asset', 'pdf_intermodal_train_icon_asset',
    ];
    private const NUMBERS = [
            'outlook_addin_font_size_pt' => [8.0, 16.0, 11.0],
            'pdf_margin_left_mm' => [0.0, 100.0, 15.0],
            'pdf_margin_right_mm' => [0.0, 100.0, 15.0],
            'pdf_margin_top_mm' => [0.0, 100.0, 20.0],
            'pdf_margin_bottom_mm' => [0.0, 100.0, 20.0],
            'pdf_font_size_base' => [6.0, 18.0, 10.0],
            'pdf_font_size_heading' => [10.0, 30.0, 16.0],
            'pdf_font_size_footer' => [5.0, 12.0, 7.5],
            'pdf_font_size_description' => [5.0, 18.0, 9.0],
            'pdf_font_size_offer_terms' => [5.0, 18.0, 10.0],
            'pdf_list_icon_size_mm' => [1.0, 12.0, 3.2],
            'pdf_terms_list_icon_size_mm' => [1.0, 12.0, 3.2],
            'pdf_freight_matrix_row_padding_mm' => [0.0, 10.0, 2.0],
            'pdf_freight_matrix_large_row_padding_mm' => [0.0, 10.0, 0.5],
            'pdf_customer_logo_max_width_mm' => [1.0, 100.0, 60.0],
            'pdf_customer_logo_max_height_mm' => [1.0, 60.0, 18.0],
            'customer_document_font_size_pt' => [6.0, 16.0, 9.0],
            'customer_document_heading_size_pt' => [8.0, 24.0, 11.0],
            'customer_document_line_height' => [1.0, 2.5, 1.45],
            'customer_document_paragraph_spacing_mm' => [0.0, 15.0, 4.0],
            'customer_document_address_font_size_pt' => [5.0, 16.0, 9.0],
            'customer_document_address_line_height_mm' => [2.0, 10.0, 4.5],
            'customer_document_sender_font_size_pt' => [4.0, 12.0, 5.5],
            'customer_document_sender_margin_bottom_mm' => [0.0, 15.0, 5.0],
            'customer_document_first_margin_left_mm' => [0.0, 100.0, 15.0],
            'customer_document_first_margin_right_mm' => [0.0, 100.0, 15.0],
            'customer_document_first_margin_top_mm' => [0.0, 250.0, 112.0],
            'customer_document_first_margin_bottom_mm' => [0.0, 100.0, 20.0],
            'customer_document_following_margin_left_mm' => [0.0, 100.0, 15.0],
            'customer_document_following_margin_right_mm' => [0.0, 100.0, 15.0],
            'customer_document_following_margin_top_mm' => [0.0, 250.0, 20.0],
            'customer_document_following_margin_bottom_mm' => [0.0, 100.0, 20.0],
            'customer_document_meta_x_mm' => [10.0, 190.0, 128.0],
            'customer_document_meta_y_mm' => [20.0, 180.0, 80.0],
            'customer_document_meta_width_mm' => [35.0, 100.0, 67.0],
            'customer_document_meta_height_mm' => [8.0, 60.0, 18.0],
            'customer_document_meta_font_size_pt' => [5.0, 12.0, 7.0],
            'customer_document_meta_line_height_mm' => [2.0, 10.0, 4.0],
            'customer_document_meta_date_gap_mm' => [0.0, 30.0, 3.0],
        ];
    private const COLORS = [
            'color_card_circle' => '#82BC21', 'color_primary' => '#82BC21', 'color_main_action_light' => '#EAF6D5', 'color_background_dark' => '#111429',
            'button_text_color' => '#111429', 'button_background_color' => '#FFFFFF', 'button_border_color' => '#D0D5DD',
            'button_hover_text_color' => '#111429', 'button_hover_background_color' => '#F8FAFC',
            'button_hover_border_color' => '#98A2B3',
            'button_focus_color' => '#82BC21',
            'button_shadow_color' => '#111429',
            'button_primary_text_color' => '#111429', 'button_primary_background_color' => '#82BC21', 'button_primary_border_color' => '#82BC21',
            'button_primary_hover_text_color' => '#111429', 'button_primary_hover_background_color' => '#78AD1F', 'button_primary_hover_border_color' => '#78AD1F',
            'button_main_action_text_color' => '#2E7D32', 'button_main_action_background_color' => '#EAF6D5', 'button_main_action_border_color' => '#2E7D32',
            'button_main_action_hover_text_color' => '#FFFFFF', 'button_main_action_hover_background_color' => '#2E7D32', 'button_main_action_hover_border_color' => '#2E7D32',
            'button_danger_text_color' => '#FFFFFF', 'button_danger_background_color' => '#B42318', 'button_danger_border_color' => '#B42318',
            'button_danger_hover_text_color' => '#FFFFFF', 'button_danger_hover_background_color' => '#9E1F15', 'button_danger_hover_border_color' => '#9E1F15',
            'button_ghost_text_color' => '#111429', 'button_ghost_hover_text_color' => '#111429',
            'button_ghost_hover_background_color' => '#F8FAFC', 'button_ghost_hover_border_color' => '#D0D5DD',
            'color_background_light' => '#F5F5F5', 'color_text' => '#000000', 'color_surface' => '#FFFFFF',
            'color_success' => '#2E7D32', 'color_warning' => '#9A5B00', 'color_danger' => '#B42318',
            'color_info' => '#175CD3', 'chart_revenue_color' => '#82BC21', 'chart_margin_color' => '#111429',
            'chart_team_color_1' => '#82BC21', 'chart_team_color_2' => '#111429', 'chart_team_color_3' => '#2F6FA3',
            'chart_team_color_4' => '#E7A73D', 'chart_team_color_5' => '#8B5FBF', 'chart_team_color_6' => '#2A9D8F',
            'chart_team_color_7' => '#D96C6C', 'chart_team_color_8' => '#65758B',
        ];

    public const ACTIONS = ['project_action_color_accept','project_action_color_change','project_action_color_reject'];
    public const SPACING = ['spacing_inline_px','spacing_field_px','spacing_block_px','spacing_section_px','spacing_page_px'];
    public const PORTAL = ['customer_portal_logo_height','customer_portal_footer_label','customer_portal_footer_text','customer_portal_footer_website_label','customer_portal_footer_website_url','customer_portal_footer_imprint_label','customer_portal_footer_imprint_url'];
    public const FILES = [
        'main_logo'=>'main_logo', 'main_logo_mail'=>'main_logo_mail', 'main_logo_mail_dark'=>'main_logo_mail_dark', 'main_logo_dark'=>'main_logo_dark',
        'main_icon'=>'main_icon', 'site_favicon'=>'site_favicon', 'login_background_image'=>'login_background_image',
        'offer_letterhead_pdf'=>'offer_letterhead_pdf','cooperation_letterhead_pdf'=>'cooperation_letterhead_pdf','report_letterhead_pdf'=>'report_letterhead_pdf',
        'customer_document_letterhead_pdf'=>'customer_document_letterhead_pdf','customer_document_following_letterhead_pdf'=>'customer_document_following_letterhead_pdf',
        'pdf_destination_pickup_icon_file'=>'pdf_destination_pickup_icon_asset','pdf_destination_delivery_icon_file'=>'pdf_destination_delivery_icon_asset',
        'pdf_intermodal_truck_icon_file'=>'pdf_intermodal_truck_icon_asset','pdf_intermodal_train_icon_file'=>'pdf_intermodal_train_icon_asset',
    ];
    public static function fields(): array
    {
        static $fields;
        if ($fields !== null) return $fields;
        $fields=\App\Services\PdfLineStyleService::fields();
        foreach (self::DESIGN_KEYS as $key) {
            if ($key==='seo_noindex_nofollow') continue;
            $fields[$key]=['table'=>'design_settings','page'=>'design','type'=>'text','max'=>1000];
        }
        foreach (self::OFFER_KEYS as $key) $fields[$key]=['table'=>'offer_settings','page'=>'design','type'=>'text','max'=>3000];
        foreach (self::COLORS as $key=>$default) $fields[$key]+=['default'=>$default];
        foreach (self::COLORS as $key=>$default) $fields[$key]['type']='color';
        foreach (self::NUMBERS as $key=>[$min,$max,$default]) $fields[$key]=['table'=>'offer_settings','page'=>'design','type'=>'number','min'=>$min,'max'=>$max,'default'=>(string)$default];
        $uiNumbers=[
            'header_logo_height'=>[24,120,44],'login_logo_height'=>[40,260,92],
            'public_request_logo_height'=>[48,180,88],'public_request_logo_height_mobile'=>[36,120,58],
            'main_nav_item_spacing'=>[2,24,9],'button_height_px'=>[36,64,44],
            'button_font_size_px'=>[10,24,14],'button_font_weight'=>[400,900,800],
            'button_line_height_percent'=>[100,180,115],'button_padding_horizontal_px'=>[4,32,16],
            'button_content_gap_px'=>[0,20,8],'button_border_width_px'=>[0,4,1],'button_border_radius_px'=>[0,32,12],
            'button_icon_size_px'=>[12,32,18],'button_shadow_x_px'=>[-32,32,0],'button_shadow_y_px'=>[-32,32,4],
            'button_shadow_blur_px'=>[0,64,12],'button_shadow_spread_px'=>[-16,32,0],'button_shadow_opacity_percent'=>[0,100,12],
            'button_hover_lift_px'=>[0,4,1],'button_transition_ms'=>[0,1000,150],'button_focus_width_px'=>[0,8,3],
            'button_disabled_opacity_percent'=>[20,100,50],'toast_duration_ms'=>[1500,30000,5000],
        ];
        foreach ($uiNumbers as $key=>[$min,$max,$default]) $fields[$key]=['table'=>'design_settings','page'=>'design','type'=>'number','min'=>$min,'max'=>$max,'default'=>(string)$default];
        $enums=[
            'button_text_transform'=>['none','uppercase'],'tab_design_style'=>['modern','underline','cards'],
            'tab_design_alignment'=>['left','stretch'],'tab_design_size'=>['standard','compact'],
            'pdf_font_family'=>['Helvetica','Times-Roman','Courier','Montserrat'],'pdf_engine'=>['auto','mpdf','native'],
            'customer_document_heading_alignment'=>['left','center','right'],'customer_document_body_alignment'=>['left','justify'],
        ];
        foreach (['font_family','bold_font_family','heading_font_family'] as $suffix) $enums['customer_document_'.$suffix]=['Montserrat','Helvetica','Times','Courier'];
        foreach (['body','heading','address','sender','meta_label','meta_value'] as $part) $enums['customer_document_'.$part.'_font_cut']=['regular','semibold','bold'];
        foreach ($enums as $key=>$options) $fields[$key]=array_replace($fields[$key],['type'=>'enum','options'=>$options]);
        foreach (['pdf_use_letterhead','report_pdf_use_letterhead','pdf_footer_enabled','pdf_toc_enabled','customer_document_heading_italic','customer_document_heading_underline'] as $key) $fields[$key]['type']='bool';
        foreach (['pdf_footer_accent_color','pdf_footer_dark_color'] as $key) $fields[$key]['type']='color';
        foreach (LeadPdfDesignService::NUMBERS as $suffix=>[$label,$min,$max,$default]) $fields['lead_pdf_'.$suffix]=['table'=>'offer_settings','page'=>'design','type'=>'number','min'=>$min,'max'=>$max,'default'=>(string)$default];
        $fields['lead_pdf_font_family']=['table'=>'offer_settings','page'=>'design','type'=>'enum','options'=>array_keys(LeadPdfDesignService::FONTS),'default'=>''];
        foreach (self::ACTIONS as $i=>$key) $fields[$key]=['table'=>'offer_settings','page'=>'project-colors','type'=>'color','default'=>['#82BC21','#FBBA02','#D93025'][$i]];
        foreach (self::SPACING as $i=>$key) $fields[$key]=['table'=>'design_settings','page'=>'design-system','type'=>'spacing','min'=>4,'max'=>64,'default'=>(string)[8,12,16,24,32][$i]];
        foreach (self::PORTAL as $key) $fields[$key]=['table'=>'offer_settings','page'=>'customer-portal','type'=>str_ends_with($key,'_url')?'url':'text','max'=>10000];
        $fields['customer_portal_logo_height']=['table'=>'offer_settings','page'=>'customer-portal','type'=>'number','min'=>32,'max'=>220,'default'=>'76'];
        foreach (array_values(self::FILES) as $key) $fields['asset:'.$key]=['table'=>'branding_assets','page'=>'design','type'=>'asset'];
        $fields[\App\Services\FreightMatrixPdfSpacingTiers::KEY]['max']=20000;
        $fields['pdf_footer_left_template']['max']=60000; // Editor metadata; visible text remains bounded to 3000 characters.
        $defaults=[
            'font_family'=>'Montserrat','admin_brand_title'=>'Wenzel Admin','admin_brand_subtitle'=>'Angebots- und Kalkulationstool',
            'login_brand_subtitle'=>'Einheitlicher Backend-Zugang','admin_footer_company_name'=>'Wenzel Kalkulation',
            'pdf_use_letterhead'=>'1','report_pdf_use_letterhead'=>'1','pdf_footer_enabled'=>'1',
            'customer_document_heading_font_cut'=>'bold','customer_document_meta_label_font_cut'=>'semibold',
            'admin_footer_template'=>'{company} · Professioneller Admin-Bereich · {username} · {date} · {time}',
            'pdf_footer_left_template'=>'{{offer_number}} / {{customer_name}} / {{offer_date}}',
            'pdf_footer_accent_color'=>'#82BC21','pdf_footer_dark_color'=>'#111429',
            'customer_document_meta_rows'=>"Kundennummer|{customer.number}\nDokumentnummer|{document.number}",
            'customer_document_place'=>'Werndorf','customer_document_sender_line'=>'Wenzel Logistics GmbH - Am Terminal 5A - 8402 Werndorf',
            'customer_portal_footer_label'=>'Wenzel Logistics','customer_portal_footer_website_label'=>'Webseite',
            'customer_portal_footer_website_url'=>'https://www.wenzel-logistics.com','customer_portal_footer_imprint_label'=>'Impressum',
        ];
        foreach($fields as $key=>&$field){
            if(!array_key_exists('default',$field))$field['default']=$defaults[$key]??($field['type']==='enum'?$field['options'][0]:($field['type']==='bool'?'0':''));
        }unset($field);
        return $fields;
    }
    public static function keys(string $page): array
    {
        return array_keys(array_filter(self::fields(),static fn(array $f):bool=>$f['page']===$page));
    }
    /** Match the fallbacks of the retained forms when an absent legacy value is inherited. */
    public static function formValues(array $values): array
    {
        $result=[];
        foreach(self::fields() as $key=>$field)$result[$key]=$values[$key]??$field['default'];
        $dependencies=[
            'button_primary_background_color'=>'color_primary','button_primary_border_color'=>'color_primary',
            'button_primary_hover_background_color'=>'color_primary','button_primary_hover_border_color'=>'color_primary',
            'button_main_action_text_color'=>'color_success','button_main_action_border_color'=>'color_success',
            'button_main_action_background_color'=>'color_main_action_light',
            'button_main_action_hover_background_color'=>'color_success','button_main_action_hover_border_color'=>'color_success',
            'button_danger_background_color'=>'color_danger','button_danger_border_color'=>'color_danger',
            'button_danger_hover_background_color'=>'color_danger','button_danger_hover_border_color'=>'color_danger',
            'pdf_font_size_offer_terms'=>'pdf_font_size_base','pdf_terms_list_icon_size_mm'=>'pdf_list_icon_size_mm',
        ];
        foreach($dependencies as $key=>$source)if(($values[$key]??null)===null&&($values[$source]??null)!==null)$result[$key]=$values[$source];
        $result[\App\Services\FreightMatrixPdfSpacingTiers::KEY]=\App\Services\FreightMatrixPdfSpacingTiers::initial(
            $values[\App\Services\FreightMatrixPdfSpacingTiers::KEY]??null,
            $result['pdf_freight_matrix_large_row_padding_mm'], $result['pdf_freight_matrix_row_padding_mm']);
        return $result;
    }
    public static function validate(array $values): array
    {
        $fields=self::fields();
        foreach ($values as $key=>$value) {
            if (!isset($fields[$key])) throw new InvalidArgumentException('Unbekannter Designparameter: '.$key);
            // null is a captured, absent legacy value. It preserves each existing consumer's fallback.
            if ($value===null) continue;
            $f=$fields[$key];
            if ($f['type']==='asset') {
                if (!is_string($value)||($value!==''&&!preg_match('/^[a-f0-9]{64}$/D',$value))) throw new InvalidArgumentException('Ungültiger Medienbezug.');
                continue;
            }
            if (!is_string($value)||!mb_check_encoding($value,'UTF-8')) throw new InvalidArgumentException('Ungültiger Designwert: '.$key);
            $valid=match($f['type']) {
                'color'=>preg_match('/^#[0-9a-fA-F]{6}$/D',$value)===1,
                'bool'=>in_array($value,['0','1'],true),
                'enum'=>in_array($value,$f['options'],true),
                'number','spacing'=>is_numeric($value)&&is_finite((float)$value)&&(float)$value>=$f['min']&&(float)$value<=$f['max']&&($f['type']!=='spacing'||(float)$value===(float)(int)$value&&(int)$value%4===0),
                'url'=>$value===''||(filter_var($value,FILTER_VALIDATE_URL)!==false&&in_array(strtolower((string)parse_url($value,PHP_URL_SCHEME)),['https','http'],true)),
                default=>mb_strlen($value)<=($f['max']??3000)&&!preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$value),
            };
            if ($key===\App\Services\FreightMatrixPdfSpacingTiers::KEY && $value!=='') $values[$key]=\App\Services\FreightMatrixPdfSpacingTiers::json($value);
            if ($key==='pdf_footer_left_template') \App\Services\PdfFooterTemplateService::normalize($value);
            if ($key==='font_family') $valid=$valid&&preg_match('/^[\pL\pN ,_\-"\']+$/uD',$value)===1;
            if (!$valid) throw new InvalidArgumentException('Ungültiger Designwert: '.$key);
        }
        ksort($values);return $values;
    }
    public static function validateEffective(array $values): void
    {
        self::validate($values);
        $spaces=[];
        foreach (self::SPACING as $key) $spaces[]=(int)($values[$key]??self::fields()[$key]['default']);
        $sorted=$spaces;sort($sorted,SORT_NUMERIC);
        if ($sorted!==$spaces) throw new InvalidArgumentException('Die Abstände müssen von Inline bis Seite aufsteigend angeordnet sein.');
    }
}
