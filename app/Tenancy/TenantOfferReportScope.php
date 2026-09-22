<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
final class TenantOfferReportScope
{
    public static function current(PDO $pdo,bool $export=false): ?array
    {
        if(!OfferReadMode::enabled())return null;
        if(\App\Auth\Auth::isViewAsActive()||\App\Auth\Auth::isImpersonating())throw new \DomainException('Auswertung im Ansichtswechsel gesperrt.');
        $c=TenantCustomerRelation::context($pdo);
        if($export)(new TenantOfferAccess($pdo))->requireAction($c['actor'],$c['tenant'],'analytics.export');
        return self::forActor($pdo,$c['actor'],$c['tenant']);
    }
    public static function forActor(PDO $pdo,int $actor,int $tenant): array
    {
        $access=new TenantOfferAccess($pdo);$access->requireAction($actor,$tenant,'analytics.view');$access->requireAction($actor,$tenant,'view');
        $read=OfferReadFilter::forUser($actor,$tenant);$report=OfferReadFilter::forAction($actor,$tenant,'action.offers.analytics.view','report_');
        return ['where'=>array_merge($read['where'],$report['where'],['o.hidden_at IS NULL']),'params'=>$read['params']+$report['params']];
    }
}
