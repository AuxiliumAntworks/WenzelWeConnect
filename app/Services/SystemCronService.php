<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class SystemCronService
{
    public function europeanHolidays(): array
    {
        $pdo=Database::pdo();
        $result=(new EuropeanHolidayRefreshService($pdo))->run();
        CronStatusService::record($pdo, 'european_holidays', $result);
        return $result;
    }

    public function shippingnetCompanies(): array
    {
        $pdo=Database::pdo();$queue=new ShippingnetAddressQueue($pdo);
        return $queue->enqueueIncoming((string)($_GET['dry_run'] ?? '') === '1');
    }
    public function shippingnetCompaniesWorker(): array
    {
        if (PHP_SAPI !== 'cli') throw new \RuntimeException('Den Queue-Worker als PHP-CLI-Cron starten; HTTP führt keine langen Importaufträge aus.');
        set_time_limit(0);
        return ['ok'=>true,'job'=>(new ShippingnetAddressQueue(Database::pdo()))->processNext()];
    }
    public function monthlyVatCheck(): array
    {
        $pdo=Database::pdo();
        $batchLimit=max(1,min(20,(int)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'monthly_vat_check_cron_batch_limit','2')));
        $start=$this->cronMinute((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'monthly_vat_check_cron_window_start','00:00'),0);
        $end=$this->cronMinute((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'monthly_vat_check_cron_window_end','05:00'),300);
        $now=((int)date('G'))*60+(int)date('i');
        $inside=$start===$end || ($start<$end ? ($now>=$start && $now<$end) : ($now>=$start || $now<$end));
        $window=['window_start'=>$this->formatMinute($start),'window_end'=>$this->formatMinute($end)];
        if (!$inside) {
            $response=['ok'=>true,'skipped'=>true,'reason'=>'outside_window','message'=>'UID-/VAT-Cron ist nur im Nachtfenster aktiv.']+$window+['server_time'=>date('H:i'),'build'=>$this->buildId()];
            \App\Services\CronStatusService::record(\App\Core\Database::pdo(), 'monthly_vat_check',$response+['status'=>'skipped']);
            return $response;
        }
        MonthlyVatPlanService::startDueRuns($pdo);
        $background=MonthlyVatCheckService::processRunningRuns($pdo,1,1,45,0,$batchLimit);
        if (!empty($background['runs_processed']) || !empty($background['has_running'])) {
            $response=['build'=>$this->buildId(),'message'=>'Laufende UID-/VAT-Prüfung wurde im Hintergrund fortgesetzt.']+$background;
            \App\Services\CronStatusService::record(\App\Core\Database::pdo(), 'monthly_vat_check',$response+['status'=>'ok','skipped'=>false]+$window);
            return $response;
        }
        $response=['build'=>$this->buildId()]+MonthlyVatCheckService::run($pdo,'cron',0,false);
        \App\Services\CronStatusService::record(\App\Core\Database::pdo(), 'monthly_vat_check',$response+['status'=>'ok','skipped'=>false]+$window);
        return $response;
    }

    /** Translogica-Testlauf: verarbeitet höchstens einen wartenden Lauf (Plesk-PHP 8.5 mit pdo_sqlsrv). */
    public function translogicaSyncWorker(): array
    {
        $pdo=Database::pdo();
        $runs=new TranslogicaSyncRunService($pdo);
        $result=$runs->processNext(TranslogicaSyncRunService::fromTranslogica());
        if (!in_array($result['status'] ?? '',['idle','busy'],true)) CronStatusService::record($pdo,'translogica_sync_worker',$result);
        if (($result['status'] ?? '')==='idle') {
            // Translogica-Import (Paket B, Nutzerentscheidungen 19.11.2026): nur wenn kein Testlauf wartet; eigene Sperre.
            try {
                $import=new TranslogicaImportService($pdo);
                if ($import->ready()) $result['import']=$import->processNext(TranslogicaSyncRunService::fromTranslogica(), static function(string $event,int $user,string $type,string $id,array $data): void { \App\Core\Audit::log($event,$user,$type,$id,$data); });
            } catch (\Throwable $e) {
                $result['import']=['ok'=>false,'status'=>'failed','error'=>mb_substr($e->getMessage(),0,300)];
            }
            if (!in_array($result['import']['status'] ?? 'idle',['idle','busy'],true)) CronStatusService::record($pdo,'translogica_import_worker',$result['import']);
        }
        if (($result['status'] ?? '')==='idle') {
            // Adresspool „Systemadressen“ (Konzept _docs/adresspool-konzept.md, 21.11.2026): täglich ab 0:30, vor dem Umsatzlauf; eigene Sperre.
            try {
                $result['pool']=(new CustomerSourcePool($pdo))->runIfDue(static fn(): TranslogicaPoolSource => new TranslogicaPoolSource(\App\External\TranslogicaConfig::connect()));
            } catch (\Throwable $e) {
                $result['pool']=['status'=>'failed','error'=>mb_substr($e->getMessage(),0,300)];
            }
            if (!in_array($result['pool']['status'] ?? 'idle',['idle','busy'],true)) CronStatusService::record($pdo,'customer_source_pool',$result['pool']);
            // Shipping.net-Systemadressen (Adresspool Paket 2, 23.11.2026): jede neue Datei im SN-Eingang automatisch, eigene Sperre wie oben.
            try {
                $result['pool_shippingnet']=(new CustomerSourcePool($pdo))->runShippingnet(new ShippingnetPoolSource());
            } catch (\Throwable $e) {
                $result['pool_shippingnet']=['status'=>'failed','error'=>mb_substr($e->getMessage(),0,300)];
            }
            if (!in_array($result['pool_shippingnet']['status'] ?? 'idle',['idle','busy'],true)) CronStatusService::record($pdo,'customer_source_pool_shippingnet',$result['pool_shippingnet']);
            // Neuanlage aus dem Pool (Paket 4a, Konzept _docs/adresspool-konzept.md): nur mit Schalter customer_source_create_enabled = 1; eigene Sperre.
            try {
                $result['pool_create']=(new CustomerSourceCreation($pdo))->runIfEnabled();
            } catch (\Throwable $e) {
                $result['pool_create']=['status'=>'failed','error'=>mb_substr($e->getMessage(),0,300)];
            }
            if (!in_array($result['pool_create']['status'] ?? 'idle',['idle','busy'],true)) CronStatusService::record($pdo,'customer_source_creation',$result['pool_create']);
            // Kennzeichen für den Kundenlistenfilter „Adressabgleich“ (Paket 4b): täglich ab 0:45, eigene Sperre.
            try {
                $result['pool_flags']=(new CustomerSourceFlags($pdo))->refreshIfDue();
            } catch (\Throwable $e) {
                $result['pool_flags']=['status'=>'failed','error'=>mb_substr($e->getMessage(),0,300)];
            }
            if (!in_array($result['pool_flags']['status'] ?? 'idle',['idle','busy'],true)) CronStatusService::record($pdo,'customer_source_flags',$result['pool_flags']);
        }
        if (($result['status'] ?? '')==='idle' && TranslogicaRevenueSync::enabled()) {
            // Translogica-Umsatzimport (Konzept 20.11.2026): Erstbefüllung, täglich 1:00, sonntags Vollabgleich, „Umsätze einlesen“; eigene Sperre.
            try {
                $result['revenue']=(new TranslogicaRevenueSync($pdo))->processNext(static fn(): TranslogicaRevenueSource => new TranslogicaRevenueSource(\App\External\TranslogicaConfig::connect()));
            } catch (\Throwable $e) {
                $result['revenue']=['status'=>'failed','error'=>mb_substr($e->getMessage(),0,300)];
            }
            if (!in_array($result['revenue']['status'] ?? 'idle',['idle','busy','running'],true)) CronStatusService::record($pdo,'translogica_revenue_worker',$result['revenue']);
        }
        if (($result['status'] ?? '')!=='busy') {
            // VIES-Warteschlange des Abgleichs: gedrosselt, höchstens 15 UIDs bzw. 40 s je Aufruf.
            $result['vies']=(new TranslogicaViesQueue($pdo))->processBatch(static fn(string $uid): array=>ViesVatService::check($uid));
            // Wochenreport: montags ab 7:00, höchstens einmal je Kalenderwoche (eigener Status in offer_settings).
            $result['report']=(new TranslogicaSyncReportService($pdo))->runIfDue($runs,new \DateTimeImmutable('now'));
        }
        return $result;
    }

    public function address0BmdImport(): array
    {
        $response=['build'=>$this->buildId()]+Address0ImportAnalysisService::processRunningBmdUidImportRuns(Database::pdo(),3,500,45,0);
        \App\Services\CronStatusService::record(\App\Core\Database::pdo(), 'address0_bmd_import',$response+['status'=>'ok']);
        return $response;
    }

    public function contactDataCompletion(): array
    {
        $result=ContactDataCompletionService::run(Database::pdo(),'cron',0,false);
        \App\Services\CronStatusService::record(\App\Core\Database::pdo(), 'contact_data_completion',['status'=>'ok']+$result);
        return ['build'=>$this->buildId()]+$result;
    }

    public function salesReminders(array $server = []): array
    {
        $result=\App\Services\OfferReminderProcessor::process(\App\Core\Database::pdo(), 50, server: $server);
        \App\Services\CronStatusService::record(\App\Core\Database::pdo(), 'sales_reminders',['status'=>'ok']+$result);
        return ['ok'=>true,'source'=>'cron','path'=>'/cron/sales-reminders']+$result;
    }

    private function cronMinute(string $value,int $default): int
    {
        if (!preg_match('/^(\d{1,2}):(\d{2})$/',trim($value),$matches)) { return $default; }
        return max(0,min(23,(int)$matches[1]))*60+max(0,min(59,(int)$matches[2]));
    }

    private function formatMinute(int $minute): string
    {
        return sprintf('%02d:%02d',intdiv($minute,60),$minute%60);
    }

    private function buildId(): ?string
    {
        return defined('WENZEL_BUILD_ID') ? (string)WENZEL_BUILD_ID : null;
    }
}
