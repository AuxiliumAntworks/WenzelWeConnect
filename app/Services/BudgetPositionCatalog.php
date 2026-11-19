<?php
declare(strict_types=1);
namespace App\Services;

/**
 * Budget positions as in the Excel template „VORLAGE Budget_2026“ (Nutzerentscheidungen 17.11.2026):
 * revenues per region with up to ten customer rows plus „restliche Kunden“, sub-contractor costs and
 * contribution margin DB 1. No personnel, overheads, DB 2/DB 3 or target margin. „CMR Versicherung / Timocom“ (5014)
 * removed on user request 18.11.2026.
 * Accounts and booking type follow the template's „Importdatei“ (EU = 4200, Drittland = 4050).
 */
final class BudgetPositionCatalog
{
    public const CUSTOMER_SLOTS = 10;
    public const BOOKING_TYPE = '1001';
    public const MONTHS = ['Jän','Feb','Mrz','Apr','Mai','Jun','Jul','Aug','Sep','Okt','Nov','Dez'];

    /** @var array<string,array{label:string,rest:string,account:string}> */
    public const REVENUES = [
        'revenue_domestic'=>['label'=>'Umsatzerlöse Inland','rest'=>'restliche Kunden Inland','account'=>'4000'],
        'revenue_third'=>['label'=>'Umsatzerlöse Drittland','rest'=>'restliche Kunden Drittland','account'=>'4050'],
        'revenue_eu'=>['label'=>'Umsatzerlöse EU','rest'=>'restliche Kunden EU','account'=>'4200'],
    ];

    /** @var array<string,array{label:string,short:string,account:string}> label = vollständige Bezeichnung (Export, Tooltip), short = Zeilenbeschriftung (Nutzerentscheidung 18.11.2026) */
    public const COSTS = [
        'cost_sub_domestic'=>['label'=>'Aufwendungen für Subfrächter Inland','short'=>'Subfrächter Inland','account'=>'5000'],
        'cost_sub_third'=>['label'=>'Aufwendungen für Subfrächter Drittland','short'=>'Subfrächter Drittland','account'=>'5002'],
        'cost_sub_eu'=>['label'=>'Aufwendungen für Subfrächter EU','short'=>'Subfrächter EU','account'=>'5001'],
    ];

    /** Notes per area (Nutzerentscheidung 18.11.2026: one Editor.js note per revenue region and one for costs). */
    public const NOTE_AREAS = [
        'revenue_domestic'=>'Notiz Umsatzerlöse Inland',
        'revenue_third'=>'Notiz Umsatzerlöse Drittland',
        'revenue_eu'=>'Notiz Umsatzerlöse EU',
        'costs'=>'Notiz Aufwendungen',
    ];

    /** Order of the export rows (template sheet „Importdatei“): revenues, then costs. */
    public static function exportRows(): array
    {
        $rows=[];
        foreach (self::REVENUES as $code=>$position) $rows[$code]=['label'=>$position['label'],'account'=>$position['account']];
        foreach (self::COSTS as $code=>$position) $rows[$code]=['label'=>$position['label'],'account'=>$position['account']];
        return $rows;
    }

    public static function isRevenue(string $code): bool { return isset(self::REVENUES[$code]); }
    public static function isCost(string $code): bool { return isset(self::COSTS[$code]); }

    /** Every editable line key: "code:slot". Revenue slot 0 = „restliche Kunden“, 1..10 = customers. */
    public static function lineKeys(): array
    {
        $keys=[];
        foreach (array_keys(self::REVENUES) as $code) {
            for ($slot=1;$slot<=self::CUSTOMER_SLOTS;$slot++) $keys[]=$code.':'.$slot;
            $keys[]=$code.':0';
        }
        foreach (array_keys(self::COSTS) as $code) $keys[]=$code.':0';
        return $keys;
    }
}
