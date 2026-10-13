<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Admin\SuperadminDataDashboard;
use App\Auth\Auth;
use App\Core\Database;
use App\Services\DashboardService;

final class DashboardController extends AbstractController
{
    public function index(): void
    {
        $pdo=Database::pdo();$user=Auth::user()?:[];$userId=(int)($user['id']??current_user_id()??0);
        $designPreview=null;$designPreviewService=new \App\Tenancy\TenantDashboardDesignPreview($pdo);
        if(array_key_exists('design_preview',$_GET)){
            header('Cache-Control: private, no-store');
            try{
                if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Designvorschau ist im Ansichtswechsel gesperrt.');
                $designPreview=$designPreviewService->load($userId,$_GET['design_preview']);
            }catch(\DomainException $e){http_response_code(403);echo \e($e->getMessage());return;}
        }
        if($userId>0&&Auth::can('customers.edit')){$mailStatus=\App\Services\M365SelectionService::status($pdo,$userId,true);if(empty($mailStatus['ok'])){$this->redirect('/system/leads/mail-accounts?mail_status='.rawurlencode((string)($mailStatus['reason']??'required')));}}
        $dashboard=(new DashboardService())->load($pdo,$user);
        $dashboard['user']=$user;$dashboard['title']='Dashboard'.(trim((string)($user['name']??$user['username']??''))!==''?' '.trim((string)($user['name']??$user['username'])):'');
        $dashboard['isSuperadmin']=current_user_is_superadmin();
        $dashboard['dataDashboard']=$dashboard['isSuperadmin']?SuperadminDataDashboard::snapshot($pdo,isset($_GET['data_refresh'])):null;
        $dashboard['fuelPriceData']=\App\Services\DashboardFuelPriceService::load($pdo,isset($_GET['fuel_refresh'])&&$dashboard['isSuperadmin']);
        $dashboard['usdEurRateData']=\App\Services\DashboardExchangeRateService::usd($pdo,isset($_GET['fx_refresh'])&&$dashboard['isSuperadmin']);
        $dashboard['offers'] = \App\Views\OfferStatusRenderer::rows($dashboard['offers'], \App\Services\OfferStatusService::options($pdo), \App\Services\OfferStatusColorService::load($pdo));
        $dashboard['greetingData'] = \App\Services\DashboardGreetingPageService::data($pdo, $user);
        $dashboard['offerAchievements'] = \App\Services\DashboardOfferAchievementService::load($pdo, $user);
        $dashboard['holidayRows'] = \App\Services\EuropeanHolidayService::upcoming($pdo, 30, 14);
        $dashboard['holidaysReady'] = \App\Services\EuropeanHolidayService::tableReady($pdo);
        $dashboard['portalLoginReminders']=[];
        if(Auth::can('tenders.view')){
            try{
                $portalContext=\App\Tenancy\TenantTenderMode::enabled()?\App\Tenancy\TenantCustomerRelation::tenderContext($pdo):null;
                $portalAccess=$portalContext?new \App\Tenancy\TenantTenderPortalAccess($userId,$portalContext['tenant']):null;
                $dashboard['portalLoginReminders']=(new \App\Services\TenderPortalService($portalAccess))->dueForUser($pdo,$userId);
                $dashboard['portalReminderTenant']=$portalContext['tenant']??0;
            }catch(\DomainException){}catch(\RuntimeException $e){if($e->getCode()!==403)throw $e;}
        }
        $dashboard['newsData']=\App\Services\NewsContextService::dashboard($pdo,$userId);
        $dashboard['designPreview']=$designPreview;
        if($designPreview){
            try{echo $designPreviewService->render($userId,$designPreview,fn()=>$this->render('dashboard/index',$dashboard));}
            catch(\DomainException $e){http_response_code(403);echo \e($e->getMessage());}
        }else echo $this->render('dashboard/index',$dashboard);
    }
}
