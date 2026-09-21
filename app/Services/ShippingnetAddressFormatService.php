<?php
declare(strict_types=1);
namespace App\Services;

use App\Support\CountryNormalizer;

/** Conservative address formatting for the import comparison; no geocoding. */
final class ShippingnetAddressFormatService
{
    private static function clean(string $value): string
    {
        return trim(preg_replace('/\s+/u',' ',$value) ?? $value);
    }

    public static function country(string $value): string
    {
        $value=self::clean($value);
        foreach (CountryNormalizer::definitions() as $code=>$aliases) {
            foreach ($aliases as $alias) {
                if (mb_strtolower($value,'UTF-8')===mb_strtolower($alias,'UTF-8')) return $code;
            }
        }
        foreach (self::COUNTRY_NAMES as $code=>$name) if (mb_strtolower($value,'UTF-8')===mb_strtolower($name,'UTF-8')) return $code;
        // Preserve explicitly supplied alpha-2 codes used by the existing import.
        return preg_match('/^[a-z]{2}$/iD',$value) ? strtoupper($value) : '';
    }

    public static function fields(array $fields): array
    {
        $result=[];
        foreach (['street','zip','city','country_code'] as $key) $result[$key]=self::clean((string)($fields[$key] ?? ''));
        $country=self::country($result['country_code']);
        $error='';
        if ($result['country_code']!=='' && $country==='') $error='Land nicht eindeutig erkannt.';
        if (preg_match('/^([\p{L}]{1,3})\s*-\s*(\d[\d -]*)$/uD',$result['zip'],$match)) {
            $prefix=self::country($match[1]);
            if ($prefix==='') $error='Land im PLZ-Präfix nicht erkannt.';
            if ($prefix!=='') {
                if ($country!=='' && $country!==$prefix) $error='Widersprüchliche Länderangaben.';
                elseif ($error==='') {$country=$prefix;$result['zip']=self::clean($match[2]);}
            }
        }
        if ($error==='') $result['country_code']=$country;
        if ($result['city']!=='' && mb_strtoupper($result['city'],'UTF-8')===$result['city']) {
            $result['city']=mb_convert_case($result['city'],MB_CASE_TITLE,'UTF-8');
        }
        return $result+['error'=>$error];
    }

    public const COUNTRY_NAMES=['AT'=>'Österreich','DE'=>'Deutschland','CH'=>'Schweiz','BE'=>'Belgien','BG'=>'Bulgarien','HR'=>'Kroatien','CY'=>'Zypern','CZ'=>'Tschechien','DK'=>'Dänemark','EE'=>'Estland','FI'=>'Finnland','FR'=>'Frankreich','GR'=>'Griechenland','HU'=>'Ungarn','IE'=>'Irland','IT'=>'Italien','LV'=>'Lettland','LT'=>'Litauen','LU'=>'Luxemburg','MT'=>'Malta','NL'=>'Niederlande','PL'=>'Polen','PT'=>'Portugal','RO'=>'Rumänien','SK'=>'Slowakei','SI'=>'Slowenien','ES'=>'Spanien','SE'=>'Schweden','LI'=>'Liechtenstein','NO'=>'Norwegen','IS'=>'Island','GB'=>'Vereinigtes Königreich','BA'=>'Bosnien und Herzegowina','RS'=>'Serbien','ME'=>'Montenegro','MK'=>'Nordmazedonien','AL'=>'Albanien','TR'=>'Türkei','UA'=>'Ukraine','MD'=>'Moldau','US'=>'Vereinigte Staaten','CA'=>'Kanada','CN'=>'China','IN'=>'Indien','AU'=>'Australien','NZ'=>'Neuseeland','JP'=>'Japan','BR'=>'Brasilien','ZA'=>'Südafrika','XI'=>'Nordirland'];
    public static function countryName(string $value): string
    {
        $code=self::country($value);
        if (isset(self::COUNTRY_NAMES[$code])) return self::COUNTRY_NAMES[$code];
        if ($code!=='' && class_exists(\Locale::class)) {
            $name=\Locale::getDisplayRegion('-'.$code,'de');
            if ($name!=='' && $name!==$code) return $name;
        }
        return $value!=='' ? 'Land nicht erkannt ('.$value.')' : '';
    }

    public static function format(array $fields): string
    {
        $fields=self::fields($fields);
        return implode("\n",array_filter([$fields['street'],trim($fields['zip'].' '.$fields['city']).($fields['country_code']!=='' && ($fields['zip']!=='' || $fields['city']!=='') ? ',' : ''),self::countryName($fields['country_code'])],static fn($v)=>$v!==''));
    }

    /** Parse supported numeric postcode layouts; a registry country can disambiguate them. */
    public static function text(string $text, string $countryHint = ''): array
    {
        $original=self::clean($text);
        $value=self::clean(str_replace(["\r","\n"],', ',$text));
        $value=preg_replace('/(?:,\s*)+/',', ',$value);
        $country='';
        if (preg_match('/^(.*),\s*([^,]+)$/uD',$value,$last)) {
            // A final standalone country is safe; never scan arbitrary street/city words.
            $candidate=self::country($last[2]);
            if ($candidate!=='') {$country=$candidate;$value=trim($last[1]);}
        }
        $hint=self::country($countryHint);
        if ($country!=='' && $hint!=='' && $country!==$hint) {
            return ['text'=>$original,'country_code'=>'','error'=>'Widersprüchliche Länderangaben.'];
        }
        $country=$country ?: $hint;
        // Romanian VIES: locality before postcode, followed by a labelled street.
        // Require RO evidence; postcode/city alone must never infer the country.
        if ($country==='RO' && preg_match('/^(?:MUN\.?\s+)?([\p{L}][\p{L}\p{M} .\x{2019}\x{0027}-]*?)\s*,?\s+(\d{6})\s*,?\s+(?:Straße|Strasse|Strada|Str\.)\s+(.+)$/iuD',$value,$parts)) {
            $fields=self::fields(['street'=>$parts[3],'zip'=>$parts[2],'city'=>rtrim($parts[1],', '),'country_code'=>'RO']);
            return ['text'=>self::format($fields),'country_code'=>'RO','error'=>$fields['error'],'fields'=>$fields];
        }
        if (!preg_match('/^(.+?)(?:,\s*|\s+)(?:([\p{L}]{1,3})\s*-\s*)?(\d{3,6}(?:[- ]\d{2,4})?)\s+([^,\d]+)$/uD',$value,$parts)) {
            return ['text'=>$original,'country_code'=>$country,'error'=>$original==='' ? '' : 'Adressformat nicht eindeutig erkannt.'];
        }
        $prefix=$parts[2]!=='' ? self::country($parts[2]) : '';
        if (($parts[2]!=='' && $prefix==='') || ($country!=='' && $prefix!=='' && $country!==$prefix)) {
            return ['text'=>$original,'country_code'=>'','error'=>'Widersprüchliche oder unbekannte Länderangabe.'];
        }
        $fields=self::fields(['street'=>rtrim($parts[1],', '),'zip'=>$parts[3],'city'=>$parts[4],'country_code'=>$country ?: $prefix]);
        return ['text'=>self::format($fields),'country_code'=>$fields['country_code'],'error'=>$fields['error'],'fields'=>$fields];
    }
}
