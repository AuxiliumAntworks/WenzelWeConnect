<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

/**
 * Ausschreibungsliste, Status „Abgegeben“ (Nutzerentscheidung 30.11.2026, alle Mandanten):
 * statt „N Tage überfällig“ der dokumentierte Abgabezeitpunkt gegen die Abgabefrist; Ampel grau „Abgeschlossen“.
 */
final class TenderSubmittedDeadline
{
    public const STATUS='submitted';

    /** Letzter aktiver (nicht zurückgenommener) Abgabezeitpunkt je angezeigter abgegebener Ausschreibung; eine Abfrage. */
    public static function submittedAt(PDO $pdo,array $rows): array
    {
        $ids=[];
        foreach($rows as $row)if((string)($row['status_code']??'')===self::STATUS&&(int)($row['id']??0)>0)$ids[]=(int)$row['id'];
        $ids=array_values(array_unique($ids));
        if(!$ids||!\App\Core\DatabaseSchema::cachedTableExists($pdo,'tenant_tender_submissions'))return [];
        $withdrawals=\App\Core\DatabaseSchema::cachedTableExists($pdo,'tenant_tender_submission_withdrawals');
        $sql='SELECT s.tender_id,s.submitted_at FROM tenant_tender_submissions s JOIN tenders t ON t.id=s.tender_id AND t.tenant_id=s.tenant_id'
            .($withdrawals?' LEFT JOIN tenant_tender_submission_withdrawals w ON w.submission_id=s.id':'')
            .' WHERE s.tender_id IN ('.implode(',',array_fill(0,count($ids),'?')).')'.($withdrawals?' AND w.id IS NULL':'').' ORDER BY s.id';
        $s=$pdo->prepare($sql);$s->execute($ids);
        $result=[];
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row)$result[(int)$row['tender_id']]=(string)$row['submitted_at'];
        return $result;
    }

    /** Fristtext für abgegebene Ausschreibungen; null für alle anderen Status (bisherige Anzeige). */
    public static function label(array $row,?string $submittedAt): ?string
    {
        if((string)($row['status_code']??'')!==self::STATUS)return null;
        $deadline=trim((string)($row['submission_deadline']??''));
        $deadlineTs=$deadline!==''?strtotime($deadline):false;
        $submittedTs=$submittedAt!==null&&trim($submittedAt)!==''?strtotime($submittedAt):false;
        if(!$deadlineTs||!$submittedTs)return 'Abgegeben';
        return $submittedTs<=$deadlineTs?'Fristgerecht eingereicht':'Nach Fristende eingereicht';
    }
}
