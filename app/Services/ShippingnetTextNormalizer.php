<?php
declare(strict_types=1);
namespace App\Services;

/** Equivalence keys only: source values and legal names remain unchanged. */
final class ShippingnetTextNormalizer
{
    public static function key(string $value,string $field=''): string
    {
        if ($field==='country_code') return mb_strtolower(ShippingnetAddressFormatService::country($value) ?: $value,'UTF-8');
        $value=strtr(mb_strtolower(trim($value),'UTF-8'),['ß'=>'ss','&'=>' und ']);
        if (in_array($field,['name','legal_name','name_addition'],true)) {
            $value=preg_replace('/\bgesellschaft\s+(?:m\s*\.?\s*b\s*\.?\s*h\.?|mit\s+beschr[aä]nkter\s+haftung)\b\.?/u','gmbh',$value);
            $value=preg_replace('/\bg\s*\.?\s*m\s*\.?\s*b\s*\.?\s*h\b\.?/u','gmbh',$value);
            $value=preg_replace('/\b(?:ges\.?\s*m\.?\s*b\.?\s*h|gesmbh)\b\.?/u','gmbh',$value);
            $value=preg_replace('/\baktiengesellschaft\b/u','ag',$value);
            $value=preg_replace('/\bkommanditgesellschaft\b/u','kg',$value);
            $value=preg_replace('/\ba\s*\.\s*g\b\.?/u','ag',$value);
            $value=preg_replace('/\bk\s*\.\s*g\b\.?/u','kg',$value);
        }
        if (in_array($field,['street','city','name'],true)) {
            $value=preg_replace('/\bst\.(?=\s|$)/u','sankt',$value);
        }
        if ($field==='street') {
            $value=preg_replace('/str\.(?=\s|\d|$)/u','strasse',$value);
            $value=preg_replace('/\bstr\b/u','strasse',$value);
            $value=preg_replace('/g\.(?=\s|\d|$)/u','gasse',$value);
        }
        // Hyphens, slashes and house-number suffixes retain their identity.
        return trim(preg_replace('/\s+/u',' ',$value));
    }
}
