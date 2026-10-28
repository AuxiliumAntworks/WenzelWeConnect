<?php
declare(strict_types=1);
namespace App\Services;

use Closure;
use DateTimeImmutable;
use DOMDocument;
use DOMXPath;
use RuntimeException;

/** Independent date/scope check plus a retrieved primary-source excerpt; never fetch model-selected hosts. */
final class EuropeanHolidayVerificationService
{
    private const GOVERNMENT_DOMAINS = [
        'AT'=>['oesterreich.gv.at','ris.bka.gv.at','wien.gv.at','bmb.gv.at'], 'BE'=>['belgium.be','belgique.be','belgien.be','emploi.belgique.be','werk.belgie.be','robinfo.oma.be'],
        'BG'=>['government.bg','mlsp.government.bg'], 'CH'=>['admin.ch'], 'CY'=>['gov.cy'], 'CZ'=>['gov.cz','mpsv.cz'],
        'DE'=>['bund.de','gesetze-im-internet.de','bmi.bund.de'], 'DK'=>['borger.dk','bm.dk'],
        'EE'=>['eesti.ee','riigiteataja.ee'], 'ES'=>['boe.es','administracion.gob.es'], 'FI'=>['finlex.fi','valtioneuvosto.fi'],
        'FR'=>['service-public.gouv.fr','service-public.fr','legifrance.gouv.fr','data.gouv.fr','jours-feries.numerique.gouv.fr'],
        'GB'=>['gov.uk'], 'GR'=>['gov.gr','ypergasias.gov.gr'], 'HR'=>['gov.hr','narodne-novine.nn.hr'],
        'HU'=>['kormany.hu','njt.hu'], 'IE'=>['gov.ie','workplacerelations.ie'], 'IS'=>['island.is','government.is'],
        'IT'=>['gazzettaufficiale.it','normattiva.it','governo.it'], 'LI'=>['llv.li','gesetze.li'], 'LT'=>['lrv.lt','e-seimas.lrs.lt'],
        'LU'=>['guichet.public.lu','legilux.public.lu'], 'LV'=>['likumi.lv','lm.gov.lv'], 'MT'=>['gov.mt','legislation.mt'],
        'NL'=>['government.nl','rijksoverheid.nl'], 'NO'=>['regjeringen.no','lovdata.no'], 'PL'=>['gov.pl','isap.sejm.gov.pl'],
        'PT'=>['gov.pt','diariodarepublica.pt'], 'RO'=>['gov.ro','legislatie.just.ro'], 'SE'=>['regeringen.se','riksdagen.se'],
        'SI'=>['gov.si','pisrs.si'], 'SK'=>['gov.sk','slov-lex.sk'],
    ];

    public function __construct(private readonly ?Closure $fetch = null, private readonly ?array $officialSources = null) {}

    public static function domains(string $country): array { return self::GOVERNMENT_DOMAINS[$country] ?? []; }

    public static function officialUrl(string $country, string $url): bool
    {
        if (!EuropeanHolidayAiService::sourceUrl($url)) { return false; }
        $host=strtolower((string)parse_url($url,PHP_URL_HOST));
        foreach(self::domains($country) as $domain){if($host===$domain || str_ends_with($host,'.'.$domain)){return true;}}
        return false;
    }

    public function calendar(string $country, int $year): array
    {
        if (!isset(EuropeanHolidayService::countryNames()[$country]) || $year<1900 || $year>9999) { throw new RuntimeException('Ungültiger Kalenderbereich.'); }
        $url='https://nagerholidays.com/api/v4/Holidays/'.$country.'/'.$year;
        $raw=$this->get($url);$data=json_decode($raw,true);
        if(!is_array($data)||!array_is_list($data)||count($data)>100){throw new RuntimeException('Kein gültiger unabhängiger Jahreskalender.');}
        $rows=[];
        foreach($data as $row){
            if(!is_array($row)||($row['countryCode']??'')!==$country||!is_string($row['date']??null)||!is_string($row['name']??null)){throw new RuntimeException('Ungültige Kalenderdaten.');}
            $date=DateTimeImmutable::createFromFormat('!Y-m-d',$row['date']);
            if(!$date||$date->format('Y-m-d')!==$row['date']||(int)$date->format('Y')!==$year){throw new RuntimeException('Ungültiges Kalenderdatum.');}
            if(($row['nationalHoliday']??null)!==true || !array_key_exists('subdivisionCodes',$row) || $row['subdivisionCodes']!==null || !in_array('Public',$row['holidayTypes']??[],true)){continue;}
            if(trim($row['name'])===''||mb_strlen($row['name'])>180||preg_match('/[<>\x00-\x1f\x7f]/u',$row['name'])){throw new RuntimeException('Ungültiger Feiertagsname.');}
            $rows[]=['date'=>$row['date'],'provider_name'=>$row['name'],'local_name'=>is_string($row['localName']??null)?$row['localName']:''];
        }
        if(!$rows){throw new RuntimeException('Keine nationalen Feiertage unabhängig bestätigt.');}
        return ['url'=>$url,'sha256'=>hash('sha256',$raw),'rows'=>$rows];
    }

