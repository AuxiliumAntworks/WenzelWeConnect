<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;
use Throwable;
use ZipArchive;

final class CustomerListExportService
{
    public static function rows(array $data): array
    {
        $rows=[['Kunden-ID','Unternehmen','Kundennummer','UID','SN/TL','Straße','PLZ','Ort','Land','Telefon','E-Mail','Status','Kundenbetreuer','Angelegt am','Tags']];
        foreach($data['customers'] as $customer){
            $tags=[];
            foreach(array_filter(explode('|',(string)($customer['customer_tag_data']??''))) as $tag){$tags[]=explode('::',$tag)[1]??'';}
            $status=(string)($customer['status']??'');
            $rows[]=[(string)$customer['id'],(string)$customer['name'],(string)($customer['main_customer_number']??''),(string)($customer['uid_number']??''),(string)($customer['system_numbers']??''),(string)($customer['street']??''),(string)($customer['zip']??''),(string)($customer['city']??''),(string)($customer['country_code']??''),(string)($customer['phone']??''),(string)($customer['email']??''),['active'=>'aktiv','inactive'=>'inaktiv','blocked'=>'gesperrt','archived'=>'archiviert'][$status]??$status,(string)($customer['sales_contact_name']??''),(string)($customer['created_at']??''),implode(', ',$tags)];
        }
        return $rows;
    }

    /** Returns a complete temporary XLSX file; the HTTP caller removes it after delivery. */
    public static function create(array $data): string
    {
        if(!class_exists(ZipArchive::class)){throw new RuntimeException('Der Excel-Export benötigt die PHP-Erweiterung ZipArchive.');}
        $rows=self::rows($data);
        if(count($rows)>1048576){throw new RuntimeException('Zu viele Treffer für ein Excel-Blatt. Bitte die Filter eingrenzen.');}
        $path=tempnam(sys_get_temp_dir(),'wenzel_customers_');
        if($path===false){throw new RuntimeException('Temporäre Excel-Datei konnte nicht angelegt werden.');}
        $zip=new ZipArchive();$opened=false;
        try{
            if($zip->open($path,ZipArchive::OVERWRITE)!==true){throw new RuntimeException('Excel-Datei konnte nicht geöffnet werden.');}
            $opened=true;
            $files=[
                '[Content_Types].xml'=>'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
                '_rels/.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
                'xl/workbook.xml'=>'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Unternehmen" sheetId="1" r:id="rId1"/></sheets></workbook>',
                'xl/_rels/workbook.xml.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
                'xl/styles.xml'=>'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF26334A"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"><alignment vertical="top" wrapText="1"/></xf><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"><alignment vertical="center" wrapText="1"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
                'xl/worksheets/sheet1.xml'=>self::sheet($rows),
            ];
            foreach($files as $name=>$xml){if(!$zip->addFromString($name,'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.$xml)){throw new RuntimeException('Excel-Inhalt konnte nicht geschrieben werden.');}}
            if(!$zip->close()){throw new RuntimeException('Excel-Datei konnte nicht abgeschlossen werden.');}
            $opened=false;
            return $path;
        }catch(Throwable $error){if($opened){$zip->close();}unlink($path);throw $error;}
    }

    private static function sheet(array $rows): string
    {
        $xml='<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><dimension ref="A1:O'.count($rows).'"/><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
        foreach([12,45,20,22,30,35,12,28,12,24,38,16,30,23,35] as $index=>$width){$col=$index+1;$xml.='<col min="'.$col.'" max="'.$col.'" width="'.$width.'" customWidth="1"/>';}
        $xml.='</cols><sheetData>';
        foreach($rows as $index=>$row){
            $number=$index+1;$xml.='<row r="'.$number.'"'.($index===0?' ht="28" customHeight="1"':'').'>';
            foreach($row as $column=>$value){
                $value=preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u','',(string)$value)??'';
                // Explicit strings preserve leading zeroes and prevent formula execution.
                $xml.='<c r="'.chr(65+$column).$number.'" t="inlineStr" s="'.($index===0?'1':'0').'"><is><t xml:space="preserve">'.htmlspecialchars($value,ENT_XML1|ENT_QUOTES,'UTF-8').'</t></is></c>';
            }
            $xml.='</row>';
        }
        return $xml.'</sheetData><autoFilter ref="A1:O'.count($rows).'"/></worksheet>';
    }
}
