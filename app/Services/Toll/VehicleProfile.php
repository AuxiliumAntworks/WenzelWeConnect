<?php
declare(strict_types=1);
namespace App\Services\Toll;

/** Vehicle facts only. Does not certify truck routing or select a country tariff. */
final class VehicleProfile
{
    public const FIELDS = ['axles','vehicle_weight_t','combination_weight_t','euro_class','co2_class','travel_date'];

    /** Missing profile = legacy request; an explicit empty profile clears saved facts. */
    public static function fromPost(array $post): ?array
    {
        return array_key_exists('toll_vehicle', $post) ? self::normalize($post['toll_vehicle']) : null;
    }

    public static function normalize(mixed $input): array
    {
        if (!is_array($input)) throw new VehicleProfileError(['axles'=>'Bitte gültige Fahrzeugangaben eingeben.']);
        $out=[];$errors=[];
        foreach(self::FIELDS as $field){
            $value=$input[$field]??'';
            if(!is_string($value)&&!is_int($value)){$errors[$field]='Bitte einen einzelnen gültigen Wert eingeben.';continue;}
            $value=trim((string)$value);
            if($value==='')continue;
            if($field==='axles'){
                if(!preg_match('/^[0-9]{1,2}$/D',$value)||(int)$value<2)$errors[$field]='Bitte eine ganze Achsanzahl von 2 bis 99 eingeben.';
                else $out[$field]=(string)(int)$value;
            }elseif(str_ends_with($field,'_weight_t')){
                $value=str_replace(',','.',$value);
                if(!preg_match('/^[0-9]{1,3}(?:\.[0-9]{1,3})?$/D',$value)||(float)$value<=0)$errors[$field]='Bitte Tonnen größer als 0 mit höchstens drei Nachkommastellen eingeben (maximal 999,999 t).';
                else $out[$field]=rtrim(rtrim(number_format((float)$value,3,'.',''),'0'),'.');
            }elseif($field==='euro_class'){
                if(!in_array($value,['0','1','2','3','4','5','6','EEV'],true))$errors[$field]='Bitte eine gültige Euro-Norm auswählen.';
                else $out[$field]=$value;
            }elseif($field==='co2_class'){
                if(!in_array($value,['1','2','3','4','5'],true))$errors[$field]='Bitte eine CO₂-Klasse von 1 bis 5 auswählen.';
                else $out[$field]=$value;
            }else{
                $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$value);
                if(!$date||$date->format('Y-m-d')!==$value||substr($value,0,4)==='0000')$errors[$field]='Bitte ein gültiges Fahrtdatum eingeben.';
                else $out[$field]=$value;
            }
        }
        if(isset($out['vehicle_weight_t'],$out['combination_weight_t'])&&(float)$out['combination_weight_t']<(float)$out['vehicle_weight_t'])$errors['combination_weight_t']='Die Gesamtmasse der Kombination darf nicht unter der Gesamtmasse des Lkw liegen.';
        if($errors)throw new VehicleProfileError($errors);
        return $out;
    }

    public static function fromStored(mixed $json): array
    {
        if(!is_string($json)||$json==='')return [];
        return self::normalize(json_decode($json,true,8,JSON_THROW_ON_ERROR));
    }
}
