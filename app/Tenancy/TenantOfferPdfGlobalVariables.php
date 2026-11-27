<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\OfferTextVariableService;
use DomainException;
use PDO;

/**
 * 27.11.2026 (Wenzel-Umschaltung): Globale Textvariablen (Einstellungen → Textvariablen, Tabelle global_text_variables) wie im
 * bisherigen Weg (OfferTextVariableService::globalVariableMap) im PDF-Stand erfassen. Die Tabelle hat keinen Mandantenbezug und
 * enthält Werte des Bestandsmandanten (z. B. company.name); sie werden daher nur für den Bestandsmandanten übernommen.
 */
final class TenantOfferPdfGlobalVariables
{
    private const MAX_VARIABLES=500;

    public function capture(PDO $pdo,int $tenant): array
    {
        if(!$pdo->inTransaction())throw new \LogicException('Global variable capture requires snapshot transaction');
        if($tenant<1||TenantLegacyOwner::id($pdo)!==$tenant||!DatabaseSchema::cachedTableExists($pdo,'global_text_variables'))return [];
        $rows=$pdo->query('SELECT variable_key,variable_value FROM global_text_variables WHERE is_active=1 ORDER BY sort_order,variable_key LIMIT '.(self::MAX_VARIABLES+1))->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)>self::MAX_VARIABLES)throw new DomainException('Zu viele globale Textvariablen.');
        $values=[];
        foreach($rows as $row){
            $key=trim((string)($row['variable_key']??''));
            if($key===''||!preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/D',$key)||array_key_exists($key,$values))continue;
            $values[$key]=OfferTextVariableService::globalPlainValue($row['variable_value']??'');
        }
        return ['tenant_id'=>$tenant,'values'=>$values];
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
