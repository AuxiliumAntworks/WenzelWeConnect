<?php
declare(strict_types=1);
namespace App\Services;
use App\Views\ViewRenderer;
use App\Pdf\SimplePdf;

/** Pure composition shared by live and captured rendering; only supplied PDF contacts. */
final class OfferPdfIntroduction
{
    public const VALUE_INDENT_MM = 30.0;
    /** Keep the introduction compatible with the earlier cover-position package. */
    public static function headingText(string $text,array $cover): string
    {
        return method_exists(OfferPdfCoverLayout::class,'headingText') ? OfferPdfCoverLayout::headingText($text,$cover) : $text;
    }
    public static function numberFontSize(array $cover): float
    {
        return method_exists(OfferPdfCoverLayout::class,'numberFontSize') ? OfferPdfCoverLayout::numberFontSize($cover) : 10.0;
    }
    public static function contactLines(array $processorLines): array
    {
        return array_values(array_filter(array_map('strval',$processorLines),static fn($v)=>trim($v)!==''));
    }
    private static function date(mixed $value): string
    {
        if($value===null||$value==='')return '-';
        if(!is_string($value))throw new \DomainException('Ungültiges Gültigkeitsdatum.');
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$value);
        if(!$date||$date->format('Y-m-d')!==$value)throw new \DomainException('Ungültiges Gültigkeitsdatum.');
        return $date->format('d.m.Y');
    }
    public static function dateRows(array $offer, ?string $templateKind): array
    {
        $from = self::date($offer['valid_from'] ?? null);
        $rows = [];
        if ($templateKind !== 'daily' || $from !== '-') $rows[] = ['Gültig von:', $from];
        $rows[] = ['Gültig bis:', self::date($offer['valid_until'] ?? null)];
        return $rows;
    }
    public static function afterCover(array $data): string
    {
        $break=$data['pageBreak'];$content=$data['introContentHtml']??'';
        if(empty($data['introSeparate'])||$content==='')return $break;
        $layout=OfferPdfIntroLayout::values($data['introLayout']??null);
        if($layout['layout']==='legacy')return $break.$content.$break;
        $cover=OfferPdfCoverLayout::values($data['coverLayout']??null);
        $margins=$data['introPageMargins']??['left'=>15,'right'=>15,'top'=>20,'bottom'=>20];
        $page=static function(array $values):string {
            $html='<pagebreak';
            foreach($values as $key=>$value)$html.=' margin-'.$key.'="'.number_format((float)$value,2,'.','').'mm"';
            return $html.' />';
        };
        $offer=$data['offer'];
        [$salesContact,$processorContact,$processorLines]=self::functionContacts($data['contactFunctionPdf']??$offer,$data['salesContact']??null,$data['processorContact']??null,$data['processorLines']??[]);
        return $page(array_replace($margins,['top'=>!empty($data['repeatPageHeading']) ? $margins['top'] : $cover['top_mm']]))
            .(new ViewRenderer())->render('offers/pdf/introduction',['headingLayout'=>$cover,'title'=>(string)($offer['title']??''),'dateRows'=>self::dateRows($offer,$data['pdfTemplateKind']??null),'revocationRow'=>$data['validityRevocationRow']??null,'revocationGroupedText'=>!empty($data['validityRevocationRow'])?OfferValidityRevocation::groupedText($data['validityRevocationRow']):'','paymentTerms'=>OfferPdfIntroPayment::enabled($layout,$data['pdfTemplateKind']??null)?(string)($data['introPaymentTerms']??''):'','contactLines'=>self::contactLines($processorLines),'contactGroups'=>OfferPdfIntroContacts::groups(($layout['sales_contact_display']??'show')==='show'?$salesContact:null,$processorContact),'documentLabel'=>$data['documentLabel'],'documentNumber'=>$data['documentNumber'],'content'=>$content,'layout'=>$layout,'leftOffsetMm'=>$cover['left_mm']-$margins['left'],'repeatPageHeading'=>!empty($data['repeatPageHeading'])])
            .$page($margins);
    }
    /** Angebotsweise Auswahl: Funktion der Personen nur in der Einleitung ausblenden, Deckblatt bleibt unverändert. */
    /** $source: bereits ermittelte Auswahl (erfasster Mandantenstand) oder die Angebotszeile. */
    private static function functionContacts(array $source,?array $sales,?array $processor,array $processorLines): array
    {
        $selection=$source!==[]&&array_diff_key($source,OfferContactFunctionPdfService::DEFAULTS)===[] ? OfferContactFunctionPdfService::normalize($source) : OfferContactFunctionPdfService::fromOffer($source);
        if ($selection['intro']) return [$sales,$processor,$processorLines];
        $processor=OfferContactFunctionPdfService::withoutFunction($processor);
        return [OfferContactFunctionPdfService::withoutFunction($sales),$processor,$processor!==null?OfferPdfDocumentService::coverContactLines($processor):$processorLines];
    }
    private static function nativeTextGap(SimplePdf $pdf,float $left,float $width,float &$top,array $layout): void
    {
        $gap=$pdf->mmToPt($layout['text_gap_mm']);
        if (($layout['text_divider']??'none')==='line') {
            $top+=$gap/2;
            $pdf->line($pdf->mmToPt($left),$top,$pdf->mmToPt($left+$width),$top);
            $top+=$gap/2+$pdf->mmToPt(0.35);
        } else $top+=$gap;
    }
    public static function native(SimplePdf $pdf,array $offer,array $layout,array $cover,float $right,float $heading,array $processor,string $content,bool $repeatPageHeading=false, ?float $repeatHeadingNumberSize=null, ?string $templateKind=null, ?array $salesContact=null, ?array $processorContact=null, string $paymentTerms='', ?array $revocationRow=null): void
    {
        [$salesContact,$processorContact,$processor]=self::functionContacts($offer,$salesContact,$processorContact,$processor);
        $top=$pdf->mmToPt($cover['top_mm']);$left=$cover['left_mm'];$width=210-$left-max(5,min(80,$right));
        if($repeatPageHeading)$top+=($heading+4)*1.1;
        else $pdf->positionedParagraph($left,$width,$top,self::headingText('Angebot',$cover),$heading+4,($heading+4)*1.1);
        $numberSize=$repeatPageHeading && $repeatHeadingNumberSize!==null
            ? $repeatHeadingNumberSize : self::numberFontSize($cover);
        if($repeatPageHeading)$top+=$numberSize*1.2;
        else $pdf->positionedParagraph($left,$width,$top,self::headingText((string)$offer['offer_number'],$cover),$numberSize,$numberSize*1.2);
        if (($layout['title_display']??'show')==='show') $pdf->positionedParagraph($left,$width,$top,(string)($offer['title']??''),10,12);
        $top+=$pdf->mmToPt($layout['title_date_gap_mm']);
        $hasPayment=OfferPdfIntroPayment::enabled($layout,$templateKind) && $paymentTerms!=='';
        if ($hasPayment) OfferPdfIntroPayment::native($pdf,$left,$width,$top,$offer,$paymentTerms,$revocationRow);
        if (($layout['contact_layout']??'inline')==='grouped') {
            OfferPdfIntroContacts::native($pdf,$left,$width,$top,$offer,$layout,($layout['sales_contact_display']??'show')==='show'?$salesContact:null,$processorContact,$hasPayment,$revocationRow);
            self::nativeTextGap($pdf,$left,$width,$top,$layout);
            $pdf->positionedParagraph($left,$width,$top,$content,10,14);
            return;
        }
        foreach($hasPayment?[]:array_merge(self::dateRows($offer,$templateKind),$revocationRow!==null?[[$revocationRow[0].':',$revocationRow[1]]]:[]) as [$label,$date]){
            $labelTop=$top;$dateTop=$top;
            $pdf->positionedParagraph($left,self::VALUE_INDENT_MM,$labelTop,$label,10,12);
            $pdf->positionedParagraph($left+self::VALUE_INDENT_MM,$width-self::VALUE_INDENT_MM,$dateTop,$date,10,12);
            $top=max($labelTop,$dateTop);
        }
        $contactLines=self::contactLines($processor);
        if($contactLines){
            $top+=$pdf->mmToPt($layout['date_contact_gap_mm']);
            $labelTop=$top;$valueTop=$top;
            $pdf->positionedParagraph($left,self::VALUE_INDENT_MM,$labelTop,'Kontaktperson:',10,12);
            $pdf->positionedParagraph($left+self::VALUE_INDENT_MM,$width-self::VALUE_INDENT_MM,$valueTop,array_shift($contactLines),10,12);
            $top=max($labelTop,$valueTop);
            foreach($contactLines as $line)$pdf->positionedParagraph($left+self::VALUE_INDENT_MM,$width-self::VALUE_INDENT_MM,$top,$line,10,12);
        }
        self::nativeTextGap($pdf,$left,$width,$top,$layout);
        $pdf->positionedParagraph($left,$width,$top,$content,10,14);
    }
}
