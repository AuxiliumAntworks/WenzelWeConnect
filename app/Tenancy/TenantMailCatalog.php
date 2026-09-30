<?php
declare(strict_types=1);
namespace App\Tenancy;
use InvalidArgumentException;
final class TenantMailCatalog
{
    public const TRANSPORTS=['disabled'=>'Kein Versand','smtp'=>'SMTP','microsoft_graph_system'=>'Microsoft 365 / Graph','php_mail'=>'PHP-Systemmail'];
    public const FIELDS=[
        'transport'=>['Versandsystem','disabled'],
        'from_email'=>['Absenderadresse',''],
        'from_name'=>['Absendername',''],
        'reply_to_email'=>['Antwortadresse',''],
        'archive_bcc'=>['Archiv-BCC',''],
        'smtp_host'=>['SMTP-Server',''],
        'smtp_port'=>['SMTP-Port','587'],
        'smtp_encryption'=>['SMTP-Verschlüsselung','tls'],
        'smtp_username'=>['SMTP-Benutzername',''],
        'smtp_helo'=>['SMTP-HELO','localhost'],
        'smtp_timeout'=>['SMTP-Zeitlimit (Sekunden)','20'],
        'm365_tenant_id'=>['Microsoft-Verzeichnis-ID',''],
        'm365_client_id'=>['Microsoft-Anwendungs-ID',''],
    ];
    public static function defaults():array{return array_map(static fn($f)=>$f[1],self::FIELDS);}
    /** SMTP cannot be newly selected; existing profiles must not change on unrelated saves. */
    public static function formTransports(string $current): array
    {
        $options = self::TRANSPORTS;
        unset($options['smtp']);
        if ($current === 'smtp') {
            $options = ['smtp'=>'Bestehenden Versandweg beibehalten'] + $options;
        }
        return $options;
    }

    /** Restore only omitted SMTP fields from the authorized, revision-checked tenant panel. */
    public static function withStoredSmtpValues(array $input, array $stored): array
    {
        foreach (self::FIELDS as $key => $_) {
            if (str_starts_with($key, 'smtp_') && !array_key_exists($key, $input)) {
                $input[$key] = $stored[$key];
            }
        }
        return $input;
    }
    public static function validate(array $v):array
    {
        if(array_diff(array_keys(self::FIELDS),array_keys($v))||array_diff(array_keys($v),array_keys(self::FIELDS)))throw new InvalidArgumentException('Unvollständige Maileinstellungen.');
        foreach($v as $k=>&$value){
            if(!is_string($value)||!mb_check_encoding($value,'UTF-8')||mb_strlen($value)>190||preg_match('/[\x00-\x1f\x7f]/u',$value))throw new InvalidArgumentException('Ungültiger Wert: '.self::FIELDS[$k][0]);
            $value=trim($value);
        }unset($value);
        if(!array_key_exists($v['transport'],self::TRANSPORTS))throw new InvalidArgumentException('Unbekanntes Versandsystem.');
        foreach(['from_email','reply_to_email','archive_bcc'] as $k)if($v[$k]!==''&&!filter_var($v[$k],FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Ungültige E-Mail-Adresse: '.self::FIELDS[$k][0]);
        if($v['transport']!=='disabled'&&$v['from_email']==='')throw new InvalidArgumentException('Bitte eine Absenderadresse eingeben.');
        foreach(['smtp_host','smtp_helo'] as $k)if($v[$k]!==''&&!preg_match('/^[A-Za-z0-9][A-Za-z0-9.-]*$/D',$v[$k]))throw new InvalidArgumentException('Ungültiger Servername.');
        if(!ctype_digit($v['smtp_port'])||(int)$v['smtp_port']<1||(int)$v['smtp_port']>65535)throw new InvalidArgumentException('Ungültiger SMTP-Port.');
        if(!ctype_digit($v['smtp_timeout'])||(int)$v['smtp_timeout']<1||(int)$v['smtp_timeout']>60)throw new InvalidArgumentException('SMTP-Zeitlimit muss zwischen 1 und 60 Sekunden liegen.');
        if(!in_array($v['smtp_encryption'],['tls','ssl'],true))throw new InvalidArgumentException('SMTP benötigt TLS oder SSL.');
        if($v['transport']==='smtp'&&$v['smtp_host']==='')throw new InvalidArgumentException('Bitte einen SMTP-Server eingeben.');
        foreach(['m365_tenant_id','m365_client_id'] as $k)if($v[$k]!==''&&!preg_match('/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}$/D',$v[$k]))throw new InvalidArgumentException('Microsoft-IDs müssen gültige UUIDs sein.');
        ksort($v);return $v;
    }
}
