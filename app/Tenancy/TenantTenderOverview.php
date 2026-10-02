<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\{TenderCategoryService,TenderCatalogService,TenderOverviewTimeline};
use PDO;
use DomainException;

/** Read-only, credential-free capture for the internal tender report. */
final class TenantTenderOverview
{
    public function __construct(private PDO $pdo, private string $root) {}

    public static function version(array $report): string
    {
        unset($report['created_at'],$report['timeline'],$report['appended_document_ids']);
        return hash('sha256',json_encode($report,JSON_THROW_ON_ERROR));
    }

    public static function ids(mixed $input,int $maximum=100): array
    {
        if(!is_array($input)||count($input)>$maximum)throw new \InvalidArgumentException('Ungültige Auswahl.');
        $ids=[];
        foreach($input as $value){
            if(!is_int($value)&&!is_string($value))throw new \InvalidArgumentException('Ungültige Auswahl.');
            $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if(!$id||in_array($id,$ids,true))throw new \InvalidArgumentException('Ungültige Auswahl.');
            $ids[]=$id;
        }
        sort($ids);return $ids;
    }

    public function file(int $actor,int $tenant,int $id,string $expected,array $selected): array
    {
        $selected=self::ids($selected);
        $report=$this->capture($actor,$tenant,$id);
        if(!hash_equals(self::version($report),$expected))throw new PermissionConflict('Die Ausschreibung wurde geändert. Bitte die Übersicht neu öffnen.');
        $rows=array_column($report['documents'],null,'id');$files=[];$size=0;
        foreach($selected as $document){
            if(!isset($rows[$document])||$rows[$document]['mime_type']!=='application/pdf')throw new DomainException('Nur verfügbare PDF-Dokumente dieser Ausschreibung können angehängt werden.');
            $file=(new TenantTenderDocuments($this->pdo,$this->root))->download($actor,$tenant,$id,$document);
            $size+=strlen($file['bytes']);
            if($size>32*1024*1024)throw new DomainException('Die ausgewählten PDFs überschreiten zusammen 32 MiB. Bitte die Auswahl verkleinern.');
            if(!str_starts_with($file['bytes'],'%PDF-'))throw new DomainException('Keine lesbare PDF-Datei: '.$file['name']);
            $files[]=$file;
        }
        $report['appended_document_ids']=$selected;
        $file=(new \App\Services\TenderOverviewPdfService())->create($report,$files);
        if(!hash_equals($expected,self::version($this->capture($actor,$tenant,$id))))throw new PermissionConflict('Die Ausschreibung wurde während der PDF-Erzeugung geändert. Bitte neu öffnen.');
        return $file+['report'=>$report];
    }

    public function capture(int $actor, int $tenant, int $id): array
    {
        $ownsTransaction = !$this->pdo->inTransaction();
        if ($ownsTransaction) {
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $this->pdo->beginTransaction();
        }
        try {
            $documentService = new TenantTenderDocuments($this->pdo, $this->root);
            $parent = $documentService->authorize($actor, $tenant, $id);
            $scope = TenantScopeReadFilter::forUser($actor,$tenant,'tenders','overview_');
            $s = $this->pdo->prepare("SELECT t.id,t.title,t.description,t.status_code,t.priority_code,t.category_code,t.submission_deadline,t.created_at,
                c.name AS customer_name,pc.name AS processor_name,sc.name AS sales_name
                FROM tenders t JOIN customers c ON c.id=t.customer_id
                LEFT JOIN wenzel_contacts pc ON pc.id=t.processor_contact_id
                LEFT JOIN wenzel_contacts sc ON sc.id=t.sales_contact_id
                WHERE t.id=:id AND t.tenant_id=:tenant AND ".$scope['where']);
            $s->execute([':id'=>$id,':tenant'=>$tenant]+$scope['params']);
            $tender = $s->fetch(PDO::FETCH_ASSOC) ?: throw new DomainException('Ausschreibung nicht verfügbar.');
            $tender['customer_contact_name'] = implode(' · ',array_column((new TenantTenderContacts($this->pdo))->listing($actor,$tenant,$parent),'name'));
            $documents = $documentService->listing($actor,$tenant,$id);
            $s = $this->pdo->prepare('SELECT id,mime_type FROM tender_documents WHERE tender_id=?');
            $s->execute([$id]); $mimes = $s->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach ($documents as &$document) $document['mime_type'] = $mimes[$document['id']] ?? ''; unset($document);
            $s = $this->pdo->prepare('SELECT r.title,r.reminder_kind,r.offset_value,r.offset_unit,r.status_code FROM tender_general_reminders r JOIN tenders t ON t.id=r.tender_id WHERE t.id=? AND t.tenant_id=? ORDER BY r.id');
            $s->execute([$id,$tenant]); $rules = $s->fetchAll(PDO::FETCH_ASSOC);
            $tender['status_label'] = (new TenantTenderWorkspace($this->pdo))->statuses(false)[$tender['status_code']] ?? $tender['status_code'];
            $tender['priority_label'] = TenderCatalogService::priorityLabel((string)$tender['priority_code']);
            $tender['category_label'] = TenderCategoryService::labels($this->pdo)[$tender['category_code'] ?? ''] ?? 'Nicht zugeordnet';
            $approval = (new TenantTenderApproval($this->pdo, $this->root))->current($actor, $tenant, $id);
            $submission = (new TenantTenderSubmission($this->pdo, $this->root))->current($actor, $tenant, $id);
            $s = $this->pdo->prepare('SELECT name,entry_domain FROM app_tenants WHERE id=? AND access_enabled=1');
            $s->execute([$tenant]);
            $company = $s->fetch(PDO::FETCH_ASSOC);
            $domain = $company ? TenantDomain::normalize((string)$company['entry_domain']) : '';
            if (!$domain) throw new DomainException('Für den Mandanten fehlt eine gültige Einstiegsdomain.');
            $url = 'https://'.$domain.'/system/tenders/show?'.http_build_query(['tenant'=>$tenant,'id'=>$id,'tab'=>'overview']);
            $s = $this->pdo->prepare('SELECT p.values_json own_values,b.values_json base_values FROM tenant_design_profiles p JOIN tenant_design_profiles b ON b.scope_id=0 AND b.tenant_id IS NULL WHERE p.scope_id=? AND p.tenant_id=?');
            $s->execute([$tenant,$tenant]);
            $design = $s->fetch(PDO::FETCH_ASSOC);
            if (!$design) throw new DomainException('Das Mandantendesign oder Grunddesign ist nicht eingerichtet.');
            $base = TenantDesignCatalog::validate(json_decode($design['base_values'],true,512,JSON_THROW_ON_ERROR),true);
            $own = TenantDesignCatalog::validate(json_decode($design['own_values'],true,512,JSON_THROW_ON_ERROR));
            $design = TenantDesignCatalog::validate(array_replace($base,$own),true);
            $createdAt = (new \DateTimeImmutable('now',new \DateTimeZone('Europe/Vienna')))->format('Y-m-d H:i:s');
            $timeline = TenderOverviewTimeline::build($tender,$rules,$approval,$submission,$createdAt);
            $result = ['tenant_id'=>$tenant,'tenant_name'=>$company['name'],'tender'=>$tender,'documents'=>$documents,
                'approval'=>$approval,'submission'=>$submission,'reminders'=>$rules,'timeline'=>$timeline,'url'=>$url,'design'=>$design,'created_at'=>$createdAt];
            if ($ownsTransaction) $this->pdo->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($ownsTransaction && $this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
