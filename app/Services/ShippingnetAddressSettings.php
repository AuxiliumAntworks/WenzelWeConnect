<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use RuntimeException;

final class ShippingnetAddressSettings
{
    public static function load(PDO $pdo): array
    {
        $stored = json_decode(OfferSettingStore::get($pdo, 'shippingnet_companies_config', '{}'), true);
        $config=array_replace(['cron_enabled'=>false, 'recipients'=>[], 'excluded_prefixes'=>['WENZEL ILV'], 'name_threshold'=>82, 'score_threshold'=>80], is_array($stored) ? $stored : []);
        foreach (['recipients','excluded_prefixes'] as $key) {
            $values=is_array($config[$key]) ? $config[$key] : (preg_split('/[;,\r\n]+/',(string)$config[$key]) ?: []);
            $config[$key]=array_values(array_filter(array_map('trim',array_filter($values,'is_string')),static fn($v)=>$v!==''));
        }
        $config['cron_enabled']=in_array($config['cron_enabled'],[true,1,'1'],true);
        foreach (['name_threshold'=>82,'score_threshold'=>80] as $key=>$default) {
            $value=filter_var($config[$key],FILTER_VALIDATE_INT);
            $config[$key]=$value !== false && $value >= 60 && $value <= 100 ? $value : $default;
        }
        return $config;
    }

    public static function save(PDO $pdo, array $input): void
    {
        $recipients = preg_split('/[;,\s]+/', trim((string)($input['recipients'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($recipients as $email) if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Ungültige Benachrichtigungsadresse: '.$email);
        $prefixes = array_values(array_filter(array_map('trim', preg_split('/\R/u', (string)($input['excluded_prefixes'] ?? '')) ?: [])));
        foreach ($prefixes as $prefix) if (mb_strlen($prefix) < 3 || mb_strlen($prefix) > 100) throw new RuntimeException('Ausschlusspräfixe müssen 3 bis 100 Zeichen lang sein.');
        $name = filter_var($input['name_threshold'] ?? 82, FILTER_VALIDATE_INT);
        $score = filter_var($input['score_threshold'] ?? 80, FILTER_VALIDATE_INT);
        if ($name === false || $score === false || $name < 60 || $name > 100 || $score < 60 || $score > 100) throw new RuntimeException('Ähnlichkeitsschwellen müssen zwischen 60 und 100 liegen.');
        $config = ['cron_enabled'=>!empty($input['cron_enabled']), 'recipients'=>array_values(array_unique($recipients)), 'excluded_prefixes'=>$prefixes, 'name_threshold'=>$name, 'score_threshold'=>$score];
        OfferSettingStore::save($pdo, 'shippingnet_companies_config', json_encode($config, JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE), 'json', 'Shipping.net-Unternehmensabgleich');
    }
}
