<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Core\Database;
use App\Core\ServerErrorMonitor;
use App\Services\MonthlyVatCheckService;
use App\Services\SystemCronService;
use Throwable;

final class SystemCronController extends AbstractController
{
    public function europeanHolidays(): never { $this->run(fn(): array=>$this->service()->europeanHolidays(),'european_holidays',true); }
    public function shippingnetCompanies(): never { $this->run(fn(): array=>$this->service()->shippingnetCompanies(),null,true); }
    public function shippingnetCompaniesWorker(): never { $this->run(fn(): array=>$this->service()->shippingnetCompaniesWorker(),null,true); }
    public function translogicaSyncWorker(): never { $this->run(fn(): array=>$this->service()->translogicaSyncWorker(),'translogica_sync_worker',true); }
    public function monthlyVatCheck(): never { $this->run(fn(): array=>$this->service()->monthlyVatCheck(),'monthly_vat_check'); }
    public function address0BmdImport(): never { $this->run(fn(): array=>$this->service()->address0BmdImport(),'address0_bmd_import'); }
    public function contactDataCompletion(): never { $this->run(fn(): array=>$this->service()->contactDataCompletion(),'contact_data_completion',true); }
    public function tenderReminders(): never
    {
        $this->run(function():array{
            $result=\App\Services\TenderReminderService::sendDueReminders(Database::pdo());
            $status=!empty($result['disabled'])?'disabled':(($result['failed']??0)>0?'partial':'ok');
            \App\Services\CronStatusService::record(Database::pdo(),'tender_reminders',['status'=>$status]+$result);
            return ['ok'=>($result['failed']??0)===0,'status'=>$status]+$result;
        },'tender_reminders',true);
    }
    public function tenderPortalReminders(): never
    {
        $this->run(function(): array {
            $result=(new \App\Services\TenderPortalReminderService())->run(Database::pdo());
            $status=!empty($result['disabled'])?'disabled':(!empty($result['migration_required'])?'migration_required':($result['failed']>0?'partial':'ok'));
            \App\Services\CronStatusService::record(\App\Core\Database::pdo(), 'tender_portal_reminders',['status'=>$status]+$result);
            return ['ok'=>true,'status'=>$status]+$result;
        },'tender_portal_reminders',true);
    }
    public function leadNotifications(): never
    {
        $this->run(function(): array {
            $result=\App\Services\LeadNotificationQueueService::process(Database::pdo());
            $status=$result['failed'] > 0 ? 'partial' : 'ok';
            \App\Services\CronStatusService::record(\App\Core\Database::pdo(), 'lead_notifications',['status'=>$status]+$result);
            return ['ok'=>$result['failed'] === 0,'status'=>$status]+$result;
        },'lead_notifications',true);
    }
    public function salesReminders(): never { $this->run(fn(): array=>$this->service()->salesReminders($_SERVER)); }

    public function monthlyVatProgress(): never
    {
        header('Content-Type: application/json; charset=utf-8');
        $pdo=Database::pdo();
        $ids=[];
        foreach (preg_split('/\s*,\s*/',(string)($_GET['ids']??''),-1,PREG_SPLIT_NO_EMPTY)?:[] as $rawId) {
            $id=(int)$rawId;
            if ($id>0) { $ids[$id]=$id; }
        }
        $statusClass=static fn(string $status): string=>match($status){
            'running'=>'uk-label-warning',
            'completed','completed_with_warnings'=>'w-badge-active',
            'completed_with_errors','failed'=>'uk-label-danger',
            default=>'w-badge-inactive',
        };
        try {
            $runs=[];
            $sourceRuns=$ids ?: array_column(MonthlyVatCheckService::runs($pdo,3),'id','id');
            foreach ($sourceRuns as $id) {
                $id=(int)$id;
                if ($id<1) { continue; }
                $progress=MonthlyVatCheckService::progress($pdo,$id);
                if (!empty($progress['ok'])) {
                    $progress['status_class']=$statusClass((string)($progress['status']??''));
                    $progress['action_url']=!empty($progress['done'])?(string)($progress['report_url']??('/system/vat-checks/report?id='.$id)):'/system/settings/monthly-vat-check?run='.$id;
                    $progress['action_label']=!empty($progress['done'])?'Bericht':'Status';
                }
                $runs[]=$progress;
            }
            echo json_encode(['ok'=>true,'runs'=>$runs],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        } catch (Throwable $exception) {
            ServerErrorMonitor::capture($exception);
            http_response_code(500);
            echo json_encode(['ok'=>false,'message'=>$exception->getMessage()],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    private function run(callable $action,?string $statusKey=null,bool $strictJson=false): never
    {
        header('Content-Type: application/json; charset=utf-8');
        if ($strictJson) { header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer'); }
        $expected=\App\Services\CronAccessService::key(\App\Core\Database::pdo());
        $provided=\App\Services\CronAccessService::provided($_GET, $_SERVER);
        if ($expected==='' || !hash_equals($expected,$provided)) {
            http_response_code(403);
            $response=['ok'=>false,'status'=>'forbidden','error'=>'forbidden','hint'=>'Cron-Schlüssel fehlt oder stimmt nicht.','configured'=>$expected!=='','provided'=>$provided!==''];
            if ($statusKey!==null) { \App\Services\CronStatusService::record(\App\Core\Database::pdo(), $statusKey,$response); }
            echo json_encode($response,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }
        try {
            echo json_encode($action(),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (Throwable $exception) {
            ServerErrorMonitor::capture($exception);
            http_response_code(500);
            $response=['ok'=>false,'build'=>defined('WENZEL_BUILD_ID')?(string)WENZEL_BUILD_ID:null,'status'=>'error','error'=>$exception->getMessage()];
            if ($statusKey!==null) { \App\Services\CronStatusService::record(\App\Core\Database::pdo(), $statusKey,$response); }
            echo json_encode($response,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        }
        exit;
    }

    private function service(): SystemCronService { return new SystemCronService(); }
}
