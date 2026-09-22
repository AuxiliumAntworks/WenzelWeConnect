<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class ShippingnetAddressNotificationService
{
    public static function send(PDO $pdo, int $id, array $config): void
    {
        $repo=new ShippingnetAddressRepository($pdo); $run=$repo->run($id);
        if (!$run || $run['notification_status'] === 'sent') return;
        $recipients=$config['recipients'];
        if (!$recipients) { $repo->updateRun($id,['notification_status'=>'not_configured']); return; }
        try {
            $plan=json_decode($run['result_json'],true,512,JSON_THROW_ON_ERROR);
            $newMissing=array_filter($plan['missing'],static fn($m) => $m['new_missing']);
            $counts=array_count_values(array_column($plan['rows'],'status'));
            $body='Shipping.net-Unternehmensabgleich: '.$run['filename']."\n";
            foreach (['matched'=>'Zugeordnet','branch'=>'Niederlassungsvorschläge','manual'=>'Manuell zu klären','excluded'=>'Ausgeschlossen','error'=>'Fehlerhafte Zeilen'] as $key=>$label) $body.=$label.': '.($counts[$key] ?? 0)."\n";
            if (!empty($plan['error'])) $body.=$plan['error']."\n";
            $body.='Erstmals in der Importdatei fehlende Kundennummern: '.count($newMissing)."\n";
            if ($newMissing) $body.="Die Zuordnungen sind in WeConnect hinterlegt; ihre BusinessPartnerNumber fehlt in dieser Importdatei. Bitte Exportumfang und Kundennummer prüfen.\n";
            foreach ($newMissing as $missing) $body.=$missing['source_customer_number'].' · '.$missing['source_customer_name']."\n";
            $body.='Bericht: /system/settings/shippingnet-companies?run='.$id;
            $from=OfferSettingStore::get($pdo,'offer_mail_from_email');
            if (!filter_var($from,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Absender in den Maileinstellungen fehlt.');
            $sent=MailDeliveryService::attachments(implode(', ',$recipients),'Shipping.net-Unternehmensabgleich #'.$id,nl2br(htmlspecialchars($body,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),$from,OfferSettingStore::get($pdo,'offer_mail_from_name','WeConnect'),$from,[],'','',true);
            if (!$sent) throw new RuntimeException('Mailversand wurde nicht bestätigt.');
            $repo->updateRun($id,['notification_status'=>'sent','notification_error'=>null]);
        } catch (Throwable $e) { $repo->updateRun($id,['notification_status'=>'failed','notification_error'=>mb_substr($e->getMessage(),0,2000)]); }
    }
}
