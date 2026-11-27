<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use RuntimeException;

/** Read-only registry check of a server-owned manual import row. */
final class ShippingnetViesService
{
    public function __construct(private readonly PDO $pdo) {}

    public function check(array $input, ?callable $http = null): array
    {
        $line=(int)($input['line'] ?? 0);
        $job=(string)($input['job_id'] ?? '');
        $run=(int)($input['run_id'] ?? 0);
        if ($line<2 || ($job !== '') === ($run>0)) throw new RuntimeException('Eindeutiger Testlauf oder Importbericht fehlt.');
        if ($job !== '') {
            $row=(new ShippingnetAddressQueue($this->pdo))->previewRow($job,$line);
        } else {
            $report=(new ShippingnetAddressRepository($this->pdo))->run($run);
            if (!$report) throw new RuntimeException('Importbericht nicht gefunden.');
            $rows=json_decode($report['result_json'],true,512,JSON_THROW_ON_ERROR)['rows'];
            $row=null;
            foreach ($rows as $candidate) if ((int)$candidate['line']===$line) {$row=$candidate;break;}
            if (!$row) throw new RuntimeException('Importzeile nicht gefunden.');
        }
        return self::checkRow($row,$http);
    }

    public static function checkRow(array $row, ?callable $http = null): array
    {
        if (!in_array($row['status'],['manual','matched','branch','error'],true) || empty($row['data'])) throw new RuntimeException('VIES-Prüfung ist nur für zuordenbare oder fehlerhafte Importzeilen mit Daten verfügbar.');
        $source=ShippingnetAddressComparisonService::source($row['data']);
        $uid=trim($source['uid_number']);
        $normalized=VatNumberService::normalize($uid,$source['country_code']);
        $country=$normalized['country_code'];
        $result=['ok'=>false,'valid'=>false,'uid'=>$normalized['display'],'checked_at'=>date(DATE_ATOM)];
        if ($uid==='') return array_replace($result,['uid'=>'','message'=>'Keine UID in der Importzeile vorhanden.']);
        if (!in_array($country,explode(' ','AT BE BG CY CZ DE DK EE EL ES FI FR HR HU IE IT LT LU LV MT NL PL PT RO SE SI SK XI'),true)) {
            return $result+['message'=>'Für dieses UID-Land ist keine VIES-Prüfung verfügbar.'];
        }
        $result=array_replace($result,ViesVatService::check($uid,$source['country_code'],$http));
        $address=ShippingnetAddressFormatService::text((string)($result['address'] ?? ''),$country);
        return $result+['address_display'=>$address['text'],'address_country'=>$address['country_code'],'address_format_error'=>$address['error'],'address_fields'=>$address['fields'] ?? ['country_code'=>$address['country_code']]];
    }
}
