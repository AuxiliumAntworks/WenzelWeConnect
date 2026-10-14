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
        return $page(array_replace($margins,['top'=>!empty($data['repeatPageHeading']) ? $margins['top'] : $cover['top_mm']]))
            .(new ViewRenderer())->render('offers/pdf/introduction',['headingLayout'=>$cover,'title'=>(string)($offer['title']??''),'validFrom'=>self::date($offer['valid_from']??null),'validUntil'=>self::date($offer['valid_until']??null),'contactLines'=>self::contactLines($data['processorLines']??[]),'documentLabel'=>$data['documentLabel'],'documentNumber'=>$data['documentNumber'],'content'=>$content,'layout'=>$layout,'leftOffsetMm'=>$cover['left_mm']-$margins['left'],'repeatPageHeading'=>!empty($data['repeatPageHeading'])])
            .$page($margins);
    }
    public static function native(SimplePdf $pdf,array $offer,array $layout,array $cover,float $right,float $heading,array $processor,string $content,bool $repeatPageHeading=false): void
    {
        $top=$pdf->mmToPt($cover['top_mm']);$left=$cover['left_mm'];$width=210-$left-max(5,min(80,$right));
        if($repeatPageHeading)$top+=($heading+4)*1.1;
        else $pdf->positionedParagraph($left,$width,$top,self::headingText('Angebot',$cover),$heading+4,($heading+4)*1.1);
        $numberSize=self::numberFontSize($cover);
        if($repeatPageHeading)$top+=$numberSize*1.2;
        else $pdf->positionedParagraph($left,$width,$top,self::headingText((string)$offer['offer_number'],$cover),$numberSize,$numberSize*1.2);
        $pdf->positionedParagraph($left,$width,$top,(string)($offer['title']??''),10,12);
        $top+=$pdf->mmToPt($layout['title_date_gap_mm']);
        foreach([['Gültig von:',self::date($offer['valid_from']??null)],['Gültig bis:',self::date($offer['valid_until']??null)]] as [$label,$date]){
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
        $top+=$pdf->mmToPt($layout['text_gap_mm']);
        $pdf->positionedParagraph($left,$width,$top,$content,10,14);
    }
}
