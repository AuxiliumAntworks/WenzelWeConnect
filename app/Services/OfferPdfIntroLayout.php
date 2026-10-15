<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\DatabaseSchema;
use PDO;

/** Stored template presentation; no template-name or ID based renderer decisions. */
final class OfferPdfIntroLayout
{
    public const PAYMENT_POSITIONS=['none'=>'Nicht auf dem Einleitungsblatt','right'=>'Rechts neben Gültigkeit'];
    public const CONTACT_LAYOUTS=['inline'=>'Kontaktperson neben Beschriftung','grouped'=>'Kontakte untereinander'];
    public const TITLE_DISPLAYS=['show'=>'Anzeigen','hide'=>'Ausblenden'];
    public const TEXT_DIVIDERS=['none'=>'Ohne Trennlinie','line'=>'Horizontale Trennlinie'];
    public const MODES=['legacy'=>'Bisherige Einleitung','metadata'=>'Mit Angebotsdaten'];
    public static function values(mixed $raw): array
    {
        if($raw===null||$raw==='')$raw=[];
        if(is_string($raw))try{$raw=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new \InvalidArgumentException('Ungültige Einleitungseinstellungen.',0,$e);}
        if(!is_array($raw)||array_diff(array_keys($raw),['layout','text_gap_mm','title_date_gap_mm','date_contact_gap_mm','contact_layout','contact_link_color','title_display','text_divider','sales_contact_display','payment_terms_position']))throw new \InvalidArgumentException('Ungültige Einleitungseinstellungen.');
        $mode=$raw['layout']??'legacy';
        if(!is_string($mode)||!isset(self::MODES[$mode]))throw new \InvalidArgumentException('Bitte eine gültige Einleitungsanordnung wählen.');
        $contacts=$raw['contact_layout']??'inline';
        if(!is_string($contacts)||!isset(self::CONTACT_LAYOUTS[$contacts]))throw new \InvalidArgumentException('Bitte eine gültige Kontaktanordnung wählen.');
        $linkColor=$raw['contact_link_color']??'#477e8e';
        if(!is_string($linkColor)||!preg_match('/^#[0-9a-fA-F]{6}$/D',$linkColor))throw new \InvalidArgumentException('Bitte eine gültige Linkfarbe wählen.');
        $result=['layout'=>$mode,'contact_layout'=>$contacts,'contact_link_color'=>strtolower($linkColor)];
        foreach(['payment_terms_position'=>[self::PAYMENT_POSITIONS,'none'],'title_display'=>[self::TITLE_DISPLAYS,'show'],'sales_contact_display'=>[self::TITLE_DISPLAYS,'show'],'text_divider'=>[self::TEXT_DIVIDERS,'none']] as $key=>[$choices,$default]) {
            $value=$raw[$key]??$default;
            if(!is_string($value)||!isset($choices[$value]))throw new \InvalidArgumentException('Bitte eine gültige Titel-, Kontakt- oder Trennlinienanzeige wählen.');
            $result[$key]=$value;
        }
        foreach(['text_gap_mm'=>50,'title_date_gap_mm'=>10,'date_contact_gap_mm'=>10] as $field=>$default){
            $gap=$raw[$field]??$default;
            if(!is_scalar($gap)||is_bool($gap))throw new \InvalidArgumentException('Bitte einen Abstand von 0 bis 80 mm eingeben.');
            $gap=str_replace(',','.',(string)$gap);
            if(!is_numeric($gap)||!is_finite((float)$gap)||(float)$gap<0||(float)$gap>80)throw new \InvalidArgumentException('Bitte einen Abstand von 0 bis 80 mm eingeben.');
            $result[$field]=round((float)$gap,2);
        }
        return $result;
    }
    public static function forOffer(PDO $pdo,array $offer): array
    {
        $id=(int)($offer['template_id']??0);
        if($id<1||!DatabaseSchema::cachedHasColumn($pdo,'offer_templates','pdf_intro_layout_json'))return self::values(null);
        $q=$pdo->prepare('SELECT pdf_intro_layout_json FROM offer_templates WHERE id=?');$q->execute([$id]);
        return self::values($q->fetchColumn()?:null);
    }
    public static function fromStand(array $stand): array
    {
        $id=(int)($stand['content']['offer']['template_id']??0);
        return self::values($stand['catalogs']['template'][$id]['pdf_intro_layout_json']??null);
    }
}
