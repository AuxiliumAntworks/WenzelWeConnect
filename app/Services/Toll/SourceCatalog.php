<?php
declare(strict_types=1);
namespace App\Services\Toll;

/** Only verified official publishers. A source is not a promise of complete country coverage. */
final class SourceCatalog
{
    public static function sources(): array
    {
        $sources = [
            'de'=>['country'=>'DE','publisher'=>'Toll Collect','url'=>'https://www.toll-collect.de/de/toll_collect/bezahlen/maut_tarife/p1745_mauttarife_07_2024.html',
                'limits'=>'Kilometertarife CO₂ 1–4; Befreiungen, Sondermaut und Streckennetz nicht enthalten.'],
            'at'=>['country'=>'AT','publisher'=>'ASFINAG','url'=>'https://go-maut.at/go-maut-bezahlen/tarife-go-maut/',
                'limits'=>'Lkw-Grundtarife; A12, Streckenmaut und Brenner-Nachttarife nicht enthalten.'],
            'be'=>['country'=>'BE','publisher'=>'Viapass','url'=>'https://www.viapass.be/nl/tarieven/',
                'limits'=>'Kilometerheffing nach Region; Sondermaut und mautpflichtiges Streckennetz nicht enthalten.'],
            'gb'=>['country'=>'GB','publisher'=>'Department for Transport / GOV.UK','url'=>'https://www.gov.uk/guidance/how-to-use-the-hgv-levy-service',
                'limits'=>'Nur HGV Levy; Brücken, Tunnel, M6, Umweltzonen und Befreiungen nicht enthalten.'],
            'nl'=>['country'=>'NL','publisher'=>'Staatscourant / Overheid.nl','url'=>'https://zoek.officielebekendmakingen.nl/stcrt-2026-18058.html',
                'limits'=>'Befristete Gesamttarife 01.09.–31.12.2026; keine automatische Fortschreibung nach Ablauf.'],
        ];
        foreach (['nl-rdw-2026-base'=>'01.07.–31.08.2026', 'nl-rdw-2026-reduced'=>'01.09.–31.12.2026', 'nl-rdw-2027'=>'01.01.–31.12.2027'] as $id=>$period) {
            $sources[$id] = ['country'=>'NL', 'publisher'=>'RDW / Vrachtwagenheffing',
                'url'=>'https://www.vrachtwagenheffing.nl/dit-gaat-u-betalen',
                'limits'=>'RDW-Gesamttarife '.$period.'; alternative Quelle zum Staatscourant, nicht addieren. Kein Streckennetz, keine Sondermaut oder Befreiungen.'];
        }
        foreach (['pl-as'=>'a-i-s-en-', 'pl-g'=>'g-i-gp-en-'] as $id=>$prefix) {
            $sources[$id] = ['country'=>'PL','publisher'=>'Ministerstwo Finansów / KAS',
                'index_url'=>'https://etoll.gov.pl/en/e-toll-system/rates-and-payments/',
                'link_pattern'=>'~/'.preg_quote($prefix, '~').'\d+\.pdf$~', 'format'=>'pdf',
                'limits'=>'e-TOLL-Lkw-Tarife '.($id==='pl-as'?'A/S':'G/GP').'; Konzessionsautobahnen und Streckennetz nicht enthalten.'];
        }
        foreach (['tr-1'=>'1-15Temmuz-FSM.pdf','tr-2'=>'2-Osmangazi.pdf','tr-3'=>'3-YSSKoprusu.pdf','tr-4'=>'4-1915Canakkale.pdf'] as $id=>$file) {
            $sources[$id] = ['country'=>'TR','publisher'=>'Karayolları Genel Müdürlüğü (KGM)',
                'index_url'=>'https://www.kgm.gov.tr/Sayfalar/KGM/SiteTr/Otoyollar/UcretlerYeni.aspx',
                'link_pattern'=>'~/'.preg_quote($file, '~').'$~', 'format'=>'pdf',
                'limits'=>'Einzelne Brückentarife einschließlich Steuer; Fahrzeugklasse ist keine Durchfahrtsberechtigung. Autobahnmatrizen nicht enthalten.'];
        }
        foreach ($sources as $id=>&$source) {
            $source['id'] = $id;
            $source['adapter'] = $id;
            $source['format'] ??= 'html';
            $source['allowed_hosts'] = [strtolower((string)parse_url($source['url'] ?? $source['index_url'], PHP_URL_HOST))];
            if ($source['country']==='AT') { $source['allowed_hosts'][]='www.go-maut.at'; }
            if ($source['country']==='PL') { $source['allowed_hosts'][]='e-toll.mf.gov.pl'; }
        }
        return $sources;
    }

    public static function coverage(): array
    {
        $countries = explode(' ', 'AL AD AM AT AZ BY BE BA BG HR CY CZ DK EE FI FR GE DE GR HU IS IE IT XK LV LI LT LU MT MD MC ME NL MK NO PL PT RO RU SM RS SK SI ES SE CH TR UA GB VA');
        $result = [];
        foreach ($countries as $country) {
            $sources = array_filter(self::sources(), static fn(array $s): bool=>$s['country']===$country);
            $result[$country] = ['status'=>$sources ? 'partial_adapters' : 'not_implemented',
                'sources'=>array_keys($sources), 'calculation_ready'=>false];
        }
        return $result;
    }
}
