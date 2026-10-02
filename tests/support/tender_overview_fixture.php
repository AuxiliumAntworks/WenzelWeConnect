<?php
declare(strict_types=1);
function tenderOverviewFixture(bool $long=false): array
{
    $t = ['id'=>125,'title'=>'Transportausschreibung Österreich – Deutschland','customer_name'=>'Musterunternehmen Logistik GmbH',
        'status_code'=>'submitted','status_label'=>'Abgegeben','category_label'=>'Jahresausschreibung','priority_label'=>'Normal',
        'customer_contact_name'=>'Anna Muster','processor_name'=>'Max Mustermann','sales_name'=>'Eva Beispiel',
        'created_at'=>'2026-09-01 10:00:00','submission_deadline'=>'2026-10-09 12:00:00','description'=>'Transportausschreibung mit mehreren Abholstellen und Zustellregionen.'];
    $documents = [['id'=>11,'original_name'=>'Ausschreibungsunterlagen.pdf','document_group'=>'original','version_no'=>1,'created_at'=>'2026-09-01 12:00:00','successor_id'=>null],
        ['id'=>12,'original_name'=>'Preise_und_Laufzeiten.xlsx','document_group'=>'final','version_no'=>2,'created_at'=>'2026-09-29 14:30:00','successor_id'=>null],
        ['id'=>10,'original_name'=>'Preise_und_Laufzeiten.xlsx','document_group'=>'final','version_no'=>1,'created_at'=>'2026-09-28 14:30:00','successor_id'=>12]];
    $approval = ['mode'=>'all','status'=>'approved','created_at'=>'2026-09-29 15:00:00','completed_at'=>'2026-10-01 11:00:00','decisions'=>[
        ['name'=>'Eva Beispiel','status'=>'approved','decided_at'=>'2026-10-01 11:00:00','note'=>'Konditionen geprüft.'],
        ['name'=>'Max Mustermann','status'=>'approved','decided_at'=>'2026-09-30 11:00:00','note'=>'Freigegeben.']]];
    $submission = ['channel'=>'portal','submitted_by_name'=>'Max Mustermann','destination'=>'Kundenportal','external_reference'=>'REF-125','note'=>'Upload bestätigt.','submitted_at'=>'2026-10-02 08:59:00'];
    $rules = [['title'=>'Abgabe vorbereiten','reminder_kind'=>'deadline_before','offset_unit'=>'days','offset_value'=>3,'status_code'=>'active']];
    if($long){$t['title']=str_repeat('Langtext_Transportausschreibung_',8);$t['customer_name']=str_repeat('Musterunternehmen ',10);$t['description']=str_repeat('Mehrere Abholstellen und Zustellregionen mit besonderen Anforderungen. ',70);
        for($i=0;$i<45;$i++)$documents[]=['id'=>100+$i,'original_name'=>str_repeat('Dokument_mit_langem_Dateinamen_',6).$i.'.pdf','document_group'=>'working','version_no'=>1,'created_at'=>'2026-09-29 14:30:00','successor_id'=>null];
    }
    foreach($documents as &$document)$document['mime_type']=str_ends_with($document['original_name'],'.pdf')?'application/pdf':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';unset($document);
    return ['tenant_id'=>1,'tenant_name'=>'Muster Logistik GmbH','tender'=>$t,'documents'=>$documents,'approval'=>$approval,'submission'=>$submission,
        'timeline'=>App\Services\TenderOverviewTimeline::build($t,$rules,$approval,$submission,'2026-10-02 09:00:00'),
        'url'=>'https://example.invalid/system/tenders/show?tenant=1&id=125&tab=overview','created_at'=>'2026-10-02 09:00:00','design'=>App\Tenancy\TenantDesignCatalog::defaults()];
}
