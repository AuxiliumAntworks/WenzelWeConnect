<?php
namespace App\Support;

/**
 * Zentrale Normalisierung von Länderwerten für Importe und Vergleiche.
 * Unterschiedliche Bezeichnungen werden vor dem fachlichen Vergleich auf
 * ISO-3166-1 Alpha-2 abgebildet; unbekannte Werte bleiben normalisiert erhalten.
 */
final class CountryNormalizer
{
    /** @return array<string,list<string>> */
    public static function definitions(): array
    {
        return [
            'AT'=>['AT','AUT','A','O','Ö','OE','Österreich','Oesterreich','Austria'],
            'BE'=>['BE','BEL','Belgien','Belgium','België','Belgique'],
            'BG'=>['BG','BGR','Bulgarien','Bulgaria','България'],
            'HR'=>['HR','HRV','Kroatien','Croatia','Hrvatska'],
            'CY'=>['CY','CYP','Zypern','Cyprus','Κύπρος'],
            'CZ'=>['CZ','CZE','Tschechien','Czechia','Czech Republic','Česko','Česká republika'],
            'DK'=>['DK','DNK','Dänemark','Daenemark','Denmark','Danmark'],
            'EE'=>['EE','EST','Estland','Estonia','Eesti'],
            'FI'=>['FI','FIN','Finnland','Finland','Suomi'],
            'FR'=>['FR','FRA','Frankreich','France'],
            'DE'=>['DE','DEU','D','GER','Deutschland','Germany','Allemagne'],
            'GR'=>['GR','GRC','EL','Griechenland','Greece','Ελλάδα'],
            'HU'=>['HU','HUN','Ungarn','Hungary','Magyarország'],
            'IE'=>['IE','IRL','Irland','Ireland','Éire'],
            'IT'=>['IT','ITA','Italien','Italy','Italia'],
            'LV'=>['LV','LVA','Lettland','Latvia','Latvija'],
            'LT'=>['LT','LTU','Litauen','Lithuania','Lietuva'],
            'LU'=>['LU','LUX','Luxemburg','Luxembourg','Lëtzebuerg'],
            'MT'=>['MT','MLT','Malta'],
            'NL'=>['NL','NLD','NI','Niederlande','Netherlands','Nederland'],
            'PL'=>['PL','POL','Polen','Poland','Polska'],
            'PT'=>['PT','PRT','Portugal'],
            'RO'=>['RO','ROU','Rumänien','Rumaenien','Romania','România'],
            'SK'=>['SK','SVK','Slowakei','Slovakia','Slovensko'],
            'SI'=>['SI','SVN','SLO','Slowenien','Slovenia','Slovenija'],
            'ES'=>['ES','ESP','Spanien','Spain','España'],
            'SE'=>['SE','SWE','Schweden','Sweden','Sverige'],
            'CH'=>['CH','CHE','SC','Schweiz','Switzerland','Suisse','Svizzera'],
            'LI'=>['LI','LIE','Liechtenstein'],
            'NO'=>['NO','NOR','Norwegen','Norway','Norge'],
            'IS'=>['IS','ISL','Island','Iceland','Ísland'],
            'GB'=>['GB','GBR','UK','Großbritannien','Grossbritannien','Great Britain','United Kingdom','Vereinigtes Königreich'],
            'BA'=>['BA','BIH','Bosnien und Herzegowina','Bosnia and Herzegovina'],
            'RS'=>['RS','SRB','Serbien','Serbia','Србија'],
            'ME'=>['ME','MNE','Montenegro'],
            'MK'=>['MK','MKD','Nordmazedonien','North Macedonia'],
            'AL'=>['AL','ALB','Albanien','Albania','Shqipëri'],
            'TR'=>['TR','TUR','Türkei','Tuerkei','Turkey','Türkiye'],
            'UA'=>['UA','UKR','Ukraine','Україна'],
            'MD'=>['MD','MDA','Moldau','Moldova'],
            'US'=>['US','USA','Vereinigte Staaten','United States','United States of America'],
            'CA'=>['CA','CAN','Kanada','Canada'],
        ];
    }

    public static function normalize(string $value): string
    {
        $value = self::repairEncoding(trim($value));
        if ($value === '') { return ''; }
        $token = self::token($value);
        $aliases = self::aliases();
        if (isset($aliases[$token])) { return $aliases[$token]; }
        $matchedCodes = [];
        foreach ($aliases as $alias => $code) {
            if (mb_strlen($alias, 'UTF-8') >= 4 && str_contains($token, $alias)) {
                $matchedCodes[$code] = true;
            }
        }
        return count($matchedCodes) === 1 ? (string)array_key_first($matchedCodes) : $token;
    }

    public static function equivalent(string $left, string $right): bool
    {
        $left = self::normalize($left);
        $right = self::normalize($right);
        return $left !== '' && $right !== '' && $left === $right;
    }

    /** @return array<string,string> */
    public static function aliases(): array
    {
        static $aliases = null;
        if (is_array($aliases)) { return $aliases; }
        $aliases = [];
        foreach (self::definitions() as $code => $labels) {
            foreach ($labels as $label) {
                $token = self::token(self::repairEncoding($label));
                if ($token !== '') { $aliases[$token] = $code; }
            }
        }
        return $aliases;
    }

    private static function token(string $value): string
    {
        $value = mb_strtoupper(trim($value), 'UTF-8');
        $value = strtr($value, [
            'Ä'=>'AE','Ö'=>'OE','Ü'=>'UE','ẞ'=>'SS','ß'=>'SS',
            'Á'=>'A','À'=>'A','Â'=>'A','Ã'=>'A','Å'=>'A',
            'É'=>'E','È'=>'E','Ê'=>'E','Ë'=>'E','Í'=>'I','Ì'=>'I','Î'=>'I','Ï'=>'I',
            'Ó'=>'O','Ò'=>'O','Ô'=>'O','Õ'=>'O','Ø'=>'O','Ú'=>'U','Ù'=>'U','Û'=>'U',
            'Ç'=>'C','Ñ'=>'N','Š'=>'S','Ž'=>'Z','Č'=>'C','Ć'=>'C','Đ'=>'D',
        ]);
        return preg_replace('/[^\p{L}\p{N}]+/u', '', $value) ?? '';
    }

    private static function repairEncoding(string $value): string
    {
        return str_replace(
            ['Ã–','Ã¶','Ã„','Ã¤','Ãœ','Ã¼','ÃŸ'],
            ['Ö','ö','Ä','ä','Ü','ü','ß'],
            $value
        );
    }
}
