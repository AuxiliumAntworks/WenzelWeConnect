<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\LeadCatalogService;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;

/** Validated local business fields; integration state is never accepted from a form. */
final class TenantLeadWorkflow
{
    public const FIELDS = ['lead_type_code','status_code','start_at','end_at','follow_up_at','location','result_text','responsible_user_id','customer_contact_id'];

    public static function normalize(PDO $pdo, array $input): array
    {
        if (array_diff(array_keys($input), self::FIELDS)) throw new InvalidArgumentException('Unbekannte Lead-Felder.');
        foreach ($input as $value) if (!is_string($value)) throw new InvalidArgumentException('Ungültige Lead-Felder.');
        $data = array_fill_keys(self::FIELDS, '');
        $data['lead_type_code'] = 'request';
        $data['status_code'] = 'open';
        $data = array_replace($data, $input);
        if (!isset(LeadCatalogService::types()[$data['lead_type_code']])) throw new InvalidArgumentException('Ungültige Leadart.');
        if (!isset(LeadCatalogService::statuses($pdo)[$data['status_code']])) throw new InvalidArgumentException('Ungültiger oder inaktiver Status.');
        foreach (['start_at','end_at','follow_up_at'] as $field) $data[$field] = self::date($data[$field]);
        if ($data['end_at'] !== null && ($data['start_at'] === null || $data['end_at'] <= $data['start_at'])) {
            throw new InvalidArgumentException('Das Ende muss nach dem Beginn liegen.');
        }
        foreach (['location'=>255,'result_text'=>10000] as $field=>$max) {
            $data[$field] = trim(str_replace(["\r\n","\r"], "\n", $data[$field]));
            if (!mb_check_encoding($data[$field], 'UTF-8') || mb_strlen($data[$field]) > $max
                || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u', $data[$field])) {
                throw new InvalidArgumentException('Ungültiger Ort oder Ergebnistext.');
            }
        }
        if ($data['lead_type_code'] === 'appointment' && ($data['start_at'] === null || $data['end_at'] === null || $data['location'] === '')) {
            throw new InvalidArgumentException('Ein Termin benötigt Beginn, Ende und Ort.');
        }
        foreach(['responsible_user_id','customer_contact_id'] as $field) {
            $raw=$data[$field]===''?'0':$data[$field];
            if(!ctype_digit($raw)||strlen($raw)>10||(float)$raw>4294967295) throw new InvalidArgumentException('Ungültige Personenzuordnung.');
            $data[$field]=(int)$raw;
        }
        return $data;
    }

    private static function date(string $raw): ?string
    {
        if ($raw === '') return null;
        $format = str_contains($raw, 'T') ? 'Y-m-d\TH:i' : 'Y-m-d H:i:s';
        $date = DateTimeImmutable::createFromFormat('!'.$format, $raw, new DateTimeZone('Europe/Vienna'));
        if (!$date || $date->format($format) !== $raw || (int)$date->format('Y') < 1000) {
            throw new InvalidArgumentException('Ungültiges Datum oder ungültige Uhrzeit.');
        }
        return $date->format('Y-m-d H:i:s');
    }
}
