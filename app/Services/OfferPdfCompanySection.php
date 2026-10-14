<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/** Template-owned PDF visibility; never removes saved offer blocks. */
final class OfferPdfCompanySection
{
    public static function enabled(array $template): bool
    {
        $value=$template['pdf_company_section_enabled']??null;
        if($value===null)return true;
        if(!in_array($value,[0,1,'0','1'],true))throw new \DomainException('Ungültige Unternehmensabschnitt-Einstellung.');
        return (int)$value===1;
    }

    public static function forOffer(PDO $pdo,array $offer): bool
    {
        $id=(int)($offer['template_id']??0);
        if($id<1||!DatabaseSchema::cachedHasColumn($pdo,'offer_templates','pdf_company_section_enabled'))return true;
        $q=$pdo->prepare('SELECT pdf_company_section_enabled FROM offer_templates WHERE id=?');$q->execute([$id]);
        return self::enabled($q->fetch(PDO::FETCH_ASSOC)?:[]);
    }

    public static function fromStand(array $stand): bool
    {
        $id=(int)($stand['content']['offer']['template_id']??0);
        return self::enabled($stand['catalogs']['template'][$id]??[]);
    }

    public static function blocks(array $blocks,bool $enabled): array
    {
        return $enabled?$blocks:array_values(array_filter($blocks,static fn(array $block):bool=>!OfferContactBlockService::isCompany($block)));
    }

    public static function rows(array $rows,bool $enabled): array
    {
        if($enabled)return $rows;
        $rows['blocks']=self::blocks($rows['blocks']??[],false);
        $numbers=OfferBlockNumberingService::visibleNumbers($rows['blocks']);
        foreach($rows['blocks'] as &$block)$block['display_number']=$numbers[(int)$block['id']]??'';
        unset($block);
        $rows['_contactPresentation']['company_hidden']=true;
        return $rows;
    }
}
