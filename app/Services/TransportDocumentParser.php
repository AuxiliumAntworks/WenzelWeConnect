<?php
declare(strict_types=1);
namespace App\Services;

/** Conservative, local layout rules. Unknown templates remain editable, never guessed. */
final class TransportDocumentParser
{
    private const POSTAL_LINE='/^([A-Z]{2})(?:\s+-\s*|\s+|-)([\dA-Z-]{3,10})\s+(.+)$/u';

    public static function parse(string $text): array
    {
        $fields = array_fill_keys(['reference','pickup_company','pickup_street','pickup_zip','pickup_city','pickup_country','delivery_company','delivery_street','delivery_zip','delivery_city','delivery_country','delivery_date','goods'], '');
        $lines = preg_split('/\R/u', str_replace("\f", "\n", $text)) ?: [];
        $warnings = [];
        $pickupHeaders=[];$tableFound=false;
        // Explicit parallel supplier / delivery / invoice columns, as in the supplied BACHL sample.
        foreach ($lines as $i=>$line) {
            if (preg_match('/^\s*Abholadresse:\s*$/ui',$line)) $pickupHeaders[]=$i;
            if ($tableFound) continue;
            $left = mb_strpos($line, 'Lieferantenadresse:');
            $right = mb_strpos($line, 'Lieferadresse:');
            $end = mb_strpos($line, 'Rechnungsadresse:');
            if ($left === false || $right === false || $end === false || !($left < $right && $right < $end)) continue;
            $columns = ['pickup'=>[], 'delivery'=>[]];
            foreach (array_slice($lines, $i+1, 6) as $row) {
                if (trim($row)==='' || preg_match('/Liefertermin:|Zahlungsziel:/u', $row)) break;
                $columns['pickup'][] = trim(mb_substr($row, $left, $right-$left));
                $columns['delivery'][] = trim(mb_substr($row, $right, $end-$right));
            }
            foreach ($columns as $prefix=>$rows) {
                if ($address=self::address($rows)) foreach ($address as $k=>$v) $fields[$prefix.'_'.$k]=$v;
            }
            $tableFound=true;
        }
        if ($pickupHeaders) {
            // An explicit collection address takes precedence over the supplier's postal address.
            foreach (['company','street','country','zip','city'] as $k) $fields['pickup_'.$k]='';
            if (count($pickupHeaders)===1) {
                $rows=[];$start=$pickupHeaders[0]+1;
                for ($j=$start;$j<count($lines) && $j<$start+8 && count($rows)<5;$j++) {
                    $row=trim($lines[$j]);
                    if ($row==='') {if ($rows) break;continue;}
                    if (preg_match('/^(Liefertermin|Zahlungsziel|Lieferadresse|Rechnungsadresse):/ui',$row)) break;
                    $rows[]=$row;
                    if (preg_match(self::POSTAL_LINE,$row)) break;
                }
                if ($address=self::address($rows)) foreach ($address as $k=>$v) $fields['pickup_'.$k]=$v;
            }
        }
        if (preg_match('/Belegnummer\/Datum:\s*([^\s\/]+)\s*\/\s*\d{2}\.\d{2}\.\d{4}/u', $text, $m)) $fields['reference']=$m[1];
        if (preg_match('/Liefertermin:\s*(\d{2}\.\d{2}\.\d{4})/u', $text, $m)) {
            $date=\DateTimeImmutable::createFromFormat('!d.m.Y',$m[1]);
            if ($date && $date->format('d.m.Y')===$m[1]) $fields['delivery_date']=$date->format('Y-m-d');
        }
        if (preg_match_all('/\b\d{2}\.\d{2}\.\d{4}\b/u',$text,$dates) && count(array_unique($dates[0]))>2) $warnings[]='Das Dokument enthält weitere Datumsangaben. Liefertermin und Lieferhinweise bitte vergleichen.';
        if ($fields['pickup_company']==='' || $fields['delivery_company']==='') $warnings[]='Dieses Adresslayout wurde nicht eindeutig erkannt. Bitte die Lieferanten- und Lieferadresse aus dem Dokument ergänzen.';
        $warnings[]='Bitte alle vorgeschlagenen Angaben mit dem Auftragsdokument vergleichen. Fehlende Werte wurden nicht ergänzt.';
        return ['fields'=>$fields,'warnings'=>$warnings,'order_date'=>self::orderDate($text)];
    }

    /** Only explicitly labelled document dates; never delivery dates or arbitrary dates. */
    public static function orderDate(string $text): ?string
    {
        preg_match_all('/(?:Belegnummer\/Datum:\s*[^\s\/]+\s*\/\s*|Auftragsdatum\s*:\s*)(\d{2}\.\d{2}\.\d{4})\b/ui',$text,$matches);
        $dates=array_values(array_unique($matches[1]));
        if(count($dates)!==1)return null;
        $date=\DateTimeImmutable::createFromFormat('!d.m.Y',$dates[0]);
        return $date && $date->format('d.m.Y')===$dates[0]?$date->format('Y-m-d'):null;
    }

    private static function address(array $rows): ?array
    {
        $rows=array_values(array_filter($rows,static fn($value)=>trim($value)!==''));
        if (!in_array(count($rows),[3,4],true)) return null;
        // Postal code and city must be separable without inference.
        if (!preg_match(self::POSTAL_LINE,trim($rows[count($rows)-1]),$postal)) return null;
        return ['company'=>implode(' ',array_map('trim',array_slice($rows,0,-2))),'street'=>trim($rows[count($rows)-2]),'country'=>$postal[1],'zip'=>$postal[2],'city'=>$postal[3]];
    }
}
