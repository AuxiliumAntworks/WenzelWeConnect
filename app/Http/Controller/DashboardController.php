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
        if($userId>0&&Auth::can('customers.edit')){$mailStatus=\App\Services\M365SelectionService::status($pdo,$userId,true);if(empty($mailStatus['ok'])){$this->redirect('/admin/leads/mail-accounts?mail_status='.rawurlencode((string)($mailStatus['reason']??'required')));}}
        $dashboard=(new DashboardService())->load($pdo,$user);
        $dashboard['user']=$user;$dashboard['title']='Dashboard'.(trim((string)($user['name']??$user['username']??''))!==''?' '.trim((string)($user['name']??$user['username'])):'');
        $dashboard['isSuperadmin']=current_user_is_superadmin();
        $dashboard['dataDashboard']=$dashboard['isSuperadmin']?SuperadminDataDashboard::snapshot($pdo,isset($_GET['data_refresh'])):null;
        $dashboard['fuelPriceData']=\wenzel_dashboard_fuel_prices($pdo,isset($_GET['fuel_refresh'])&&$dashboard['isSuperadmin']);
        $dashboard['usdEurRateData']=\wenzel_dashboard_usd_eur_rate($pdo,isset($_GET['fx_refresh'])&&$dashboard['isSuperadmin']);
        $dashboard['offers'] = \App\Views\OfferStatusRenderer::rows($dashboard['offers'], \App\Services\OfferStatusService::options($pdo));
        echo $this->render('dashboard/index',$dashboard);
    }
}
