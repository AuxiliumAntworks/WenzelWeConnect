<?php
declare(strict_types=1);
namespace App\Services;
use App\Pdf\SimplePdf;

/** Presentation only: receives the already selected PDF contacts, never looks up people. */
final class OfferPdfIntroContacts
{
    public const DATE_INDENT_MM = 12.0;

    public static function groups(?array $sales, ?array $processor): array
    {
        $groups=[];
        foreach ([['Ihr Kundenbetreuer',$sales,false],['Zuständige Kontaktperson für dieses Angebot:',$processor,true]] as [$heading,$contact,$showFunction]) {
            if (!$contact) continue;
            $lines=[];
            $values=[trim((string)($contact['name']??''))];
            if ($showFunction) $values[]=trim((string)($contact['function_title']??$contact['role_title']??''));
            foreach ($values as $value) if ($value!=='') $lines[]=['text'=>$value,'email'=>false];
            $email=trim((string)($contact['email']??''));
            if ($email!=='') $lines[]=['text'=>$email,'email'=>$showFunction && filter_var($email,FILTER_VALIDATE_EMAIL)!==false];
            $primary=$showFunction?'phone':'mobile';$fallback=$showFunction?'mobile':'phone';
            $phone=trim((string)($contact[$primary]??''));
            if ($phone==='') $phone=trim((string)($contact[$fallback]??''));
            if ($phone!=='') $lines[]=['text'=>$phone,'email'=>false];
            if ($lines) $groups[]=['heading'=>$heading,'lines'=>$lines];
        }
        return $groups;
    }

    public static function native(SimplePdf $pdf,float $left,float $width,float &$top,array $offer,array $layout,?array $sales,?array $processor,bool $skipDates=false,?array $revocationRow=null): void
    {
        if (!$skipDates) {
            $pdf->positionedParagraph($left,$width,$top,'Gültigkeit',10,12,true);
            foreach (OfferPdfIntroduction::dateRows($offer,'annual') as $index=>[$unused,$date]) {
                $labelTop=$top;$valueTop=$top;
                $pdf->positionedParagraph($left,self::DATE_INDENT_MM,$labelTop,$index===0?'von:':'bis:',10,12);
                $pdf->positionedParagraph($left+self::DATE_INDENT_MM,$width-self::DATE_INDENT_MM,$valueTop,$date,10,12);
                $top=max($labelTop,$valueTop);
            }
            if ($revocationRow!==null) $pdf->positionedParagraph($left,$width,$top,OfferValidityRevocation::groupedText($revocationRow),10,12);
        }
        foreach (self::groups($sales,$processor) as $group) {
            $top+=$pdf->mmToPt($layout['date_contact_gap_mm']);
            $pdf->positionedParagraph($left,$width,$top,$group['heading'],10,12,true);
            foreach ($group['lines'] as $line) $pdf->positionedParagraph($left,$width,$top,$line['text'],10,12);
        }
    }
}
