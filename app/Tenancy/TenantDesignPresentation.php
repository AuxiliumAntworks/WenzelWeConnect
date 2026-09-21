<?php
declare(strict_types=1);
namespace App\Tenancy;
final class TenantDesignPresentation
{
    public static function pdfCss(array $v): string
    {
        $v=TenantDesignCatalog::validate($v,true);
        return '.tenant-design-paper{font-family:"'.$v['pdf_font_family'].'",sans-serif;font-size:'.$v['pdf_font_size_base'].'pt;color:'.$v['pdf_footer_dark_color'].'}.tenant-design-paper h2{font-size:'.$v['pdf_font_size_heading'].'pt}.tenant-design-paper header,.tenant-design-paper footer{border-color:'.$v['pdf_footer_accent_color'].'}.tenant-design-paper footer{font-size:'.$v['pdf_font_size_footer'].'pt}.tenant-design-paper img{height:'.$v['header_logo_height'].'px}';
    }
}
