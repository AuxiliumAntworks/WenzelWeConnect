<?php
declare(strict_types=1);
namespace App\Services;

use App\Tenancy\LeadRecordAccess;
use PDO;
use RuntimeException;
use Throwable;

/** Status and reminder form retain their existing fields and transitions. */
final class LeadStatusService
{
    public static function save(PDO $pdo,int $id,int $actor,string $status,?string $followUp,?string $completedAt,?LeadRecordAccess $access): array
    {
        $pdo->beginTransaction();
        try {
            if ($access) {
                $before=$access->requireRecord($id,true);
            } else {
                $s=$pdo->prepare('SELECT * FROM leads WHERE id=? FOR UPDATE');$s->execute([$id]);
                $before=$s->fetch(PDO::FETCH_ASSOC) ?: throw new RuntimeException('Lead nicht gefunden.',404);
            }
            $s=$pdo->prepare('UPDATE leads SET status_code=:status_code,follow_up_at=:follow_up_at,completed_at=:completed_at,updated_by=:updated_by,updated_at=NOW() WHERE id=:lead_id');
            $s->execute([':status_code'=>$status,':follow_up_at'=>$followUp,':completed_at'=>$completedAt,':updated_by'=>$actor?:null,':lead_id'=>$id]);
            $pdo->commit();
            return $before;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }
}
