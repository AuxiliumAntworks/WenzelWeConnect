<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/** Validated, template-owned cover values; absent values retain the original output. */
final class OfferPdfCoverLayout
{
    public const MODES = ['legacy'=>'Bisheriges Deckblatt', 'stacked'=>'Titel und Empfänger untereinander', 'heading_top'=>'Angebot und Nummer oben'];
    public const HEADING_CASES = ['original'=>'Wie gespeichert', 'upper'=>'Großbuchstaben'];
    public const CUSTOMER_NAME_WEIGHTS = ['regular'=>'Normal', 'bold'=>'Fett'];
    public const TITLE_PRESENTATIONS = ['legacy'=>'Bisherige Darstellung', 'content_heading'=>'Wie Hauptüberschriften am Inhaltsbeginn'];
    public const VALIDITY_DISPLAYS = ['legacy'=>'Gültig bis: Enddatum', 'range'=>'Gültigkeit: Startdatum bis Enddatum'];
    public const COLLI_LAYOUTS = ['legacy'=>'Bisherige Colliaufstellung', 'compact'=>'Kompakte Colliaufstellung'];
    public const SECTION_STYLES = ['legacy'=>'Bisherige Darstellung', 'labeled'=>'Beschriftungen und Linien'];
    public const TYPOGRAPHY_KEYS = ['metadata_line_style','block_line_style','section_style','validity_display','title_presentation','heading_case','number_font_size_pt','customer_name_weight','heading_top_number_font_size_pt','heading_top_case'];
    public const REPEAT_MODES = ['cover_only'=>'Nur auf Deckblatt und Einleitung', 'all_pages'=>'Auf jeder PDF-Seite'];
    public const OPTIONAL_FIELDS = [
        'customer_logo_gap_mm'=>['Abstand Kundenlogo (mm)',0,0,50],
    ];
    public const FIELDS = [
        'left_mm'=>['Abstand links (mm)',20,5,80],
        'top_mm'=>['Abstand oben (mm)',15,5,60],
        'title_gap_mm'=>['Freiraum vor Angebotstitel (mm)',50,0,80],
        'recipient_gap_mm'=>['Freiraum vor Logo / Empfänger (mm)',50,0,80],
    ];

    public static function values(mixed $raw): array
    {
        if ($raw === null || $raw === '') $raw = [];
        if (is_string($raw)) {
            try { $raw = json_decode($raw,true,16,JSON_THROW_ON_ERROR); }
            catch (\JsonException $e) { throw new \InvalidArgumentException('Ungültige Deckblatteinstellungen.',0,$e); }
        }
        if (!is_array($raw) || array_diff(array_keys($raw),['layout',...array_keys(self::FIELDS),...array_keys(self::OPTIONAL_FIELDS),...self::TYPOGRAPHY_KEYS,...OfferPdfCoverCompany::KEYS,...OfferPdfCoverArrangement::KEYS,'repeat_heading_pages','colli_layout'])) throw new \InvalidArgumentException('Ungültige Deckblatteinstellungen.');
        $mode=$raw['layout']??'legacy';
        if (!is_string($mode) || !isset(self::MODES[$mode])) throw new \InvalidArgumentException('Bitte eine gültige Deckblattanordnung wählen.');
        $result=['layout'=>$mode];
        foreach(self::FIELDS + self::OPTIONAL_FIELDS as $key=>[$label,$default,$min,$max]) {
            if (isset(self::OPTIONAL_FIELDS[$key]) && !array_key_exists($key,$raw)) continue;
            $v=isset(self::OPTIONAL_FIELDS[$key])?$raw[$key]:($raw[$key]??$default);
            if (!is_int($v) && !is_float($v) && !is_string($v)) throw new \InvalidArgumentException($label.': Bitte eine Zahl eingeben.');
            $v=str_replace(',','.',(string)$v);
            if (!is_numeric($v) || !is_finite((float)$v) || (float)$v<$min || (float)$v>$max) throw new \InvalidArgumentException($label.': Zulässig sind '.$min.' bis '.$max.'.');
            $result[$key]=round((float)$v,2);
        }
        // Optional keys retain the exact legacy settings contract and old captured stands.
        if (array_key_exists('heading_case',$raw)) {
            if (!is_string($raw['heading_case']) || !isset(self::HEADING_CASES[$raw['heading_case']])) throw new \InvalidArgumentException('Ungültige Schreibweise für Überschrift und Nummer.');
            $result['heading_case']=$raw['heading_case'];
        }
        if (array_key_exists('number_font_size_pt',$raw)) {
            $size=$raw['number_font_size_pt'];
            if ((!is_string($size)&&!is_int($size)&&!is_float($size)) || !is_numeric(str_replace(',','.',(string)$size))) throw new \InvalidArgumentException('Bitte eine Schriftgröße von 6 bis 30 pt eingeben.');
            $size=(float)str_replace(',','.',(string)$size);
            if (!is_finite($size)||$size<6||$size>30) throw new \InvalidArgumentException('Bitte eine Schriftgröße von 6 bis 30 pt eingeben.');
            $result['number_font_size_pt']=round($size,2);
        }
        if (array_key_exists('customer_name_weight',$raw)) {
            if (!is_string($raw['customer_name_weight']) || !isset(self::CUSTOMER_NAME_WEIGHTS[$raw['customer_name_weight']])) throw new \InvalidArgumentException('Ungültige Schriftstärke für den Kundennamen.');
            $result['customer_name_weight']=$raw['customer_name_weight'];
        }
        if (array_key_exists('repeat_heading_pages',$raw)) {
            if (!is_string($raw['repeat_heading_pages']) || !isset(self::REPEAT_MODES[$raw['repeat_heading_pages']])) throw new \InvalidArgumentException('Ungültige Wiederholung der Angebotsüberschrift.');
            $result['repeat_heading_pages']=$raw['repeat_heading_pages'];
        }
        if (array_key_exists('heading_top_number_font_size_pt',$raw)) {
            $size=$raw['heading_top_number_font_size_pt'];
            if ((!is_string($size)&&!is_int($size)&&!is_float($size)) || !is_numeric(str_replace(',','.',(string)$size))) throw new \InvalidArgumentException('Bitte eine Schriftgröße von 6 bis 30 pt eingeben.');
            $size=(float)str_replace(',','.',(string)$size);
            if (!is_finite($size)||$size<6||$size>30) throw new \InvalidArgumentException('Bitte eine Schriftgröße von 6 bis 30 pt eingeben.');
            $result['heading_top_number_font_size_pt']=round($size,2);
        }
        if (array_key_exists('heading_top_case',$raw)) {
            if (!is_string($raw['heading_top_case']) || !isset(self::HEADING_CASES[$raw['heading_top_case']])) throw new \InvalidArgumentException('Ungültige Schreibweise für die obere Deckblattüberschrift.');
            $result['heading_top_case']=$raw['heading_top_case'];
        }
        if (array_key_exists('title_presentation',$raw)) {
            if (!is_string($raw['title_presentation']) || !isset(self::TITLE_PRESENTATIONS[$raw['title_presentation']])) throw new \InvalidArgumentException('Ungültige Darstellung des Angebotstitels.');
            $result['title_presentation']=$raw['title_presentation'];
        }
        if (array_key_exists('validity_display',$raw)) {
            if (!is_string($raw['validity_display']) || !isset(self::VALIDITY_DISPLAYS[$raw['validity_display']])) throw new \InvalidArgumentException('Ungültige Darstellung der Gültigkeit.');
            $result['validity_display']=$raw['validity_display'];
        }
        if (array_key_exists('colli_layout',$raw)) {
            if (!is_string($raw['colli_layout']) || !isset(self::COLLI_LAYOUTS[$raw['colli_layout']])) throw new \InvalidArgumentException('Ungültige Colliaufstellung.');
            $result['colli_layout']=$raw['colli_layout'];
        }
        if (array_key_exists('section_style',$raw)) {
            if (!is_string($raw['section_style']) || !isset(self::SECTION_STYLES[$raw['section_style']])) throw new \InvalidArgumentException('Ungültige Deckblattgliederung.');
            $result['section_style']=$raw['section_style'];
        }
        foreach (['metadata_line_style','block_line_style'] as $lineKey) {
            if (!array_key_exists($lineKey,$raw)) continue;
            if (!is_string($raw[$lineKey]) || !isset(PdfLineStyleService::SELECTIONS[$raw[$lineKey]])) throw new \InvalidArgumentException('Ungültige Linienart.');
            $result[$lineKey]=$raw[$lineKey];
        }
        return $result + OfferPdfCoverCompany::values($raw) + OfferPdfCoverArrangement::values($raw);
    }

