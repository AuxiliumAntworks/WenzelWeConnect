<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\NewsletterService;
use RuntimeException;
use Throwable;

final class NewsletterController extends AbstractController
{
    protected function render(string $view,array $data=[]): string
    {
        if(str_starts_with($view,'newsletters/') && $view!=='newsletters/unsubscribe'){
            $access=$this->service()->requestContext();
            $data+=['newsletterLeadFields'=>$access?\App\Tenancy\LeadRequestContext::fieldsFor($access):'',
                'newsletterLeadTenant'=>$access?->tenant,
                'newsletterUrl'=>static fn(string $url):string=>\App\Services\LeadNewsletterNavigation::url($url,$access)];
        }
        return parent::render($view,$data);
    }

    public function index(): string
    {
        $this->authorize();
        $service = $this->service();
        try { $service->budgetEditorList($this->userId()); }
        catch (Throwable $exception) { error_log('Newsletter budget editor list unavailable: '.$exception->getMessage()); }
        return $this->newsletterRender('newsletters/index', $service->dashboard() + [
            'queue' => $service->queueOverview(),
            'flash' => $this->flash(),
        ]);
    }

    public function templates(): string
    {
        $this->authorize();
        return $this->newsletterRender('newsletters/templates',['templates'=>$this->service()->campaignTemplates(),'flash'=>$this->flash()]);
    }

