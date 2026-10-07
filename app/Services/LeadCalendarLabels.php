<?php
declare(strict_types=1);
namespace App\Services;

use App\Tenancy\{LeadTenantMode,TenantDomain};
use PDO;

/** Tenant wording for Outlook only; the historical Wenzel wording remains unchanged. */
final class LeadCalendarLabels
{
    private static function tenant(PDO $pdo,?int $id): ?array
    {
        if(!LeadTenantMode::enabled() || !$id)return null;
        $q=$pdo->prepare('SELECT code,name FROM app_tenants WHERE id=?');$q->execute([$id]);
        $row=$q->fetch(PDO::FETCH_ASSOC)?:throw new \DomainException('Kalendermandant nicht verfügbar.');
        return $row['code']==='wenzel'?null:$row;
    }
    public static function category(PDO $pdo,array $category,?int $tenant):array
    {
        $own=self::tenant($pdo,$tenant);
        if(!$own || trim((string)$category['name'])==='')return $category;
        $label=preg_replace('/^Wenzel\s*[–-]\s*/u','',trim((string)$category['name']));
        $category['name']=$own['name'].' – '.$label;
        return $category;
    }
    public static function intro(PDO $pdo,LeadCalendarContext $context,bool $followUp):string
    {
        $own=self::tenant($pdo,(int)($context->binding['tenant_id']??0));
        $name=$own?($context->name('leads')?:$own['name'].' WeLead'):'Wenzel WeLead';
        $system=$own?$own['name']:'Wenzel';
        return 'Systemeintrag aus '.$name.".\n".($followUp
            ? 'Diese Wiedervorlage wird im '.$system."-System verwaltet.\n\n"
            : 'Änderungen in Outlook werden automatisch auf die im '.$system."-System gespeicherten Werte zurückgesetzt.\n\n");
    }
    public static function cancellation(PDO $pdo,LeadCalendarContext $context):string
    {
        $own=self::tenant($pdo,(int)($context->binding['tenant_id']??0));
        return 'Der Termin wurde in '.($own?($context->name('appointments')?:$own['name'].' WeConnect'):'Wenzel WeConnect').' abgesagt.';
    }
    public static function conflict(PDO $pdo,LeadCalendarContext $context):string
    {
        $own=self::tenant($pdo,(int)($context->binding['tenant_id']??0));
        return 'Termin wurde in Outlook und '.($own['name']??'Wenzel').' geändert.';
    }
    public static function calendarName(PDO $pdo,?LeadCalendarContext $context,string $bucket):string
    {
        $own=self::tenant($pdo,(int)($context?->binding['tenant_id']??0));
        $suffix=$bucket==='appointments'?'WeConnect':'WeLead';
        return $own?($context->name($bucket)?:$own['name'].' '.$suffix):'Wenzel '.$suffix;
    }
    public static function baseUrl(PDO $pdo,?int $tenant,string $legacy):string
    {
        $own=self::tenant($pdo,$tenant);
        return $own?TenantDomain::baseUrl($own['code'],$pdo):$legacy;
    }
    public static function systemEntry(string $preview):bool
    {
        return stripos($preview,'Systemeintrag aus Wenzel Offer')!==false
            || stripos($preview,'Systemeintrag aus Wenzel WeLead')!==false
            || preg_match('/^Systemeintrag aus .+\.\s*(?:Diese Wiedervorlage wird im .+-System verwaltet\.|Änderungen in Outlook werden automatisch auf die im .+-System gespeicherten Werte zurückgesetzt\.)/u',trim($preview))===1;
    }
}