    public function verify(string $country, array $rows, array $calendar): array
    {
        $allowed=[];foreach($calendar['rows'] as $entry){$allowed[$entry['date'].'|'.$entry['provider_name']]=$entry;}
        $pages=[];$verified=[];$rejected=0;
        foreach($rows as $row){
            if(!isset($allowed[$row['date'].'|'.($row['provider_name']??'')]) || !self::officialUrl($country,$row['source_url']) || ($this->officialSources!==null && !EuropeanHolidaySourceSettings::allows($this->officialSources,$country,$row['source_url']))){$rejected++;continue;}
            $reference=$allowed[$row['date'].'|'.$row['provider_name']];
            if ($row['existing_id']>0 && !in_array(self::normalize($row['name']), [self::normalize($reference['provider_name']), self::normalize($reference['local_name']??'')], true)) { $rejected++; continue; }
            $url=$row['source_url'];
            if(!array_key_exists($url,$pages)){
                if(count($pages)>=8){$rejected++;continue;}
                try{$raw=$this->get($url);$pages[$url]=['hash'=>hash('sha256',$raw),'records'=>self::records($raw)];}catch(\Throwable){$pages[$url]=null;}
            }
            $page=$pages[$url];$quote=self::normalize((string)($row['evidence_quote']??''));
            $name=self::normalize((string)($row['official_name']??''));$dateText=self::normalize((string)($row['date_text']??''));
            $date=new DateTimeImmutable($row['date']);
            $formats=['Y-m-d','d.m.Y','j.n.Y','j F Y','F j, Y','F j Y','d F Y'];
            $dates=array_map(static fn(string $format):string=>$date->format($format),$formats);
            if(!$page||strlen($quote)<10||mb_strlen($quote)>600||$name===''||!str_contains($quote,$name)||!str_contains(mb_strtolower($quote),mb_strtolower(self::normalize($row['provider_name'])))||!in_array($dateText,$dates,true)||!str_contains($quote,$dateText)||!self::recordContains($page['records'],$quote,$dateText,$row['provider_name'])){$rejected++;continue;}
            // New names are copied from the independent source, never invented/translated by the model.
            if($row['existing_id']===0){$row['name']=$row['provider_name'];}
            $row['primary_sha256']=$page['hash'];$row['provider_url']=$calendar['url'];$row['provider_sha256']=$calendar['sha256'];
            $verified[]=$row;
        }
        return ['rows'=>$verified,'rejected'=>$rejected];
    }

    private static function normalize(string $text): string { return trim(preg_replace('/\s+/u',' ',str_replace(['’','‘'], "'", html_entity_decode($text,ENT_QUOTES|ENT_HTML5,'UTF-8')))??''); }
    /** Never combine evidence from different events, table rows or paragraphs. */
    private static function records(string $raw): array
    {
        if (str_starts_with(ltrim($raw), '{') || str_starts_with(ltrim($raw), '[')) {
            $data = json_decode($raw, true);
            if (!is_array($data)) { throw new RuntimeException('Ungültige amtliche JSON-Quelle.'); }
            $records = [];
            $walk = static function(array $node) use (&$walk, &$records): void {
                $parts = [];
                foreach ($node as $value) {
                    if (is_array($value)) { $walk($value); }
                    elseif (is_string($value)) { $parts[] = $value; }
                }
                if ($parts) { $records[] = self::normalize(implode(' ', $parts)); }
            };
            $walk($data);
            return $records;
        }
        $dom = new DOMDocument(); $previous = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<?xml encoding="UTF-8">'.$raw, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($dom);
            foreach ($xpath->query('//script|//style|//noscript') as $node) { $node->parentNode->removeChild($node); }
            foreach ($xpath->query('//td|//th|//br') as $node) { $node->appendChild($dom->createTextNode(' ')); }
            $records = [];
            foreach ($xpath->query('//tr|//li[not(.//li)]|//p[not(ancestor::tr) and not(ancestor::li)]') as $node) {
                $records[] = self::normalize($node->textContent);
            }
            return $records;
        } finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
    }

    private static function recordContains(array $records, string $quote, string $dateText, string $name): bool
    {
        foreach ($records as $record) {
            if (!str_contains($record, $quote)) { continue; }
            // An excerpt may not hide another full date in the same source record.
            $withoutDate = str_replace($dateText, '', $record);
            if (preg_match('/\\b(?:\\d{4}-\\d{1,2}-\\d{1,2}|\\d{1,2}[.\\/\\-]\\d{1,2}[.\\/\\-]\\d{4}|\\d{1,2} [A-Za-z]+ \\d{4}|[A-Za-z]+ \\d{1,2},? \\d{4})\\b/u', $withoutDate)) { continue; }
            // Accept compact calendar records only. Prose (including negation or an unrelated event)
            // must never become a proof merely because it mentions the same date and name.
            $remainder = str_ireplace([self::normalize($name), $dateText], '', $record);
            $remainder = preg_replace('/\b(?:Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday|substitute day|bank holiday|public holiday)\b/i', '', $remainder) ?? '';
            if (preg_match('/[^\s,;:()\-]/u', $remainder)) { continue; }
            return true;
        }
        return false;
    }
    private function get(string $url): string
    {
        if($this->fetch){return ($this->fetch)($url);}
        if(!function_exists('curl_init'))throw new RuntimeException('PHP-cURL fehlt.');
        $handle=curl_init($url);$body='';
        curl_setopt_array($handle,[CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_HTTPHEADER=>['Accept: application/json,text/html','User-Agent: WeConnect-HolidayVerification/1.0'],CURLOPT_WRITEFUNCTION=>static function($h,string $chunk)use(&$body):int{if(strlen($body)+strlen($chunk)>1048576)return 0;$body.=$chunk;return strlen($chunk);}]);
        $ok=curl_exec($handle);$status=(int)curl_getinfo($handle,CURLINFO_RESPONSE_CODE);unset($handle);
        if($ok===false||$status!==200)throw new RuntimeException('Feiertagsquelle nicht abrufbar.');
        return $body;
    }
}
