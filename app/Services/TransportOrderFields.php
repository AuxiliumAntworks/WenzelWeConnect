<?php
declare(strict_types=1);
namespace App\Services;

final class TransportOrderFields
{
    public const LIMITS=['pickup_zip'=>30,'delivery_zip'=>30,'pickup_city'=>120,'delivery_city'=>120,'pickup_country'=>5,'delivery_country'=>5,'delivery_date'=>10,'goods'=>2000];
    public const LABELS=['reference'=>'Auftrags-/Belegnummer','pickup_company'=>'Lieferant','pickup_street'=>'Straße und Hausnummer','pickup_zip'=>'Postleitzahl','pickup_city'=>'Ort','pickup_country'=>'Land','delivery_company'=>'Empfänger','delivery_street'=>'Straße und Hausnummer','delivery_zip'=>'Postleitzahl','delivery_city'=>'Ort','delivery_country'=>'Land','delivery_date'=>'Liefertermin','goods'=>'Waren / Mengen laut Dokument'];
    public static function validate(array $input,array $draft,array $countries): array
    {
        $errors=[];$parts=[];
        $rows=$input['parts']??null;
        if (!is_array($rows) || !$rows || count($rows)>TransportOrderDraft::MAX_PARTS) return ['errors'=>['parts'=>'Bitte mindestens einen Teilauftrag mit beiden Dokumenten erfassen.'],'parts'=>[],'notes'=>''];
        $seen=[];
        foreach (array_values($rows) as $i=>$row) {
            if (!is_array($row)) {$errors["parts.$i"]='Ungültiger Teilauftrag.';continue;}
            $id=$row['id']??'';
            if (!is_string($id) || !isset($draft['parts'][$id]) || isset($seen[$id])) {$errors["parts.$i.documents"]='Bitte genau ein eigenes Dokumentpaar für diesen Teilauftrag hochladen.';continue;}
            $seen[$id]=true;$fields=[];
            foreach (self::LABELS as $key=>$label) {
                $value=$row[$key]??'';
                if (!is_string($value) || mb_strlen($value)>(self::LIMITS[$key]??255)) {$errors["parts.$i.$key"]=$label.': Eingabe ungültig oder zu lang.';$value='';}
                $fields[$key]=trim($value);
                if (str_starts_with($key,'pickup_') || str_starts_with($key,'delivery_') && $key!=='delivery_date') {
                    if ($fields[$key]==='') $errors["parts.$i.$key"]='Bitte '.$label.' ergänzen.';
                }
                if (str_ends_with($key,'_country') && !isset($countries[$fields[$key]])) $errors["parts.$i.$key"]='Bitte ein gültiges Land wählen.';
            }
            $date=$fields['delivery_date'];$parsed=\DateTimeImmutable::createFromFormat('!Y-m-d',$date);
            if ($date!=='' && (!$parsed || $parsed->format('Y-m-d')!==$date)) $errors["parts.$i.delivery_date"]='Bitte ein gültiges Datum angeben.';
            if (($row['reviewed']??false)!==true) $errors["parts.$i.reviewed"]='Bitte die Angaben und Dokumentzuordnung prüfen und bestätigen.';
            $notes=self::notes($row['notes']??'',"parts.$i.notes",$errors);
            $parts[]=['id'=>$id,'fields'=>$fields,'notes'=>$notes];
        }
        return ['parts'=>$parts,'notes'=>self::notes($input['notes']??'','notes',$errors),'errors'=>$errors];
    }
    private static function notes(mixed $value,string $key,array &$errors): string
    {
        if (!is_string($value) || strlen($value)>50000) {$errors[$key]='Zusatzinformationen sind zu lang.';return '';}
        if ($value==='') return '';
        try {$data=json_decode($value,true,16,JSON_THROW_ON_ERROR);}catch(\Throwable){$errors[$key]='Zusatzinformationen konnten nicht gelesen werden.';return '';}
        if (!is_array($data) || !is_array($data['blocks']??null) || count($data['blocks'])>100) {$errors[$key]='Ungültige Zusatzinformationen.';return '';}
        foreach ($data['blocks'] as $block) if (!is_array($block) || !in_array($block['type']??'', ['paragraph','header','list'],true) || !is_array($block['data']??null)) {$errors[$key]='Nicht unterstützte Formatierung.';return '';}
        try {return TenderResultTextContent::normalize($value);}
        catch (\Throwable) {$errors[$key]='Bitte gültige Absätze, Überschriften oder Listen verwenden.';return '';}
    }
    public static function plainNotes(string $json,array $variables=[]): string
    {
        return strtr(\editorjs_plain_text($json),$variables);
    }
}