    /** Existing metadata row; absent template settings preserve old documents. */
    public static function validityRow(array $offer, array $layout, ?string $untilDisplay = null): ?array
    {
        if (($layout['validity_display'] ?? 'legacy') !== 'range') {
            return ['Gültig bis', $untilDisplay ?? (string)(($offer['valid_until'] ?? '') ?: '-')];
        }
        $date = static function(mixed $value): string {
            if ($value === null || $value === '') return '-';
            if (!is_string($value)) throw new \DomainException('Ungültiges Gültigkeitsdatum.');
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if (!$parsed || $parsed->format('Y-m-d') !== $value) throw new \DomainException('Ungültiges Gültigkeitsdatum.');
            return $value;
        };
        $from = $date($offer['valid_from'] ?? null);
        $until = $date($offer['valid_until'] ?? null);
        if ($from === '-') return $until === '-' ? null : ['Gültig bis', $until];
        return ['Gültigkeit', $from.' bis '.$until];
    }

    public static function titleAtContentStart(array $layout): bool
    {
        return ($layout['layout']??'legacy')==='heading_top' && ($layout['title_presentation']??'legacy')==='content_heading';
    }

    public static function headingText(string $text,array $layout): string
    {
        return ($layout['heading_case']??'original')==='upper' ? mb_strtoupper($text,'UTF-8') : $text;
    }

    public static function numberFontSize(array $layout): float
    {
        return (float)($layout['number_font_size_pt']??10);
    }

    public static function headingTopText(string $text,array $layout): string
    {
        return ($layout['heading_top_case']??'original')==='upper' ? mb_strtoupper($text,'UTF-8') : $text;
    }

    public static function headingTopNumberFontSize(array $layout): float
    {
        return (float)($layout['heading_top_number_font_size_pt']??20);
    }

    public static function labeledSections(array $layout): bool
    {
        return ($layout['layout']??'legacy')==='stacked' && ($layout['section_style']??'legacy')==='labeled';
    }

    public static function customerNameBold(array $layout): bool
    {
        return ($layout['customer_name_weight']??'regular')==='bold';
    }

    public static function forOffer(PDO $pdo,array $offer): array
    {
        $id=(int)($offer['template_id']??0);
        if ($id<1 || !DatabaseSchema::cachedHasColumn($pdo,'offer_templates','pdf_cover_layout_json')) return self::values(null);
        $q=$pdo->prepare('SELECT pdf_cover_layout_json FROM offer_templates WHERE id=?');$q->execute([$id]);
        return self::values($q->fetchColumn()?:null);
    }

    public static function fromStand(array $stand): array
    {
        $id=(int)($stand['content']['offer']['template_id']??0);
        return self::values($stand['catalogs']['template'][$id]['pdf_cover_layout_json']??null);
    }
}
