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
        $config=array_replace(['cron_enabled'=>false, 'sales_volume_only'=>true, 'recipients'=>[], 'excluded_prefixes'=>['WENZEL ILV'], 'name_threshold'=>82, 'score_threshold'=>80], is_array($stored) ? $stored : []);
        foreach (['recipients','excluded_prefixes'] as $key) {
            $values=is_array($config[$key]) ? $config[$key] : (preg_split('/[;,\r\n]+/',(string)$config[$key]) ?: []);
            $config[$key]=array_values(array_filter(array_map('trim',array_filter($values,'is_string')),static fn($v)=>$v!==''));
        }
        $config['cron_enabled']=in_array($config['cron_enabled'],[true,1,'1'],true);
        $config['sales_volume_only']=in_array($config['sales_volume_only'],[true,1,'1'],true);
        foreach (['name_threshold'=>82,'score_threshold'=>80] as $key=>$default) {
            $value=filter_var($config[$key],FILTER_VALIDATE_INT);
            $config[$key]=$value !== false && $value >= 60 && $value <= 100 ? $value : $default;
        }
        $config['pool_tenant_id']=self::poolTenant($pdo);
        return $config;
    }

    /**
     * Mandant der Shipping.net-Systemadressen (Adresspool Paket 2, Nutzerentscheidung 23.11.2026: Einstellung, Startwert Wenzel
     * per Migration 533). 0 = nicht festgelegt; dann werden keine Shipping.net-Dateien in den Pool übernommen.
     */
    public static function poolTenant(PDO $pdo): int
    {
        $value=filter_var(OfferSettingStore::get($pdo, self::POOL_TENANT_KEY, '0'),FILTER_VALIDATE_INT);
        return $value !== false && $value > 0 ? $value : 0;
    }

    public const POOL_TENANT_KEY='shippingnet_pool_tenant_id';

    public static function save(PDO $pdo, array $input): void
    {
        $recipients = preg_split('/[;,\s]+/', trim((string)($input['recipients'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($recipients as $email) if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Ungültige Benachrichtigungsadresse: '.$email);
        $prefixes = array_values(array_filter(array_map('trim', preg_split('/\R/u', (string)($input['excluded_prefixes'] ?? '')) ?: [])));
        foreach ($prefixes as $prefix) if (mb_strlen($prefix) < 3 || mb_strlen($prefix) > 100) throw new RuntimeException('Ausschlusspräfixe müssen 3 bis 100 Zeichen lang sein.');
        $name = filter_var($input['name_threshold'] ?? 82, FILTER_VALIDATE_INT);
        $score = filter_var($input['score_threshold'] ?? 80, FILTER_VALIDATE_INT);
        if ($name === false || $score === false || $name < 60 || $name > 100 || $score < 60 || $score > 100) throw new RuntimeException('Ähnlichkeitsschwellen müssen zwischen 60 und 100 liegen.');
        $config = ['cron_enabled'=>!empty($input['cron_enabled']), 'sales_volume_only'=>!empty($input['sales_volume_only']), 'recipients'=>array_values(array_unique($recipients)), 'excluded_prefixes'=>$prefixes, 'name_threshold'=>$name, 'score_threshold'=>$score];
        $tenant=filter_var($input['pool_tenant_id'] ?? '',FILTER_VALIDATE_INT);
        if ($tenant !== false && $tenant > 0) {
            $stmt=$pdo->prepare('SELECT COUNT(*) FROM app_tenants WHERE id=?');
            $stmt->execute([$tenant]);
            if ((int)$stmt->fetchColumn() !== 1) throw new RuntimeException('Der gewählte Mandant ist nicht vorhanden.');
        } else $tenant=0;
        OfferSettingStore::save($pdo, self::POOL_TENANT_KEY, (string)$tenant, 'number', 'Shipping.net: Mandant der Systemadressen', 'Mandant, dem die Shipping.net-Systemadressen zugeordnet werden (0 = keine Übernahme in den Adresspool).');
        OfferSettingStore::save($pdo, 'shippingnet_companies_config', json_encode($config, JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE), 'json', 'Shipping.net-Unternehmensabgleich');
    }
}
