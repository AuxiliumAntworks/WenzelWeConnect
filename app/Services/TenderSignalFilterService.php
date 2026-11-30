<?php
declare(strict_types=1);
namespace App\Services;

use InvalidArgumentException;

final class TenderSignalFilterService
{
    public const LABELS = ['red'=>'Kritisch','yellow'=>'Demnächst','green'=>'Im Zeitplan','neutral'=>'Entwurf / ohne Frist','grey'=>'Abgeschlossen'];

    /** Match TenderRepository::ampel before counting and pagination. */
    public static function filter(mixed $value, ?int $now = null): array
    {
        if (!is_string($value) || ($value !== '' && !isset(self::LABELS[$value]))) {
            throw new InvalidArgumentException('Bitte einen gültigen Ampelfilter auswählen.');
        }
        if ($value === '') { return ['value'=>'','sql'=>'','params'=>[]]; }
        $now ??= time();
        $params = [':signal'=>$value, ':signal_now'=>date('Y-m-d H:i:s',$now), ':signal_two_days'=>date('Y-m-d H:i:s',$now+2*86400), ':signal_five_days'=>date('Y-m-d H:i:s',$now+5*86400)];
        $final = [];
        foreach (TenderCatalogService::finalStatuses() as $index=>$status) {
            $key = ':signal_final_'.$index;
            $final[] = $key;
            $params[$key] = $status;
        }
        // Nutzerentscheidung 30.11.2026: „Abgegeben“ zählt in der Liste als „Abgeschlossen“ (wie TenderSubmittedDeadline in der Anzeige).
        $params[':signal_submitted'] = TenderSubmittedDeadline::STATUS;
        $isFinal = '('.($final ? 't.status_code IN ('.implode(',',$final).')' : '1=0').' OR t.status_code = :signal_submitted)';
        $open = 'EXISTS (SELECT 1 FROM tender_price_requests sr WHERE sr.tender_id=t.id AND sr.status_code NOT IN (\'accepted\',\'declined\',\'done\',\'not_usable\'))';
        $sql = "(CASE WHEN $isFinal THEN 'grey'
            WHEN t.submission_deadline < :signal_now THEN 'red'
            WHEN $open AND t.submission_deadline <= :signal_two_days THEN 'red'
            WHEN t.submission_deadline <= :signal_five_days OR $open THEN 'yellow'
            WHEN t.status_code = 'draft' OR t.submission_deadline IS NULL THEN 'neutral'
            ELSE 'green' END) = :signal";
        return ['value'=>$value,'sql'=>$sql,'params'=>$params];
    }
}
