<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\OfferTextVariableService;
use DomainException;
use PDO;

/**
 * 27.11.2026 (Wenzel-Umschaltung): Globale Textvariablen (Einstellungen → Textvariablen) im PDF-Stand erfassen.
 * Seit GM-5 (30.11.2026, Migration 572) für jeden Mandanten mit seinen Werten (eigener Wert vor Grundwert); vor der Migration
 * wie bisher nur für den Bestandsmandanten (GlobalTextVariableValues).
 */
final class TenantOfferPdfGlobalVariables
{
    private const MAX_VARIABLES=500;

    public function capture(PDO $pdo,int $tenant): array
    {
        if(!$pdo->inTransaction())throw new \LogicException('Global variable capture requires snapshot transaction');
        if($tenant<1)return [];
        $values=[];
        foreach(\App\Services\GlobalTextVariableValues::forTenant($pdo,$tenant,self::MAX_VARIABLES) as $key=>$value){
            if(!preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/D',$key))continue;
            $values[$key]=$value;
        }
        return $values===[]?[]:['tenant_id'=>$tenant,'values'=>$values];
    }

    /** Erfasste Werte; ältere Stände ohne Erfassung liefern keine Werte. */
    public static function values(array $stand): array
    {
        $captured=$stand['global_text_variables']??[];
        if($captured===[])return [];
        if(!is_array($captured)||(int)($captured['tenant_id']??0)!==(int)($stand['tenant_id']??0)||!is_array($captured['values']??null))throw new DomainException('Fremder Stand globaler Textvariablen.');
        foreach($captured['values'] as $key=>$value)if(!is_string($key)||!is_string($value))throw new DomainException('Ungültiger Stand globaler Textvariablen.');
        return $captured['values'];
    }
}
