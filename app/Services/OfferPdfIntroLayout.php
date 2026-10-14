<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\DatabaseSchema;
use PDO;

/** Stored template presentation; no template-name or ID based renderer decisions. */
final class OfferPdfIntroLayout
{
    public const MODES=['legacy'=>'Bisherige Einleitung','metadata'=>'Mit Angebotsdaten'];
    public static function values(mixed $raw): array
    {
        if($raw===null||$raw==='')$raw=[];
        if(is_string($raw))try{$raw=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new \InvalidArgumentException('Ungültige Einleitungseinstellungen.',0,$e);}
        if(!is_array($raw)||array_diff(array_keys($raw),['layout','text_gap_mm','title_date_gap_mm','date_contact_gap_mm']))throw new \InvalidArgumentException('Ungültige Einleitungseinstellungen.');
        $mode=$raw['layout']??'legacy';
        if(!is_string($mode)||!isset(self::MODES[$mode]))throw new \InvalidArgumentException('Bitte eine gültige Einleitungsanordnung wählen.');
        $result=['layout'=>$mode];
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
