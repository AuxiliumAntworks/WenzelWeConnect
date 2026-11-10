<?php
declare(strict_types=1);
namespace App\Tenancy;
use InvalidArgumentException;
use App\Services\SvgSanitizer;

final class TenantDesignCatalog
{
    public const GROUPS=['colors'=>'Markenfarben','font'=>'Schrift','brand'=>'Markenbezeichnung','pdf'=>'PDF-Gestaltung','logo'=>'Logo'];
    /** key => [label, group, default, type] */
    public const FIELDS=[
        'color_primary'=>['Primärfarbe','colors','#82BC21','color'],
        'color_main_action_light'=>['Akzentfläche','colors','#EAF6D5','color'],
        'color_background_dark'=>['Dunkle Fläche','colors','#111429','color'],
        'color_background_light'=>['Hintergrund','colors','#F5F5F5','color'],
        'color_text'=>['Textfarbe','colors','#000000','color'],
        'color_surface'=>['Oberfläche','colors','#FFFFFF','color'],
        'chart_revenue_color'=>['Diagramm: Umsatz','colors','#82BC21','color'],
        'chart_margin_color'=>['Diagramm: Deckungsbeitrag','colors','#111429','color'],
        'font_family'=>['Oberflächenschrift','font','Montserrat','font'],
        'admin_brand_title'=>['Markenname','brand','WeConnect','text'],
        'admin_brand_subtitle'=>['Untertitel','brand','Arbeitsplattform','text'],
        'admin_footer_company_name'=>['Firma im Fußbereich','brand','WeConnect','text'],
        'header_logo_height'=>['Logo-Höhe (px)','logo','44','height'],
        'logo'=>['Logo','logo','','logo'],
        'pdf_font_family'=>['PDF-Schrift','pdf','Helvetica','font'],
        'pdf_font_size_base'=>['PDF-Textgröße (pt)','pdf','10','size'],
        'pdf_font_size_heading'=>['PDF-Überschrift (pt)','pdf','16','size'],
        'pdf_font_size_footer'=>['PDF-Fußzeile (pt)','pdf','8','size'],
        'pdf_footer_accent_color'=>['PDF-Akzentfarbe','pdf','#82BC21','color'],
        'pdf_footer_dark_color'=>['PDF-Textfarbe','pdf','#111429','color'],
        'pdf_header_text'=>['PDF-Kopftext','pdf','','text'],
        'pdf_footer_left_template'=>['PDF-Fußtext','pdf','','text'],
    ];
    public const FONTS=['Montserrat','Arial','Helvetica','DejaVu Sans','DejaVu Serif','Times New Roman','Courier New'];
    public static function defaults(): array {return array_map(static fn($f)=>$f[2],self::FIELDS);}
    public static function validate(array $values,bool $base=false): array
    {
        if(array_diff(array_keys($values),array_keys(self::FIELDS)))throw new InvalidArgumentException('Unbekannte Designwerte.');
        if($base && count($values)!==count(self::FIELDS))throw new InvalidArgumentException('Das Grunddesign muss vollständig sein.');
        foreach($values as $key=>&$value) {
            if(!is_string($value))throw new InvalidArgumentException('Ungültiger Designwert.');
            $type=self::FIELDS[$key][3];$value=trim($value);
            $valid=match($type) {
                'color'=>preg_match('/^#[0-9a-fA-F]{6}$/D',$value)===1,
                'font'=>in_array($value,self::FONTS,true),
                'height'=>ctype_digit($value)&&(int)$value>=10&&(int)$value<=240,
                'size'=>is_numeric($value)&&(float)$value>=6&&(float)$value<=36,
                'text'=>mb_check_encoding($value,'UTF-8')&&mb_strlen($value)<=190&&!preg_match('/[\x00-\x1f\x7f]/u',$value),
                'logo'=>true,
            };
            if(!$valid)throw new InvalidArgumentException('Ungültiger Wert: '.self::FIELDS[$key][0]);
            if($type==='color')$value=strtoupper($value);
            if($type==='size')$value=(string)(float)$value;
            if($type==='logo' && $value!=='') {
                if(!preg_match('~^data:(image/(?:png|jpeg|svg\+xml));base64,([A-Za-z0-9+/=]+)$~D',$value,$m))throw new InvalidArgumentException('Ungültiges Logo.');
                $bytes=base64_decode($m[2],true);
                if($bytes===false || self::logo($bytes,$m[1])!==$value)throw new InvalidArgumentException('Ungültiges Logoformat.');
            }
        }unset($value);
        ksort($values);return $values;
    }
    public static function logo(string $bytes,string $mime): string
    {
        if(strlen($bytes)>524288)throw new InvalidArgumentException('Logo maximal 512 KB.');
        if($mime==='image/svg+xml') {
            try{$bytes=\App\Services\SvgSelfContained::fromUpload($bytes);}catch(\RuntimeException $e){throw new InvalidArgumentException($e->getMessage());}
            // Logos must be self-contained; never fetch external resources.
            if(preg_match('~(?:href|src)\s*=\s*["\'](?!#)|url\s*\(|@import~i',$bytes))throw new InvalidArgumentException('SVG-Logo darf keine externen Referenzen enthalten.');
        } else {
            $size=@getimagesizefromstring($bytes);
            if(!$size || !in_array($mime,['image/png','image/jpeg'],true)||$size['mime']!==$mime||$size[0]>4096||$size[1]>4096)throw new InvalidArgumentException('Logo muss PNG, JPEG oder SVG sein (maximal 4096 × 4096 Pixel).');
        }
        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }
}
