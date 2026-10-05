<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use App\Core\DatabaseSchema;
use App\Services\TenderCatalogService;

/** Read-only, evidence-based workflow summary shared by detail and approval views. */
final class TenantTenderWorkflow
{
    public function __construct(private PDO $pdo,private string $root) {}
    public function summary(int $actor,int $tenant,int $tender): array
    {
        $row=(new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
        $round=(new TenantTenderApproval($this->pdo,$this->root))->current($actor,$tenant,$tender);
        $submission=(new TenantTenderSubmission($this->pdo,$this->root))->current($actor,$tenant,$tender);
        $legacy=!$round&&$row['status_code']==='approval';
        $labels=['stopped'=>'Teilnahme beendet','prepared'=>'Keine Freigabe erforderlich','pending'=>'Freigabe ausstehend','approved'=>'Intern freigegeben','rejected'=>'Abgelehnt','withdrawn'=>'Zur Bearbeitung geöffnet'];
        $status=$legacy?'Altstatus: Zur Freigabe gesendet':TenderCatalogService::statusLabel($row['status_code']);
        $approval=$round?($labels[$round['status']]??$round['status']):'Keine Freigaberunde vorhanden';
        $sent=null;
        if($legacy&&DatabaseSchema::tableExists($this->pdo,'tender_activity_log')){
            $s=$this->pdo->prepare("SELECT a.created_at,u.name AS actor_name FROM tender_activity_log a JOIN tenders t ON t.id=a.tender_id LEFT JOIN users u ON u.id=a.actor_user_id WHERE t.tenant_id=? AND t.id=? AND a.event_type='tender.approval_sent' ORDER BY a.id DESC LIMIT 1");$s->execute([$tenant,$tender]);$sent=$s->fetch(PDO::FETCH_ASSOC)?:null;
        }
        $documentContent=(new TenantTenderDocuments($this->pdo,$this->root))->contentCheck($actor,$tenant,$tender);
        $resultText=(new TenantTenderResultText($this->pdo,$this->root))->current($actor,$tenant,$tender);
        return ['has_result_text'=>!empty($resultText['body']),'document_content'=>$documentContent,'round_status'=>$round['status']??null,'submitted'=>$submission!==null,'submitted_at'=>$submission['submitted_at']??null,'status'=>$status,'approval'=>$approval,'legacy'=>$legacy,'legacy_sent'=>$sent,'legacy_reopened'=>(new TenantTenderReopen($this->pdo,$this->root))->record($tenant,$tender,0),'submission'=>$submission?'Abgabe dokumentiert':'Keine Abgabe dokumentiert','decisions'=>$round['decisions']??[],'series'=>(new TenantTenderCustomerRound($this->pdo))->series($actor,$tenant,$tender)];
    }
}