    public function createCampaignTemplate(): string
    {
        $this->authorize();
        $service=$this->service();
        $template=null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \verify_csrf();
            try {
                $template=$service->createCampaignTemplate($_POST,$this->userId());
                Audit::log('newsletter.campaign_template_created',$this->userId(),'newsletter_campaign_template',(string)$template['id'],['name'=>$template['name'],'source'=>'direct']);
                $this->setFlash('success','Vorlage „'.(string)$template['name'].'“ wurde angelegt.');
                $this->redirect('/system/newsletters/templates/edit?id='.(int)$template['id']);
            } catch (Throwable $exception) {
                $this->setFlash('danger',$exception->getMessage());
                $postedBlocks=json_decode((string)($_POST['content_json'] ?? ''),true);
                $template=[
                    'id'=>0,
                    'name'=>(string)($_POST['name'] ?? ''),
                    'description'=>(string)($_POST['description'] ?? ''),
                    'category'=>(string)($_POST['category'] ?? 'general'),
                    'design_style'=>(string)($_POST['design_style'] ?? 'newsletter_classic'),
                    'subject'=>(string)($_POST['subject'] ?? ''),
                    'preview_text'=>(string)($_POST['preview_text'] ?? ''),
                    'blocks'=>is_array($postedBlocks) ? $postedBlocks : [],
                ];
            }
        }
        $onlyPresentation=$service->dispatchTypes()===['presentation'];
        $template ??= [
            'id'=>0,
            'name'=>'',
            'description'=>'',
            'category'=>$onlyPresentation?'presentation':(string)($_GET['category'] ?? 'general'),
            'design_style'=>$onlyPresentation?'info_mail':(array_values(array_diff($service->dispatchTypes(),['presentation']))[0]??'info_mail'),
            'subject'=>'',
            'preview_text'=>'',
            'blocks'=>[['type'=>'text','text'=>'','url'=>''],['type'=>'signature','text'=>'<p>Freundliche Grüße</p>{signatur}','url'=>'']],
        ];
        try { $images=$service->images(false); }
        catch (Throwable $exception) { $images=[]; $this->setFlash('danger','Die Bildverwaltung ist derzeit nicht verfügbar.'); }
        try { $globalAttachmentImages=$service->globalAttachmentImages(); }
        catch (Throwable $exception) { $globalAttachmentImages=[]; }
        $newsletterSettings=$service->settings();
        return $this->newsletterRender('newsletters/template-edit',['template'=>$template,'images'=>$images,'globalAttachmentImages'=>$globalAttachmentImages,'mailWidth'=>(int)$newsletterSettings['mail_width'],'columnGap'=>(int)$newsletterSettings['column_gap'],'twoColumnBackgroundColor'=>(string)$newsletterSettings['two_column_background_color'],'twoColumnRatios'=>(array)$newsletterSettings['two_column_ratio_options'],'twoColumnTextPaddingTop'=>(int)$newsletterSettings['two_column_text_padding_top'],'twoColumnTextPaddingBottom'=>(int)$newsletterSettings['two_column_text_padding_bottom'],'twoColumnTextPaddingOuter'=>(int)$newsletterSettings['two_column_text_padding_outer'],'isNew'=>true,'flash'=>$this->flash()]);
    }

    public function attachments(): string
    {
        $this->authorize();
        $service=$this->service();
        return $this->newsletterRender('newsletters/attachments',['attachments'=>$service->globalAttachments(null,true),'categories'=>$service->attachmentCategories(),'flash'=>$this->flash()]);
    }

    public function uploadAttachment(): never
    {
        $this->authorize(); \verify_csrf();
        try {
            $attachment=$this->service()->saveGlobalAttachment($_FILES['attachment'] ?? [],(string)($_POST['display_name'] ?? ''),(int)($_POST['category_id'] ?? 0),$this->userId());
            Audit::log('newsletter.global_attachment_created',$this->userId(),'newsletter_global_attachment',(string)$attachment['id'],['display_name'=>$attachment['display_name'],'category_id'=>(int)$attachment['category_id']]);
            $this->setFlash('success','Der zentrale Anhang „'.(string)$attachment['display_name'].'“ wurde gespeichert.');
        } catch (Throwable $exception) { $this->setFlash('danger',$exception->getMessage()); }
        $this->redirect('/system/newsletters/attachments');
    }

    public function archiveAttachment(): never
    {
        $this->authorize(); \verify_csrf();
        $id=max(0,(int)($_POST['id'] ?? 0));
        try {
            $attachment=$this->service()->archiveGlobalAttachment($id,$this->userId());
            Audit::log('newsletter.global_attachment_archived',$this->userId(),'newsletter_global_attachment',(string)$id,['display_name'=>$attachment['display_name']]);
            $this->setFlash('success','Der zentrale Anhang wurde für neue Kampagnen ausgeblendet. Bestehende Verknüpfungen bleiben erhalten.');
        } catch (Throwable $exception) { $this->setFlash('danger',$exception->getMessage()); }
        $this->redirect('/system/newsletters/attachments');
    }

    public function saveAttachmentCategory(): never
    {
        $this->authorize(); \verify_csrf();
        try {
            $category=$this->service()->saveAttachmentCategory($_POST,$this->userId());
            Audit::log('newsletter.attachment_category_saved',$this->userId(),'newsletter_attachment_category',(string)$category['id'],['name'=>$category['name'],'sort_order'=>(int)$category['sort_order']]);
            $this->setFlash('success','Die Anhangskategorie „'.(string)$category['name'].'“ wurde gespeichert.');
        } catch (Throwable $exception) { $this->setFlash('danger',$exception->getMessage()); }
        $this->redirect('/system/settings/newsletters#attachment-categories');
    }

    public function archiveAttachmentCategory(): never
    {
        $this->authorize(); \verify_csrf();
        $id=max(0,(int)($_POST['id'] ?? 0));
        try {
            $category=$this->service()->archiveAttachmentCategory($id,$this->userId());
            Audit::log('newsletter.attachment_category_archived',$this->userId(),'newsletter_attachment_category',(string)$id,['name'=>$category['name']]);
            $this->setFlash('success','Die Anhangskategorie wurde für neue Anhänge ausgeblendet. Bestehende Zuordnungen bleiben erhalten.');
        } catch (Throwable $exception) { $this->setFlash('danger',$exception->getMessage()); }
        $this->redirect('/system/settings/newsletters#attachment-categories');
    }

    public function restoreAttachmentCategory(): never
    {
        $this->authorize(); \verify_csrf();
        $id=max(0,(int)($_POST['id'] ?? 0));
        try {
            $category=$this->service()->restoreAttachmentCategory($id,$this->userId());
            Audit::log('newsletter.attachment_category_restored',$this->userId(),'newsletter_attachment_category',(string)$id,['name'=>$category['name']]);
            $this->setFlash('success','Die Anhangskategorie „'.(string)$category['name'].'“ ist wieder für neue Anhänge verfügbar.');
        } catch (Throwable $exception) { $this->setFlash('danger',$exception->getMessage()); }
        $this->redirect('/system/settings/newsletters#attachment-categories');
    }

    public function editCampaignTemplate(): string
    {
        $this->authorize();
        $service=$this->service();
        $id=max(0,(int)($_GET['id'] ?? $_POST['id'] ?? 0));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \verify_csrf();
            try {
                $template=$service->updateCampaignTemplate($id,$_POST,$this->userId());
                Audit::log('newsletter.campaign_template_updated',$this->userId(),'newsletter_campaign_template',(string)$id,['name'=>$template['name']]);
                $this->setFlash('success','Vorlage „'.(string)$template['name'].'“ wurde gespeichert.');
            } catch (Throwable $exception) { $this->setFlash('danger',$exception->getMessage()); }
            $this->redirect('/system/newsletters/templates/edit?id='.$id);
        }
        $template=$service->findCampaignTemplate($id);
        if (!$template) { throw new RuntimeException('Die Newsletter-Vorlage wurde nicht gefunden.'); }
        try { $images=$service->images(false); }
        catch (Throwable $exception) { $images=[]; $this->setFlash('danger','Die Bildverwaltung ist derzeit nicht verfügbar.'); }
        try { $globalAttachmentImages=$service->globalAttachmentImages(); }
        catch (Throwable $exception) { $globalAttachmentImages=[]; }
        $newsletterSettings=$service->settings();
        return $this->newsletterRender('newsletters/template-edit',['template'=>$template,'images'=>$images,'globalAttachmentImages'=>$globalAttachmentImages,'mailWidth'=>(int)$newsletterSettings['mail_width'],'columnGap'=>(int)$newsletterSettings['column_gap'],'twoColumnBackgroundColor'=>(string)$newsletterSettings['two_column_background_color'],'twoColumnRatios'=>(array)$newsletterSettings['two_column_ratio_options'],'twoColumnTextPaddingTop'=>(int)$newsletterSettings['two_column_text_padding_top'],'twoColumnTextPaddingBottom'=>(int)$newsletterSettings['two_column_text_padding_bottom'],'twoColumnTextPaddingOuter'=>(int)$newsletterSettings['two_column_text_padding_outer'],'flash'=>$this->flash()]);
    }

    public function saveCampaignTemplate(): never
    {
        $this->authorize(); \verify_csrf();
        $campaignId=max(0,(int)($_POST['campaign_id'] ?? 0));
        try {
            $template=$this->service()->saveCampaignAsTemplate($campaignId,(string)($_POST['name'] ?? ''),(string)($_POST['description'] ?? ''),(string)($_POST['category'] ?? 'general'),$this->userId());
            Audit::log('newsletter.campaign_template_created',$this->userId(),'newsletter_campaign_template',(string)$template['id'],['source_campaign_id'=>$campaignId,'name'=>$template['name']]);
            $this->setFlash('success','Vorlage „'.(string)$template['name'].'“ wurde erstellt.');
        } catch (Throwable $exception) { $this->setFlash('danger',$exception->getMessage()); }
        $this->redirect('/system/newsletters/campaigns/edit?id='.$campaignId.'#kampagnenvorlage');
    }

    public function deleteCampaignTemplate(): never
    {
        $this->authorize(); \verify_csrf();
        $id=max(0,(int)($_POST['id'] ?? 0));
        try {
            $template=$this->service()->deleteCampaignTemplate($id);
            Audit::log('newsletter.campaign_template_deleted',$this->userId(),'newsletter_campaign_template',(string)$id,['name'=>$template['name']]);
            $this->setFlash('success','Vorlage „'.(string)$template['name'].'“ wurde gelöscht.');
        } catch (Throwable $exception) { $this->setFlash('danger',$exception->getMessage()); }
        $this->redirect('/system/newsletters/templates');
    }

    public function createList(): string
    {
        $this->authorize();
        $service = $this->service();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \verify_csrf();
            try {
                $source = (string)($_POST['source_type'] ?? 'customers');
                $list = $source === 'excel'
                    ? $service->createExcelList($_FILES['workbook'] ?? [], (string)($_POST['name'] ?? ''), $this->userId())
                    : $service->createCustomerList($_POST, $this->userId());
                Audit::log('newsletter.list_created', $this->userId(), 'newsletter_recipient_list', (string)$list['id'], ['source_type'=>$source,'recipient_count'=>(int)$list['recipient_count']]);
                $this->setFlash('success', 'Empfängerliste mit '.number_format((int)$list['recipient_count'], 0, ',', '.').' eindeutigen Adressen erstellt.');
                $this->redirect('/system/newsletters/lists/show?id='.(int)$list['id']);
            } catch (Throwable $exception) {
                $this->setFlash('danger', $exception->getMessage());
                $this->redirect('/system/newsletters/lists/create');
            }
        }
        return $this->newsletterRender('newsletters/list-create', $service->filterOptions() + ['flash'=>$this->flash()]);
    }

    public function showList(): string
    {
        $this->authorize();
        $service=$this->service();
        try { $service->budgetEditorList($this->userId()); }
        catch (Throwable $exception) { error_log('Newsletter budget editor list unavailable: '.$exception->getMessage()); }
        $list = $service->findList((int)($_GET['id'] ?? 0), true);
        if (!$list) { throw new RuntimeException('Die Empfängerliste wurde nicht gefunden.'); }
        return $this->newsletterRender('newsletters/list-show', ['list'=>$list,'flash'=>$this->flash()]);
    }

    public function editList(): string
    {
        $this->authorize();
        $service=$this->service();
        $id=max(0,(int)($_GET['id'] ?? $_POST['id'] ?? 0));
        $list=$service->findList($id);
        if (!$list) { throw new RuntimeException('Die Empfängerliste wurde nicht gefunden.'); }
        if ((string)$list['source_type'] !== 'excel') { throw new RuntimeException('Nur importierte Excel-Listen können hier bearbeitet werden.'); }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \verify_csrf();
            try {
                $updated=$service->updateExcelList($id,(string)($_POST['name'] ?? ''),$_FILES['workbook'] ?? []);
                Audit::log('newsletter.list_updated',$this->userId(),'newsletter_recipient_list',(string)$id,['recipient_count'=>(int)$updated['recipient_count'],'source_filename'=>(string)($updated['source_filename'] ?? '')]);
                $this->setFlash('success','Excel-Empfängerliste gespeichert. Sie enthält '.number_format((int)$updated['recipient_count'],0,',','.').' eindeutige Adressen.');
                $this->redirect('/system/newsletters/lists/show?id='.$id);
            } catch (Throwable $exception) {
                $this->setFlash('danger',$exception->getMessage());
                $this->redirect('/system/newsletters/lists/edit?id='.$id);
            }
        }
        return $this->newsletterRender('newsletters/list-edit',['list'=>$list,'flash'=>$this->flash()]);
    }

    public function deleteList(): never
    {
        $this->authorize();
        \verify_csrf();
        $id=max(0,(int)($_POST['id'] ?? 0));
        try {
            $deleted=$this->service()->deleteExcelList($id);
            $archived=!empty($deleted['archived']);
            Audit::log($archived?'newsletter.list_archived':'newsletter.list_deleted',$this->userId(),'newsletter_recipient_list',(string)$id,['name'=>$deleted['name'],'campaigns'=>(int)$deleted['campaign_count']]);
            $message=$archived
                ? 'Die verwendete Excel-Empfängerliste „'.$deleted['name'].'“ wurde ausgeblendet. Bestehende Kampagnen und Empfänger bleiben vollständig erhalten.'
                : 'Die unbenutzte Excel-Empfängerliste „'.$deleted['name'].'“ wurde dauerhaft gelöscht.';
            $this->setFlash('success',$message);
        } catch (Throwable $exception) {
            $this->setFlash('danger',$exception->getMessage());
        }
        $this->redirect('/system/newsletters');
    }

    public function editCampaign(): string
    {
        $this->authorize();
        $service = $this->service();
        $id = max(0, (int)($_GET['id'] ?? $_POST['id'] ?? 0));
        $budgetList=null;
        if ($this->budgetMode) {
            $budgetList=$service->budgetEditorList($this->userId()) ?? throw new RuntimeException('Die Liste „Budget-Bearbeiter“ ist für diesen Mandanten nicht verfügbar.');
            unset($_GET['preset'],$_GET['lead_id'],$_GET['template_id'],$_GET['contact_id'],$_GET['customer_id']);
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { $this->budgetModeInput((int)$budgetList['id']); }
        } elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            // The dynamic list "Budget-Bearbeiter" becomes selectable for tenants with an enabled budget planning.
            try { $service->budgetEditorList($this->userId()); }
            catch (Throwable $exception) { error_log('Newsletter budget editor list unavailable: '.$exception->getMessage()); }
        }
        if($id<1 && $service->dispatchTypes()===['presentation'])$_GET['preset']='company_presentation';
        $leadIdRaw=trim((string)($_GET['lead_id'] ?? ''));
        $presetLeadId=preg_match('/^[1-9][0-9]*$/',$leadIdRaw)===1 ? (int)$leadIdRaw : 0;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET')==='GET' && $id<1 && (string)($_GET['preset'] ?? '')==='company_presentation' && $presetLeadId>0) {
            $linkedCampaign=$service->campaignForSystemLead($presetLeadId);
            if ($linkedCampaign) { $this->redirect('/system/newsletters/campaigns/edit?id='.(int)$linkedCampaign['id']); }
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \verify_csrf();
            try {
                $campaign = $service->saveCampaign($_POST, $this->userId());
                $service->saveAttachments((int)$campaign['id'], $_FILES['attachments'] ?? [], (array)($_POST['remove_attachment_ids'] ?? []), $this->userId());
                if (!empty($_POST['global_attachments_loaded'])) { $service->syncCampaignGlobalAttachments((int)$campaign['id'],(array)($_POST['global_attachment_ids'] ?? []),$this->userId()); }
                Audit::log('newsletter.campaign_saved', $this->userId(), 'newsletter_campaign', (string)$campaign['id']);
                $this->setFlash('success', 'Kampagnenentwurf gespeichert.');
                $this->redirect('/system/newsletters/campaigns/edit?id='.(int)$campaign['id']);
            } catch (Throwable $exception) {
                $this->setFlash('danger', $exception->getMessage());
                $this->redirect('/system/newsletters/campaigns/edit'.($id > 0 ? '?id='.$id : ''));
            }
        }
        $campaign = $id > 0 ? $service->findCampaign($id) : null;
        if ($id > 0 && !$campaign) { throw new RuntimeException('Die Kampagne wurde nicht gefunden.'); }
        $editorWarnings=[];
        if (!$campaign && (string)($_GET['preset'] ?? '')==='company_presentation' && $leadIdRaw!=='' && $presetLeadId<1) {
            $editorWarnings[]='Die Lead-ID ist ungültig. Für eine neue Unternehmensvorstellung bitte über „Neue Leadkampagne“ einen neuen Lead anlegen.';
        }
        $campaignPreset=[];
        if (!$campaign && (int)($_GET['template_id'] ?? 0)>0) {
            try { $campaignPreset=$service->campaignTemplatePreset((int)$_GET['template_id']); }
            catch (Throwable $exception) { $editorWarnings[]=$exception->getMessage(); }
        }
        if (!$campaign && (string)($_GET['preset'] ?? '')==='company_presentation' && ($presetLeadId>0 || (int)($_GET['contact_id'] ?? 0)>0 || (int)($_GET['customer_id'] ?? 0)>0)) {
            try {
                if ($presetLeadId>0) {
                    $preset=$service->leadContactPreset($presetLeadId);
                } elseif ((int)($_GET['customer_id'] ?? 0)>0) {
                    $preset=$service->companyPresentationRecipientPreset((int)$_GET['customer_id'],(int)($_GET['contact_id'] ?? 0));
                } else {
                    $preset=$service->customerContactPreset((int)$_GET['contact_id']);
                }
                $contact=(array)$preset['contact'];
                $campaignPreset=$service->companyPresentationTemplatePreset($contact, max(0,(int)($_GET['template_id'] ?? 0)));
                $campaignPreset['title']='Unternehmensvorstellung · '.(string)$contact['customer_name'];
                $campaignPreset['direct_recipients']=(string)$preset['recipient_line'];
                $campaignPreset['direct_recipient_context']=[(array)$preset['recipient_context']];
                $campaignPreset['recipient_mode']='system';
                $campaignPreset['tenant_id']=$service->requestContext()?->tenant;
                $campaignPreset['system_customer_id']=(int)($contact['customer_id'] ?? 0);
                $campaignPreset['system_customer_contact_id']=(int)($contact['id'] ?? 0);
                $campaignPreset['system_lead_id']=(int)($preset['lead']['lead_id'] ?? 0);
            } catch (Throwable $exception) { $editorWarnings[]=$exception->getMessage(); }
        }
        $senderOptions=[
            'senderUser'=>['id'=>$this->userId(),'name'=>'Angemeldeter Benutzer','email'=>'','phone'=>'','mobile'=>'','signature_text'=>''],
            'senderContacts'=>[],
            'weconnectSender'=>['name'=>'WeConnect','email'=>'','phone'=>'','signature'=>''],
        ];
        try { $senderOptions=$service->senderOptions($this->userId(),$campaign??$campaignPreset); }
        catch (Throwable $exception) {
            error_log('Newsletter campaign editor sender options failed: '.$exception->getMessage());
            $editorWarnings[]='Die Absenderauswahl ist derzeit nur eingeschränkt verfügbar.';
        }
        try { $lists=$service->lists(((int)($campaign['list_id'] ?? 0)) ?: null); }
        catch (Throwable $exception) {
            error_log('Newsletter campaign editor recipient lists failed: '.$exception->getMessage());
            $lists=[]; $editorWarnings[]='Die Empfängerlisten konnten nicht geladen werden.';
        }
        try { $images=$service->images(false); }
        catch (Throwable $exception) {
            error_log('Newsletter campaign editor images failed: '.$exception->getMessage());
            $images=[]; $editorWarnings[]='Die Bildverwaltung ist noch nicht verfügbar.';
        }
        $globalAttachmentsAvailable=false;
        try { $globalAttachments=$service->globalAttachments($campaign ? (int)$campaign['id'] : null); $globalAttachmentsAvailable=true; }
        catch (Throwable $exception) {
            error_log('Newsletter campaign editor global attachments failed: '.$exception->getMessage());
            $globalAttachments=[]; $editorWarnings[]='Die zentrale Anhangsbibliothek ist noch nicht verfügbar.';
        }
        try { $previewHtml=$campaign ? $service->previewHtml($campaign) : ''; }
        catch (Throwable $exception) {
            error_log('Newsletter campaign editor preview failed: '.$exception->getMessage());
            $previewHtml=''; $editorWarnings[]='Die Vorschau konnte nicht vorbereitet werden.';
        }
        try { $campaignProgress=$campaign ? $service->progress((int)$campaign['id']) : null; }
        catch (Throwable $exception) {
            error_log('Newsletter campaign progress failed: '.$exception->getMessage());
            $campaignProgress=null; $editorWarnings[]='Der Queue-Fortschritt konnte nicht geladen werden.';
        }
        $campaignTemplates=[];
        $campaignTemplateFilter=null;
        if ($campaign && (string)($campaign['status'] ?? '') === 'draft') {
            try {
                $campaignTemplateFilter=$service->campaignTemplateFilterForCampaign($campaign);
                $campaignTemplates=$service->campaignTemplates($campaignTemplateFilter);
            } catch (Throwable $exception) {
                error_log('Newsletter campaign templates load failed: '.$exception->getMessage());
                $editorWarnings[]='Die Vorlagenauswahl ist derzeit nicht verfügbar.';
            }
        }
        $deliveryFeedback=['rows'=>[],'total'=>0,'documented'=>0,'search'=>''];
        if ($campaign && (string)$campaign['status'] !== 'draft') {
            try { $deliveryFeedback=$service->campaignDeliveries((int)$campaign['id'],(string)($_GET['feedback_q'] ?? '')); }
            catch (Throwable $exception) {
                error_log('Newsletter campaign feedback failed: '.$exception->getMessage());
                $editorWarnings[]=$exception->getMessage();
            }
        }
        $newsletterSettings=$service->settings();
        $budgetModeData=[];
        if ($this->budgetMode) {
            $lists=array_values(array_filter($lists,static fn(array $list):bool=>(int)$list['id']===(int)$budgetList['id']));
            $campaignTemplates=[]; $campaignTemplateFilter=null; $globalAttachments=[]; $globalAttachmentsAvailable=false;
            $budgetModeData=['budgetMode'=>true,'budgetListId'=>(int)$budgetList['id'],'dispatchTypes'=>['info_mail'],'presentationOnly'=>false];
        }
        return $this->newsletterRender('newsletters/campaign-edit', $budgetModeData + $senderOptions + [
            'campaign'=>$campaign,
            'lists'=>$lists,
            'images'=>$images,
            'globalAttachments'=>$globalAttachments,
            'globalAttachmentsAvailable'=>$globalAttachmentsAvailable,
            'previewHtml'=>$previewHtml,
            'campaignProgress'=>$campaignProgress,
            'campaignTemplates'=>$campaignTemplates,
            'campaignTemplateFilter'=>$campaignTemplateFilter,
            'mailWidth'=>(int)$newsletterSettings['mail_width'],
            'columnGap'=>(int)$newsletterSettings['column_gap'],
            'twoColumnBackgroundColor'=>(string)$newsletterSettings['two_column_background_color'],
            'twoColumnRatios'=>(array)$newsletterSettings['two_column_ratio_options'],
            'twoColumnTextPaddingTop'=>(int)$newsletterSettings['two_column_text_padding_top'],
            'twoColumnTextPaddingBottom'=>(int)$newsletterSettings['two_column_text_padding_bottom'],
            'twoColumnTextPaddingOuter'=>(int)$newsletterSettings['two_column_text_padding_outer'],
            'deliveryFeedback'=>$deliveryFeedback,
            'feedbackOptions'=>$service->feedbackOptions(),
            'canCreateCustomer'=>!$this->budgetMode && Auth::can('customers.edit'),
            'canSelectSystemRecipient'=>!$this->budgetMode && Auth::can('customers.view'),
            'editorWarning'=>$editorWarnings ? implode(' ',array_unique($editorWarnings)) : '',
            'campaignPreset'=>$campaignPreset,
            'preset'=>(string)($_GET['preset'] ?? ''),
            'flash'=>$this->flash(),
        ]);
    }

    public function applyCampaignTemplate(): never
    {
        $this->authorize();
        \verify_csrf();
        $campaignId=max(0,(int)($_POST['campaign_id'] ?? 0));
        $templateId=max(0,(int)($_POST['template_id'] ?? 0));
        try {
            if ($templateId < 1) { throw new RuntimeException('Bitte eine Vorlage auswählen.'); }
            $result=$this->service()->applyCampaignTemplate($campaignId,$templateId,$this->userId());
            Audit::log('newsletter.campaign_template_applied',$this->userId(),'newsletter_campaign',(string)$campaignId,['template_id'=>$templateId,'template_name'=>(string)$result['template']['name']]);
            $this->setFlash('success','Vorlage „'.(string)$result['template']['name'].'“ wurde in den Kampagnenentwurf übernommen.');
        } catch (Throwable $exception) {
            $this->setFlash('danger',$exception->getMessage());
        }
        $this->redirect('/system/newsletters/campaigns/edit?id='.$campaignId);
    }

    public function systemRecipientPreset(): never
    {
        $this->authorize();
        Auth::requirePermission('customers.view');
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        try {
            $contactId=max(0,(int)($_GET['contact_id'] ?? 0));
            if ($contactId < 1) { throw new RuntimeException('Bitte einen Systemkontakt auswählen.'); }
            $preset=$this->service()->customerContactPreset($contactId);
            $contact=(array)$preset['contact'];
            $contactStatus=mb_strtolower(trim((string)($contact['status'] ?? '')), 'UTF-8');
            if ($contactStatus !== '' && $contactStatus !== 'active') { throw new RuntimeException('Der gewählte Systemkontakt ist nicht aktiv.'); }
            echo json_encode([
                'ok'=>true,
                'customer_id'=>(int)($contact['customer_id'] ?? 0),
                'contact_id'=>$contactId,
                'recipient_line'=>(string)$preset['recipient_line'],
                'recipient_context'=>(array)$preset['recipient_context'],
            ],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        } catch (Throwable $exception) {
            http_response_code(422);
            echo json_encode(['ok'=>false,'error'=>$exception->getMessage()],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function prepareLeadIntroduction(): never
    {
        Auth::requirePermission('customers.view');
        $this->prepareCustomerPresentation(true);
    }

    public function prepareCustomerPresentation(bool $fromLeadIntroduction = false): never
    {
        $this->authorize();
        Auth::requirePermission('customers.edit');
        \verify_csrf();
        $customerId=max(0,(int)($_POST['customer_id'] ?? 0));
        $contactId=max(0,(int)($_POST['customer_contact_id'] ?? 0));
        $templateId=max(0,(int)($_POST['template_id'] ?? 0));
        try {
            if ($fromLeadIntroduction) {
                $context = \App\Tenancy\LeadTenantMode::enabled()
                    ? \App\Tenancy\LeadRequestContext::context(Database::pdo())
                    : \App\Tenancy\TenantCustomerRelation::context(Database::pdo());
                if ($context !== null && !(new \App\Tenancy\TenantLeadLookupScope(Database::pdo()))->customerAllowed($context['tenant'], $customerId)) {
                    throw new RuntimeException('Das Unternehmen ist im aktuellen Arbeitsmandanten nicht verfügbar.');
                }
            }
            if ($templateId < 1) { throw new RuntimeException('Bitte eine Vorstellungsvorlage auswählen.'); }
            $this->service()->companyPresentationTemplatePreset([], $templateId);
            $recipient=$this->service()->companyPresentationRecipientPreset($customerId,$contactId);
            Audit::log('newsletter.company_presentation_prepared',$this->userId(),'customer',(string)$customerId,[
                'customer_id'=>$customerId,
                'customer_contact_id'=>$contactId,
                'template_id'=>$templateId,
                'recipient_email'=>$recipient['recipient_context']['email'],
            ]);
            $this->setFlash('success','Die Firmenvorstellung ist vorbereitet. Der Mail-Lead wird erst bei Übergabe an die Versandqueue angelegt.');
            $this->redirect('/system/newsletters/campaigns/edit?preset=company_presentation&customer_id='.$customerId.'&contact_id='.$contactId.'&template_id='.$templateId);
        } catch (Throwable $exception) {
            if ($fromLeadIntroduction) {
                $_SESSION['lead_introduction_flash'] = ['type'=>'danger','message'=>$exception->getMessage()];
                $this->redirect('/system/leads/introduction');
            }
            $_SESSION['customer_presentation_flash']=['type'=>'danger','message'=>$exception->getMessage()];
            $this->redirect($customerId>0 ? '/system/customers/show?id='.$customerId.'#customer-tab-leads' : '/system/customers');
        }
    }

    public function previewCampaign(): never
    {
        $this->authorize();
        $campaign = $this->service()->findCampaign((int)($_GET['id'] ?? 0));
        if (!$campaign) { throw new RuntimeException('Die Kampagne wurde nicht gefunden.'); }
        header('Content-Type: text/html; charset=utf-8');
        header('X-Frame-Options: SAMEORIGIN');
        echo $this->service()->previewHtml($campaign);
        exit;
    }

    public function campaignProgress(): never
    {
        $this->authorize();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        try {
            $id=max(0,(int)($_GET['id'] ?? 0));
            if ($id < 1 || !$this->service()->findCampaign($id)) { throw new RuntimeException('Die Kampagne wurde nicht gefunden.'); }
            echo json_encode(['ok'=>true,'progress'=>$this->service()->progress($id),'checked_at'=>date(DATE_ATOM)],JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $exception) {
            http_response_code(422);
            echo json_encode(['ok'=>false,'error'=>$exception->getMessage()],JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function saveCampaignFeedback(): never
    {
        $this->authorize(); \verify_csrf();
        $campaignId=max(0,(int)($_POST['campaign_id'] ?? 0));
        $deliveryId=max(0,(int)($_POST['delivery_id'] ?? 0));
        try {
            $delivery=$this->service()->saveDeliveryFeedback($campaignId,$deliveryId,(string)($_POST['feedback_status'] ?? ''),(string)($_POST['feedback_note'] ?? ''),$this->userId());
            Audit::log('newsletter.delivery_feedback_saved',$this->userId(),'newsletter_delivery',(string)$deliveryId,['campaign_id'=>$campaignId,'feedback_status'=>$delivery['feedback_status'] ?? null]);
            $this->setFlash('success','Rückmeldung zu '.(string)$delivery['email'].' gespeichert.');
        } catch (Throwable $exception) { $this->setFlash('danger',$exception->getMessage()); }
        $search=mb_substr(trim((string)($_POST['feedback_q'] ?? '')),0,190);
        $this->redirect('/system/newsletters/campaigns/edit?id='.$campaignId.($search !== '' ? '&feedback_q='.rawurlencode($search) : '').'#kampagnen-rueckmeldungen');
    }

    public function prepareCustomerFromFeedback(): never
    {
        $this->authorize(); Auth::requirePermission('customers.edit'); \verify_csrf();
        $campaignId=max(0,(int)($_POST['campaign_id'] ?? 0));
        $deliveryId=max(0,(int)($_POST['delivery_id'] ?? 0));
        try {
            $prefill=$this->service()->customerPrefillForDelivery($campaignId,$deliveryId,$this->userId());
            if ((int)($prefill['customer_id'] ?? 0)>0) {
                $this->setFlash('success','Das Unternehmen ist bereits als Kundendatensatz vorhanden.');
                $this->redirect('/system/customers/show?id='.(int)$prefill['customer_id']);
            }
            $_SESSION['customer_form_recovery']=['customer_id'=>0,'customer'=>(array)$prefill['customer']];
            $_SESSION['customer_form_newsletter_delivery_id']=$deliveryId;
            Audit::log('newsletter.delivery_customer_prepare',$this->userId(),'newsletter_delivery',(string)$deliveryId,['campaign_id'=>$campaignId]);
            $this->redirect('/system/customers/create?newsletter_delivery_id='.$deliveryId);
        } catch (Throwable $exception) {
            $this->setFlash('danger',$exception->getMessage());
            $this->redirect('/system/newsletters/campaigns/edit?id='.$campaignId.'#kampagnen-rueckmeldungen');
        }
    }

    public function testCampaign(): never
    {
        $this->authorize(); \verify_csrf();
        $id = (int)($_POST['id'] ?? 0);
        try {
            $this->service()->testCampaign($id, (string)($_POST['email'] ?? ''));
            Audit::log('newsletter.test_sent', $this->userId(), 'newsletter_campaign', (string)$id);
            $this->setFlash('success', 'Testmail wurde versendet.');
        } catch (Throwable $exception) { $this->setFlash('danger', $exception->getMessage()); }
        $this->redirect('/system/newsletters/campaigns/edit?id='.$id);
    }

    public function deleteCampaign(): never
    {
        $this->authorize(); \verify_csrf();
        $id=max(0,(int)($_POST['id'] ?? 0));
        try {
            $campaign=$this->service()->deleteDraftCampaign($id,$this->userId());
            Audit::log('newsletter.campaign_deleted',$this->userId(),'newsletter_campaign',(string)$id,['title'=>(string)$campaign['title'],'status'=>(string)$campaign['status']]);
            $this->setFlash('success','Die Kampagne „'.(string)$campaign['title'].'“ wurde gelöscht.');
            $this->redirect('/system/newsletters');
        } catch (Throwable $exception) { $this->setFlash('danger',$exception->getMessage()); }
        $this->redirect('/system/newsletters/campaigns/edit?id='.$id);
    }

    public function duplicateCancelledCampaign(): never
    {
        $this->authorize(); \verify_csrf();
        $id=(int)($_POST['id'] ?? 0);
        try {
            $draft=$this->service()->duplicateCancelledCampaign($id,$this->userId());
            $reopened=!empty($draft['_reopened_cancelled_campaign']);
            Audit::log($reopened ? 'newsletter.campaign_reopened_as_draft' : 'newsletter.campaign_duplicated',$this->userId(),'newsletter_campaign',(string)$draft['id'],['source_campaign_id'=>$id]);
            $this->setFlash('success',$reopened
                ? 'Die abgebrochene Lead-Kampagne wurde wieder auf Entwurf gestellt und kann bearbeitet werden.'
                : 'Die abgebrochene Kampagne wurde als neuer, bearbeitbarer Entwurf übernommen. Die Versandhistorie bleibt unverändert erhalten.');
            $this->redirect('/system/newsletters/campaigns/edit?id='.(int)$draft['id']);
        } catch (Throwable $exception) { $this->setFlash('danger',$exception->getMessage()); }
        $this->redirect('/system/newsletters/campaigns/edit?id='.$id);
    }

    public function resendCampaignToSystemContact(): never
    {
        $this->authorize(); \verify_csrf();
        $id=max(0,(int)($_POST['id'] ?? 0));
        try {
            if (!Auth::can('customers.view')) { throw new RuntimeException('Für die Auswahl eines System-Kontakts fehlt die Berechtigung „Kunden anzeigen“.'); }
            $draft=$this->service()->duplicateCampaignForAnotherSystemContact($id,$this->userId());
            Audit::log('newsletter.campaign_duplicated_for_system_contact',$this->userId(),'newsletter_campaign',(string)$draft['id'],['source_campaign_id'=>$id]);
            $this->setFlash('success','Ein neuer Kampagnenentwurf wurde erstellt. Bitte jetzt den anderen System-Kontakt auswählen, den Entwurf speichern und den Versand erneut einplanen.');
            $this->redirect('/system/newsletters/campaigns/edit?id='.(int)$draft['id']);
        } catch (Throwable $exception) { $this->setFlash('danger',$exception->getMessage()); }
        $this->redirect('/system/newsletters/campaigns/edit?id='.$id);
    }

    public function queueCampaign(): never
    {
        $this->authorize(); \verify_csrf();
        $id = (int)($_POST['id'] ?? 0);
        try {
            $service=$this->service();
            $draft=$service->findCampaign($id) ?? throw new RuntimeException('Die Kampagne wurde nicht gefunden.');
            $createsLead=(int)($draft['system_lead_id'] ?? 0)<1 && $service->campaignTemplateFilterForCampaign($draft)==='presentation';
            if ($createsLead && !Auth::can('customers.edit')) { throw new RuntimeException('Für die Leadanlage bei Übergabe der Vorstellung fehlt die Berechtigung, Kunden zu bearbeiten.'); }
            if ($this->budgetMode) {
                // Recheck inside the queue transaction: active account, budget.manage, enabled budget planning, budget campaign.
                $service->withQueueGuard(static function(array $current) use ($service): void {
                    $access=\App\Services\BudgetAccess::current(Database::pdo()) ?? throw new RuntimeException('Sie haben keine Berechtigung für diesen Versand.');
                    $access->recheck('manage');
                    if (!$service->isBudgetEditorCampaign($current)) { throw new RuntimeException('Sie haben keine Berechtigung für diesen Versand.'); }
                });
            }
            $campaign = $service->queueCampaign($id,(string)($_POST['scheduled_at'] ?? ''));
            if ($createsLead && (int)($campaign['system_lead_id'] ?? 0)>0) {
                Audit::log('newsletter.company_presentation_lead_created',$this->userId(),'lead',(string)$campaign['system_lead_id'],['campaign_id'=>$id,'customer_id'=>(int)$campaign['system_customer_id']]);
            }
            $scheduledAt=trim((string)($campaign['scheduled_at'] ?? ''));
            Audit::log('newsletter.campaign_queued', $this->userId(), 'newsletter_campaign', (string)$id, ['recipient_count'=>(int)$campaign['recipient_count'],'scheduled_at'=>$scheduledAt ?: null]);
            $message=$scheduledAt !== '' && strtotime($scheduledAt)>time()
                ? 'Die Kampagne wurde für den '.date('d.m.Y \u\m H:i',strtotime($scheduledAt)).' Uhr eingeplant.'
                : 'Die Kampagne wurde zur sofortigen Verarbeitung in die Versandwarteschlange gestellt.';
            $this->setFlash('success', $message);
        } catch (Throwable $exception) { $this->setFlash('danger', $exception->getMessage()); }
        $this->redirect('/system/newsletters/campaigns/edit?id='.$id);
    }

    public function cancelCampaignQueue(): never
    {
        $this->authorize(); \verify_csrf();
        $id=(int)($_POST['id'] ?? 0);
        try {
            $result=$this->service()->cancelCampaignQueue($id,$this->userId());
            Audit::log('newsletter.campaign_cancelled',$this->userId(),'newsletter_campaign',(string)$id,['cancelled_deliveries'=>(int)$result['cancelled_deliveries']]);
            $this->setFlash('success','Die Versandqueue wurde abgebrochen. '.number_format((int)$result['cancelled_deliveries'],0,',','.').' offene Zustellungen wurden gestoppt; bereits versendete E-Mails bleiben protokolliert.');
        } catch (Throwable $exception) { $this->setFlash('danger',$exception->getMessage()); }
        $this->redirect('/system/newsletters');
    }

    public function processQueue(): never
    {
        $this->authorize(); \verify_csrf();
        header('Content-Type: application/json; charset=utf-8');
        try { echo json_encode(['ok'=>true,'queue'=>$this->service()->processQueue()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
        catch (Throwable $exception) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>$exception->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
        exit;
    }

    public function uploadImage(): never
    {
        $this->authorize(); \verify_csrf();
        header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
        try {
            $image = $this->service()->saveImage($_FILES['image'] ?? [],(string)($_POST['alt_text'] ?? ''),$this->userId());
            Audit::log('newsletter.image_uploaded',$this->userId(),'newsletter_image',(string)$image['id'],['mime_type'=>$image['mime_type'],'size_bytes'=>(int)$image['size_bytes']]);
            echo json_encode(['ok'=>true,'image'=>$image],JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $exception) {
            http_response_code(422); echo json_encode(['ok'=>false,'error'=>$exception->getMessage()],JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function importAttachmentImage(): never
    {
        $this->authorize(); \verify_csrf();
        header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
        $attachmentId=max(0,(int)($_POST['attachment_id'] ?? 0));
        try {
            $image=$this->service()->importGlobalAttachmentImage($attachmentId,$this->userId());
            Audit::log('newsletter.global_attachment_image_imported',$this->userId(),'newsletter_image',(string)$image['id'],['global_attachment_id'=>$attachmentId]);
            echo json_encode(['ok'=>true,'image'=>$image],JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $exception) {
            http_response_code(422); echo json_encode(['ok'=>false,'error'=>$exception->getMessage()],JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function archiveImage(): never
    {
        $this->authorize(); \verify_csrf();
        header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
        $id=max(0,(int)($_POST['id'] ?? 0));
        try {
            $this->service()->archiveImage($id);
            Audit::log('newsletter.image_archived',$this->userId(),'newsletter_image',(string)$id);
            echo json_encode(['ok'=>true],JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $exception) {
            http_response_code(422); echo json_encode(['ok'=>false,'error'=>$exception->getMessage()],JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function image(): never
    {
        $image=$this->service()->publicImage((string)($_GET['token'] ?? ''));
        if (!$image) { http_response_code(404); exit('Bild nicht gefunden'); }
        $path=(string)$image['absolute_path'];
        header('Content-Type: '.(string)$image['mime_type']);
        header('Content-Length: '.(string)filesize($path));
        header('Cache-Control: public, max-age=31536000, immutable');
        header('X-Content-Type-Options: nosniff');
        readfile($path); exit;
    }

    public function attachment(): never
    {
        $attachment=$this->service()->publicAttachment((string)($_GET['token'] ?? ''));
        if (!$attachment) { http_response_code(404); exit('Anhang nicht gefunden'); }
        $path=(string)$attachment['absolute_path'];
        $name=preg_replace('/[\x00-\x1F\x7F"\\\\]+/u','_',basename((string)$attachment['original_name'])) ?: 'Anhang';
        $ascii=preg_replace('/[^A-Za-z0-9._ -]+/','_',iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$name) ?: $name) ?: 'Anhang';
        header('Content-Type: '.((string)($attachment['mime_type'] ?? '') ?: 'application/octet-stream'));
        header('Content-Length: '.(string)filesize($path));
        header('Content-Disposition: attachment; filename="'.$ascii.'"; filename*=UTF-8\'\''.rawurlencode($name));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($path); exit;
    }

    public function attachmentImage(): never
    {
        $attachment=$this->service()->publicAttachment((string)($_GET['token'] ?? ''));
        if (!$attachment || !in_array((string)($attachment['mime_type'] ?? ''),['image/jpeg','image/png'],true)) { http_response_code(404); exit('Bildanhang nicht gefunden'); }
        $path=(string)$attachment['absolute_path'];
        header('Content-Type: '.(string)$attachment['mime_type']);
        header('Content-Length: '.(string)filesize($path));
        header('Content-Disposition: inline');
        header('Cache-Control: public, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        readfile($path); exit;
    }

    public function cron(): never
    {
        header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
        $expected = \App\Services\CronAccessService::key(\App\Core\Database::pdo()); $provided = \App\Services\CronAccessService::provided($_GET, $_SERVER);
        if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
            http_response_code($expected === '' ? 503 : 403);
            echo json_encode(['ok'=>false,'error'=>$expected === '' ? 'cron_key_not_configured' : 'forbidden']); exit;
        }
        try {
            $queue = $this->service()->processCronQueue();
            \App\Services\CronStatusService::record(\App\Core\Database::pdo(), 'newsletter_queue', ['status'=>'ok'] + $queue);
            echo json_encode(['ok'=>true,'queue'=>$queue,'time'=>date('c')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $exception) {
            \App\Core\ServerErrorMonitor::capture($exception);http_response_code(500); \App\Services\CronStatusService::record(\App\Core\Database::pdo(), 'newsletter_queue', ['status'=>'error','error'=>mb_substr($exception->getMessage(),0,500)]);
            echo json_encode(['ok'=>false,'error'=>'queue_failed'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function settings(): string
    {
        $this->authorize();
        $service = $this->service();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \verify_csrf();
            $settings = $service->saveSettings($_POST);
            Audit::log('newsletter.settings_saved', $this->userId(), 'newsletter_settings', 'delivery', $settings);
            $this->setFlash('success', 'Newsletter-Einstellungen wurden gespeichert.');
            $this->redirect('/system/settings/newsletters');
        }
        try { $attachmentCategories=$service->attachmentCategories(true); }
        catch (Throwable $exception) { $attachmentCategories=[]; }
        return $this->newsletterRender('newsletters/settings', ['settings'=>$service->settings(),'queue'=>$service->queueOverview(),'attachmentCategories'=>$attachmentCategories,'cronKeyConfigured'=>\App\Services\CronAccessService::key(\App\Core\Database::pdo()) !== '','flash'=>$this->flash()]);
    }

    public function unsubscribe(): string
    {
        $success = $this->service()->unsubscribe((string)($_GET['token'] ?? ''), max(0, (int)($_GET['campaign'] ?? 0)));
        return $this->render('newsletters/unsubscribe', ['success'=>$success]);
    }

    protected function redirect(string $url,int $status=302):never
    {
        // Budget-Modus: only the campaign editor is reachable; overview targets lead back to the budget planning.
        if($this->budgetMode && str_starts_with($url,'/system/') && !str_starts_with($url,'/system/newsletters/campaigns/edit'))$url='/system/controlling/budget';
        if(preg_match('~^/system/(?:newsletters|leads|settings/newsletters)(?:[/?#]|$)~',$url))$url=\App\Services\LeadNewsletterNavigation::url($url,$this->service()->requestContext());
        if(($_SERVER['HTTP_X_NEWSLETTER_FORM']??'')==='1'){
            header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
            $flash=$_SESSION['newsletter_flash']??null;
            if(($flash['type']??'')==='danger'){http_response_code(422);echo json_encode(['error'=>$flash['message']],JSON_THROW_ON_ERROR);}
            else echo json_encode(['redirect'=>\App\Http\SystemUrl::canonical($url)],JSON_THROW_ON_ERROR);
            exit;
        }
        parent::redirect($url,$status);
    }

    /** Budget-Modus (Nutzerauftrag 18.11.2026): budget.manage ohne newsletters.manage, nur Info-Mails an „Budget-Bearbeiter“. */
    private bool $budgetMode=false;
    private const BUDGET_MODE_PATHS=['/system/newsletters/campaigns/edit','/system/newsletters/campaigns/preview','/system/newsletters/campaigns/progress','/system/newsletters/campaigns/test','/system/newsletters/campaigns/queue','/system/newsletters/campaigns/cancel','/system/newsletters/campaigns/delete','/system/newsletters/images/upload'];

    private function authorize(): void
    {
        \require_login();
        if(!Auth::can('newsletters.manage')){ $this->authorizeBudgetMode(); return; }
        Auth::requirePermission('newsletters.manage');
        $scope=$this->service()->tenantScope();
        if($scope){
            if($scope->types()===[])throw new \DomainException('Dieser Bereich ist nicht verfügbar.');
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \verify_csrf();
                try{$scope->verifyForm($_POST);}catch(\DomainException $e){
                    if(($_SERVER['HTTP_X_NEWSLETTER_FORM']??'')!=='1')throw $e;
                    http_response_code(409);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');echo json_encode(['error'=>$e->getMessage()],JSON_THROW_ON_ERROR);exit;
                }
            }
            $path=(string)parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
            if(str_starts_with($path,'/system/newsletters/lists/')&&!$scope->general())throw new \DomainException('Dieser Bereich ist nicht verfügbar.');
        }
    }
    /**
     * Live check per request: budget.manage in the current budget tenant, unbound (legacy) newsletter module,
     * allowed path, and every referenced campaign must be an info mail to the tenant's list "Budget-Bearbeiter".
     */
    private function authorizeBudgetMode(): void
    {
        $deny=static function(string $message='Zugriff verweigert.'):never{http_response_code(403);exit($message);};
        $path=(string)preg_replace('~^/admin(?=/|$)~','/system',(string)parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH));
        $path=rtrim($path,'/');
        if(!in_array($path,self::BUDGET_MODE_PATHS,true))$deny();
        $access=\App\Services\BudgetAccess::current(Database::pdo());
        if($access===null || !$access->canManage())$deny();
        $service=$this->service();
        try{$scope=$service->tenantScope();}catch(\DomainException){$deny('Der Mailversand an die Budget-Bearbeiter ist für diesen Mandanten im Newsletter-System noch nicht freigegeben.');}
        if($scope!==null)$deny('Der Mailversand an die Budget-Bearbeiter ist für diesen Mandanten im Newsletter-System noch nicht freigegeben.');
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST')\verify_csrf();
        $this->budgetMode=true;
        $id=max(0,(int)($_POST['id'] ?? $_GET['id'] ?? 0));
        if($id>0){
            $campaign=$service->findCampaign($id);
            if(!$campaign || !$service->isBudgetEditorCampaign($campaign))$deny();
        }elseif(!in_array($path,['/system/newsletters/campaigns/edit','/system/newsletters/images/upload'],true)){
            $deny();
        }
    }

    /** Budget-Modus: the editor form may only save an info mail to the list "Budget-Bearbeiter". */
    private function budgetModeInput(int $listId): void
    {
        $_POST['design_style']='info_mail';
        $_POST['recipient_mode']='list';
        $_POST['list_id']=(string)$listId;
        foreach(['preset','presentation_template_id','source_template_id','system_customer_id','system_customer_contact_id','system_lead_id','direct_recipients','direct_recipient_context_json','global_attachments_loaded','global_attachment_ids'] as $key)unset($_POST[$key]);
    }

    private function newsletterRender(string $view,array $data):string
    {
        return $this->render($view,$data+\App\Views\NewsletterViewState::data($this->service()));
    }
    private function service(): NewsletterService { return NewsletterService::forRequest(Database::pdo()); }
    private function userId(): int { return (int)($_SESSION['user_id'] ?? 0); }
    private function setFlash(string $type, string $message): void { $_SESSION['newsletter_flash']=['type'=>$type,'message'=>$message]; }
    private function flash(): ?array { $flash=$_SESSION['newsletter_flash'] ?? null; unset($_SESSION['newsletter_flash']); return is_array($flash) ? $flash : null; }
}
