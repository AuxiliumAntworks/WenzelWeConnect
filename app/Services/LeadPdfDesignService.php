<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class LeadPdfDesignService
{
    /** Label, minimum, maximum, default, group. Units are part of the labels. */
    public const NUMBERS = [
        'margin_top_mm'=>['Oben (mm)',5,100,15,'Seitenränder'],
        'margin_bottom_mm'=>['Unten (mm)',5,60,20,'Seitenränder'],
        'margin_left_mm'=>['Links (mm)',5,40,15,'Seitenränder'],
        'margin_right_mm'=>['Rechts (mm)',5,40,15,'Seitenränder'],
        'font_size_base'=>['Fließtext (pt)',8,14,10,'Schriftgrößen'],
        'title_size_pt'=>['Leadbericht (pt)',14,30,22,'Schriftgrößen'],
        'subject_size_pt'=>['Leadbezeichnung (pt)',9,20,12,'Schriftgrößen'],
        'status_size_pt'=>['Leadstatus (pt)',8,16,11,'Schriftgrößen'],
        'section_size_pt'=>['Bereichsüberschriften (pt)',10,20,14,'Schriftgrößen'],
        'first_section_gap_mm'=>['Vor Stammdaten (mm)',0,20,4,'Abstände'],
        'section_gap_mm'=>['Vor weiteren Bereichen (mm)',0,20,6,'Abstände'],
        'row_padding_mm'=>['Tabellenzellen oben/unten (mm)',0.5,4,1.25,'Abstände'],
    ];
    public const FONTS = [''=>'Globale PDF-Schrift übernehmen','Montserrat'=>'Montserrat','Helvetica'=>'Helvetica','Times-Roman'=>'Times','Courier'=>'Courier'];

    public static function normalize(array $values): array
    {
        $result = [];
        foreach (self::NUMBERS as $key=>[$label,$min,$max,$default]) {
            $raw = $values[$key] ?? $default;
            $number = is_scalar($raw) ? str_replace(',', '.', (string)$raw) : '';
            $result[$key] = is_numeric($number) && is_finite((float)$number) ? (float)max($min,min($max,(float)$number)) : (float)$default;
        }
        $font = $values['font_family'] ?? '';
        $result['font_family'] = is_string($font) && array_key_exists($font,self::FONTS) ? $font : '';
        return $result;
    }

    public static function load(PDO $pdo): array
    {
        $values = [];
        foreach (self::NUMBERS as $key=>$definition) $values[$key] = OfferSettingStore::get($pdo,'lead_pdf_'.$key,(string)$definition[3]);
        $values['font_family'] = OfferSettingStore::get($pdo,'lead_pdf_font_family','');
        return self::normalize($values);
    }

    /** Existing design settings authorization and CSRF checks apply in the controller. */
    public static function save(PDO $pdo, array $post): void
    {
        $values = [];
        foreach ([...array_keys(self::NUMBERS),'font_family'] as $key) {
            if (array_key_exists('lead_pdf_'.$key,$post)) $values[$key] = $post['lead_pdf_'.$key];
        }
        $normalized = self::normalize($values);
        foreach ($values as $key=>$raw) {
            $isFont = $key === 'font_family';
            $value = $isFont ? $normalized[$key] : rtrim(rtrim(number_format($normalized[$key],2,'.',''),'0'),'.');
            OfferSettingStore::save($pdo,'lead_pdf_'.$key,$value,$isFont?'text':'number','Leadbericht: '.($isFont?'Schriftart':self::NUMBERS[$key][0]));
        }
    }
}
