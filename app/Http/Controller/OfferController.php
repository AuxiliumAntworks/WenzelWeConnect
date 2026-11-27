<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\OfferContactAssignmentService;
use App\Services\OfferCooperationPageService;
use App\Services\OfferApprovalPageService;
use App\Services\OfferBlockActionService;
use App\Services\OfferDocumentService;
use App\Services\OfferDiagnosticService;
use App\Services\OfferEditGuard;
use App\Services\OfferFormDataService;
use App\Services\OfferFormSaveService;
use App\Services\OfferCompanyService;
use App\Services\OfferFormValidationException;
use App\Services\OfferMailPrefillService;
use App\Services\OfferLookupService;
use App\Services\OfferListContactService;
use App\Services\OfferSalesAssignmentService;
use App\Services\OfferLifecycleActionService;
use App\Services\OfferLogisticsReuseService;
use App\Services\LoadSecuringService;
use App\Services\OfferMailPageService;
use App\Services\OfferOperationalDataService;
use App\Services\OfferPdfService;
use App\Services\OfferPriceRequestService;
use App\Services\OfferPublicPortalService;
use App\Services\OfferPdfDownloadService;
use App\Services\OfferSourceMailService;
use App\Services\OfferShowDataService;
use App\Services\OfferShowMaintenanceService;
use App\Services\OfferTrashService;
use App\Services\OfferVisibilitySchemaService;
use App\Views\OfferTrashRenderer;
use Throwable;

final class OfferController extends AbstractController
{
    public function assignDefaultSalesContacts(): void
    {
        \require_login(); Auth::requirePermission('offers.edit');
        if (!\App\Services\SalesAssignmentPolicy::canManage()) { http_response_code(403); exit('Nicht berechtigt.'); }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { $this->redirect('/system/offers'); }
        \csrf_check();
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        // Paket C-II-d, D8 (12.11.2026): the previous path only assigns offers of the legacy owner, never of other tenants.
        $tenant = \App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'tenant_id')
            && (\App\Core\DatabaseSchema::tableExists($pdo, 'tenant_operation_primary') || \App\Core\DatabaseSchema::tableExists($pdo, 'app_tenants'))
            ? \App\Tenancy\TenantLegacyOwner::id($pdo) : null;
        $result = (new OfferSalesAssignmentService())->assignCustomerDefaultsToOffersWithoutSales($pdo, $tenant);
        Audit::log('offer.sales_defaults.assigned', \current_user_id(), 'offer', 'bulk', $result + ($tenant !== null ? ['tenant_id'=>$tenant] : []));
        $this->redirect('/system/offers?'.http_build_query([
            'sales_defaults_assigned'=>$result['assigned'],
            'sales_defaults_missing'=>$result['missing'],
            'sales_defaults_without_default'=>$result['without_default'],
        ]));
    }

    public function show(): void
    {
        $this->offerShow();
    }

    private function offerShow(): void
    {
        require_login(); Auth::requirePermission('offers.view'); \App\Http\OfferModuleAccess::requireReady(); $pdo=Database::pdo(); \App\Services\OfferApprovalSchemaService::ensure($pdo); OfferVisibilitySchemaService::ensure($pdo); $id=(int)($_GET['id'] ?? 0);
        $debugShow = isset($_GET['debug']);
        $dataService=new OfferShowDataService();try{$o=$dataService->offer($pdo,$id);}catch(Throwable $e){http_response_code(str_contains($e->getMessage(),'nicht gefunden')?404:500);echo $this->render('offers/show-error',['message'=>$e->getMessage()]);return;}
        \App\Services\OfferEditSchemaService::ensure($pdo);\App\Http\OfferEditAccess::handleUnlock($pdo,(int)$o['id']);
        // v511: Nach Runtime-Schema-Ensure/Entsperrung muss das Angebot neu geladen werden.
        // Sonst fehlen `sent_edit_unlocked_at`/`sent_edit_unlocked_by` im bereits vorher geholten Array
        // und die Versandbuttons bleiben trotz Entsperrung gesperrt.
        try{$o=$dataService->offer($pdo,$id);}catch(Throwable){}
        $offerPreviousVersionsError = false;
        try {
            $offerPreviousVersions = (new \App\Services\OfferPreviousVersionsService())->forOffer($pdo, $o);
        } catch (Throwable $e) {
            $offerPreviousVersions = [];
            $offerPreviousVersionsError = true;
            error_log('Offer previous versions: '.$e->getMessage());
        }
        $offerBlocksLocked = \App\Services\OfferEditLockService::isLocked($o);
        $offerEditLockReason = \App\Services\OfferEditLockService::reason($o);
        try{$maintenance=(new OfferShowMaintenanceService())->run($pdo,$o,$offerBlocksLocked);}catch(Throwable $e){$maintenance=['automaticIntroTemplateApplied'=>0,'automaticIntroTemplateTitle'=>'','errors'=>['Wartungsaktionen: '.$e->getMessage()]];}
        $automaticIntroTemplateApplied=(int)($maintenance['automaticIntroTemplateApplied']??0);$automaticIntroTemplateTitle=(string)($maintenance['automaticIntroTemplateTitle']??'');
        try{$offerStatusOptions=\App\Services\OfferStatusService::options($pdo);}catch(Throwable $e){$offerStatusOptions=[];$maintenance['errors'][]='Angebotsstatus: '.$e->getMessage();}
        try{$offerPdfArchiveCount=\App\Services\OfferPdfArchiveService::count($pdo,(int)$o['id']);}catch(Throwable $e){$offerPdfArchiveCount=0;$maintenance['errors'][]='PDF-Archiv: '.$e->getMessage();}
        try{$offerPublicPdfAccessCount=\App\Services\OfferPublicDownloadService::count($pdo,(int)$o['id']);}catch(Throwable $e){$offerPublicPdfAccessCount=0;$maintenance['errors'][]='PDF-Zugriffe: '.$e->getMessage();}
        // v1226: Harte Direktabsicherung im Offer-Show-Kontext.
        // Die Apache-Warnungen aus dem Serverlog passen zu einem alten Codepfad mit direktem Zugriff
        // auf email/phone und nicht initialisiertem sentEditOverride. Deshalb werden Override, Suffix
        // und Hidden-Input hier einmalig als sichere String-/Bool-Werte aufgebaut und später nur noch
        // diese fertigen Werte verwendet.
        $sentEditOverride = false;
        try {
            $sentEditOverride = \App\Http\OfferEditAccess::confirmed($_GET, $_POST);
        } catch (Throwable $e) {
            $sentEditOverride = false;
        }
        $sentEditQuerySuffix = $sentEditOverride ? '&confirm_sent_block_edit=1' : '';
        $sentEditOverrideInput = $sentEditOverride ? '<input type="hidden" name="confirm_sent_block_edit" value="1">' : '';


        try{$sections=$dataService->sections($pdo,$id);}catch(Throwable $e){$sections=['items'=>[],'blockInstances'=>[],'availableBlocks'=>[],'freightLines'=>[],'check'=>['required'=>[],'warnings'=>[],'ready'=>false,'missing_count'=>0],'sectionErrors'=>['Angebotsbereiche: '.$e->getMessage()]];}
        $items=$sections['items'];$blockInstances=$sections['blockInstances'];$availableBlocks=$sections['availableBlocks'];$freightLines=$sections['freightLines'];$check=$sections['check'];$sectionErrors=array_merge((array)($maintenance['errors']??[]),(array)($sections['sectionErrors']??[]));
        try{$customerPriceListUsage=\App\Services\CustomerPriceListService::usageForOffer($pdo,$id);}catch(Throwable){$customerPriceListUsage=[];}

        $cooperationAgreementRow = \App\Services\CooperationAgreementService::latestForOffer($pdo, (int)$o['id']);
        $cooperationAgreementId = (int)($cooperationAgreementRow['id'] ?? 0);
        $cooperationAgreementNumber = (string)($cooperationAgreementRow['agreement_number'] ?? '');
        $processorContact = \App\Services\OfferContactAssignmentService::contactByRole((int)$o['id'], 'processor');
        $salesContact = \App\Services\OfferContactAssignmentService::contactByRole((int)$o['id'], 'sales');
        $dispatcherContacts = \App\Services\OfferContactAssignmentService::contactsByRole((int)$o['id'], 'dispatcher');
        if (!$dispatcherContacts) {
            $spotDispatcherRecipients = \App\Services\OfferSpotDispatcherService::recipients($pdo, (int)$o['id']);
            foreach ($spotDispatcherRecipients as $spotDispatcherRecipient) {
                if (is_array($spotDispatcherRecipient)) {
                    $dispatcherContacts[] = $spotDispatcherRecipient + ['role_title'=>'Disposition', 'assignment_show_on_pdf'=>1];
                }
            }
        }

        $blocksReady = \App\Services\OfferBlockReadinessService::blocks($pdo);
        $blockEditorReady = \App\Services\OfferBlockReadinessService::editor($pdo);
        $blockTemplatesReady = \App\Services\OfferBlockReadinessService::templates($pdo);

        $comments = $dataService->comments($pdo, (int)$o['id']);
        $offerCommentCount = $comments['count'];
        $offerCommentsHtml = \App\Views\OfferCommentRenderer::render((int)$o['id'], $comments['notes'], $comments['leads'], csrf_field());

        $offerRejectionReasons = \App\Services\OfferRejectionService::options($pdo, true);
        $statusSelection = \App\Services\OfferStatusService::selection($offerStatusOptions, (string)($o['status'] ?? 'draft'));
        $offerStatusOptions = $statusSelection['options'];
        $currentStatusKey = $statusSelection['key'];
        $currentStatusLabel = $statusSelection['label'];
        $offerBlockLockWarningHtml = $offerBlocksLocked ? \App\Views\OfferEditLockRenderer::warning((int)$o['id'], \App\Services\OfferEditLockService::warningOffer($pdo, (int)$o['id']), (string)($_SERVER['REQUEST_URI'] ?? '')) : '';

        $offerPortalReady = \App\Services\OfferPortalTokenService::ready($pdo);
        $offerPortalUrl = $offerPortalReady ? \App\Services\OfferPortalTokenService::url($pdo, (int)$o['id'], $_SERVER) : '';
        extract(\App\Services\OfferDetailSupplementService::data($pdo, $o), EXTR_OVERWRITE);
        $approvalRows = \App\Services\OfferApprovalDataService::rows($pdo, (int)$o['id']);
        $offerCustomerContacts = \App\Services\OfferCustomerContactService::forOffer($pdo, (int)$o['id']);
        $issueGroupCandidates = [];
        foreach ((array)($check['issues'] ?? []) as $issue) {
            $group = (string)($issue['group_code'] ?? '');
            if (($issue['action_type'] ?? '') === 'load_group' && $group !== '' && !isset($issueGroupCandidates[$group])) {
                $issueGroupCandidates[$group] = \App\Services\OfferValidationService::groupCandidateBlocks($pdo, $group);
            }
        }
        $canEditOfferSalesPotential = \App\Services\OfferSalesPotentialEditService::allowed() && \App\Services\OfferSalesPotentialService::ready($pdo) && empty($o['hidden_at']);
        $canViewOfferSalesPotential = \App\Services\OfferSalesPotentialAccess::allowed();
        $externalOrdersReady = \App\Services\OfferExternalOrderService::ready($pdo);
        $canEditExternalOrders = Auth::can('offers.edit') && empty($o['hidden_at']) && !\App\Tenancy\OfferReadMode::enabled();
        $serviceGroupUi=\App\Services\OfferServiceGroupViewData::forOffer($pdo,$id,!$offerBlocksLocked && Auth::can('offers.edit'));
        echo $this->render('offers/show', get_defined_vars());
        exit;
    }

    public function approval(): void
    {
        \require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady();
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) { http_response_code(400); exit('id fehlt'); }
        $data = (new OfferApprovalPageService())->data(Database::pdo(), $id, Auth::user() ?: [], Auth::isSuperadmin());
        if ($data === null) { http_response_code(404); exit('Angebot nicht gefunden'); }
        echo (new \App\Views\ViewRenderer())->render('offers/approval', $data);
    }

    public function pdf(): void
    {
        (new OfferPdfService())->streamFromRequest();
    }

    public function pdfArchives(): string
    {
        \require_login();
        Auth::requirePermission('offers.view');
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        \App\Services\OfferApprovalSchemaService::ensure($pdo);
        $offerId = (int)($_GET['id'] ?? 0);

        try {
            if ($offerId <= 0) {
                throw new \RuntimeException('Angebot fehlt.');
            }
            $stmt = $pdo->prepare('SELECT o.id,o.offer_number,o.title,o.status,o.approval_status,o.offer_date,o.valid_until,c.name AS customer_name FROM offers o JOIN customers c ON c.id=o.customer_id WHERE o.id=:id LIMIT 1');
            $stmt->execute([':id' => $offerId]);
            $offer = $stmt->fetch();
            if (!$offer) {
                throw new \RuntimeException('Angebot nicht gefunden.');
            }
            $archives = \App\Services\OfferPdfArchiveService::forOffer($pdo, $offerId);
        } catch (\Throwable $e) {
            return $this->render('offers/pdf-archives', ['error' => $e->getMessage()]);
        }

        foreach ($archives as &$archive) { $archive['event_label'] = \App\Services\OfferPdfArchiveService::eventLabel((string)($archive['archive_event'] ?? '')); $archive['status_key'] = \App\Services\OfferStatusService::key((string)($archive['offer_status_snapshot'] ?? '')); }
        unset($archive);
        $statusOptions = \App\Services\OfferStatusService::options($pdo);
        $statusOptions['review'] = \App\Services\OfferStatusService::label('review');
        $statusKey = \App\Services\OfferStatusService::key((string)($offer['status'] ?? 'draft'));

        return $this->render('offers/pdf-archives', [
            'error' => '',
            'offerId' => $offerId,
            'offer' => $offer,
            'archives' => $archives,
            'statusOptions' => $statusOptions,
            'statusLabel' => $statusOptions[$statusKey] ?? $statusKey,
            'approvalMeta' => \App\Services\OfferApprovalService::statusMeta(\App\Services\OfferApprovalService::status($offer)),
        ]);
    }

    public function downloadLog(): void
    {
        require_login(); Auth::requirePermission('offers.view'); \App\Http\OfferModuleAccess::requireReady();
        try {
            $data=OfferPdfDownloadService::pageData(Database::pdo(),(int)($_GET['id']??0));
        } catch (Throwable $error) {
            echo $this->render('offers/download-log-error',['message'=>$error->getMessage()]);return;
        }
        echo $this->render('offers/download-log',$data);
    }

    public function documents(): void
    {
        (new OfferDocumentService())->page();
    }

    public function sendMail(): void
    {
        (new OfferMailController())->send('pdf');
    }

    public function sendLinkMail(): void
    {
        (new OfferMailController())->send('link');
    }

    public function freightPdfCheck(): void
    {
        (new OfferDiagnosticService())->freightPdfCheck();
    }

    public function loadBlockCheck(): void
    {
        (new OfferDiagnosticService())->loadBlockCheck();
    }

    public function contactAsset(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $type = (string)($_GET['type'] ?? '');
        if ($id <= 0 || !in_array($type, ['photo', 'signature'], true)) { http_response_code(404); return; }
        $field = $type === 'signature' ? 'signature_svg_path' : 'photo_path';
        try {
            if (\App\Tenancy\TenantContactScope::enabled(Database::pdo())) \App\Tenancy\TenantContactScope::requireAsset(Database::pdo(),(int)Auth::user()['id'],$id);
            $stmt = Database::pdo()->prepare('SELECT '.$field.' AS file_path FROM wenzel_contacts WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$id]);
            $relativePath = (string)($stmt->fetchColumn() ?: '');
            $projectRoot = dirname(__DIR__, 3);
            $file = realpath($projectRoot.'/'.$relativePath);
            $root = realpath($projectRoot.'/storage/contacts');
            if ($relativePath === '' || !$file || !$root || !str_starts_with($file, $root.DIRECTORY_SEPARATOR) || !is_file($file)) { http_response_code(404); return; }
            $mime = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
                'svg'=>'image/svg+xml', 'png'=>'image/png', 'jpg', 'jpeg'=>'image/jpeg', 'webp'=>'image/webp', default=>'application/octet-stream',
            };
            $svg = $mime === 'image/svg+xml' ? \App\Services\SvgSanitizer::sanitizeFile($file) : null;
            header('Content-Type: '.$mime);
            header('X-Content-Type-Options: nosniff');
            if ($svg !== null) {
                header("Content-Security-Policy: sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:");
                echo $svg;
            } else { readfile($file); }
        } catch (\Throwable) { http_response_code(404); }
    }

    public function blocksFinishAll(): void
    {
        \App\Http\OfferModuleAccess::requireReady(); \csrf_check(); $pdo=Database::pdo();
        $offerId=(int)($_POST['offer_id'] ?? 0);
        $offerStmt=$pdo->prepare('SELECT * FROM offers WHERE id=:id LIMIT 1'); $offerStmt->execute([':id'=>$offerId]); $offer=$offerStmt->fetch();
        if(!$offer){http_response_code(404); echo 'Angebot nicht gefunden'; return;}
        if(\App\Services\OfferStatusService::isEditLocked((string)($offer['status'] ?? 'draft')) || \App\Services\OfferEditLockService::isSentLocked($offer)){\redirect('/system/offers/show?id='.$offerId.'&blocks_finish_error=locked');}
        if(!\App\Core\DatabaseSchema::cachedTableExists($pdo,'offer_block_instances') || !\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_block_instances','edit_status')){\redirect('/system/offers/show?id='.$offerId.'&blocks_finish_error=schema');}
        $stmt=$pdo->prepare('UPDATE offer_block_instances SET edit_status="complete",updated_by=:updated_by,updated_at=NOW() WHERE offer_id=:offer_id AND is_enabled=1 AND COALESCE(edit_status,"open")<>"complete"');
        $stmt->execute([':offer_id'=>$offerId, ':updated_by'=>(int)(\current_user_id() ?: 0) ?: null]);
        $changed=(int)$stmt->rowCount();
        Audit::log('offer.blocks.finished_all',\current_user_id(),'offer',(string)$offerId,['changed'=>$changed]);
        \redirect('/system/offers/show?id='.$offerId.'&blocks_finished='.$changed.'#offer-blocks');
    }

    public function customerInternalNote(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $empty=['ok'=>false,'note'=>'','customer_name'=>'','load_securing'=>['text'=>'','images'=>[]],'has_load_securing'=>false];
        $customerId=(int)($_GET['customer_id'] ?? 0);
        if($customerId<=0){echo json_encode($empty, JSON_UNESCAPED_UNICODE); return;}
        try {
            $pdo=Database::pdo();
            $stmt=$pdo->prepare('SELECT id,name,main_customer_number,internal_note FROM customers WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$customerId]); $row=$stmt->fetch();
            if(!$row){echo json_encode($empty, JSON_UNESCAPED_UNICODE); return;}
            $note=trim(\editorjs_plain_text((string)($row['internal_note'] ?? '')));
            $loadSecuring=LoadSecuringService::customerProfile($pdo, $customerId);
            $loadSecuringPayload=[
                'text'=>trim((string)($loadSecuring['text'] ?? '')),
                'images'=>array_map(static fn(array $image): array => [
                    'id'=>(int)($image['id'] ?? 0),
                    'name'=>(string)($image['original_name'] ?? 'Ladungssicherung'),
                    'url'=>'/system/load-securing/image?id='.(int)($image['id'] ?? 0),
                ], (array)($loadSecuring['images'] ?? [])),
            ];
            echo json_encode(['ok'=>true,'customer_id'=>(int)$row['id'],'customer_name'=>(string)($row['name'] ?? ''),'customer_number'=>(string)($row['main_customer_number'] ?? ''),'note'=>$note,'has_note'=>$note!=='','load_securing'=>$loadSecuringPayload,'has_load_securing'=>$loadSecuringPayload['text']!=='' || $loadSecuringPayload['images']!==[]], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        } catch(\Throwable $e) { http_response_code(500);\App\Core\ServerErrorMonitor::capture($e); echo json_encode($empty+['error'=>'note_lookup_failed'], JSON_UNESCAPED_UNICODE); }
    }

    public function priceRequestUnlock(): void
    {
        \App\Http\OfferModuleAccess::requireReady(); \csrf_check(); $pdo=Database::pdo(); \App\Services\SpotPriceRequestSchemaService::schemaEnsure($pdo);
        $id=(int)($_POST['id'] ?? 0); \App\Tenancy\TenantPriceRequestAccess::requireRequest($pdo, $id, 'view'); $request=\App\Services\SpotPriceRequestService::full($pdo,$id);
        if(!$request){\redirect('/system/offers/price-requests');}
        $result=\App\Services\SpotPriceRequestService::releaseLock($pdo,$id,$request) ? 'unlocked=1' : 'unlock_denied=1';
        \redirect('/system/offers/price-requests/show?id='.$id.'&'.$result);
    }

    public function customerSearch(): void { (new OfferLookupService())->customers(); }
    public function contactSearch(): void { (new OfferLookupService())->contacts(); }
    public function addressSearch(): void { (new OfferLookupService())->addresses(); }
    public function statusUpdate(): void
    {
        \require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); \csrf_check();
        $id = (int)($_POST['offer_id'] ?? 0);
        $result = (new \App\Services\OfferStatusTransitionService())->update(Database::pdo(), $_POST, \current_user_id());
        if ($result['error'] === 'missing') { $this->redirect('/system/offers?status_error=missing'); }
        if ($result['error'] === 'rejection_reason') { $this->redirect('/system/offers/show?id='.$id.'&status_error=rejection_reason#offer-rejection-modal'); }
        if ($result['error'] !== '') { $this->redirect('/system/offers/show?id='.$id.'&status_error=1'); }
        $this->redirect('/system/offers/show?id='.$id.'&status_saved=1'.($result['archive_error'] !== '' ? '&pdf_archive_error=1' : ($result['archived'] ? '&pdf_archived=1' : '')));
    }
    public function operationalDataUpdate(): void
    {
        \require_login();
        Auth::requirePermission('offers.edit');
        \App\Http\OfferModuleAccess::requireReady();
        \csrf_check();
        if (\App\Tenancy\LegacyOfferAccess::denyHttp()) return;
        $offerId = (int)($_POST['offer_id'] ?? 0);
        try {
            if (isset($_POST['order_action'])) {
                $change = (new \App\Services\OfferExternalOrderService())->update(Database::pdo(), $offerId, $_POST);
            } else {
                $change = (new OfferOperationalDataService())->updateShippingnetOrderNumber(
                    Database::pdo(),
                    $offerId,
                    (string)($_POST['shippingnet_order_number'] ?? '')
                );
            }
            Audit::change('offer', (string)$offerId, $change['before'], $change['after'], \current_user_id(), 'offer.operational_data.updated', ['table_name'=>'offers', 'record_id'=>$offerId]);
            \redirect('/system/offers/show?id='.$offerId.'&operational_saved=1#offer-operational-data');
        } catch (Throwable $e) {
            Audit::log('offer.operational_data.update_failed', \current_user_id(), 'offer', (string)$offerId, ['message'=>$e->getMessage()]);
            \redirect('/system/offers/show?id='.$offerId.'&operational_error=1#offer-operational-data');
        }
    }
    public function approvalRequest(): void { $this->handleApprovalAction('request'); }
    public function approvalApprove(): void { $this->handleApprovalAction('approve'); }
    public function approvalReject(): void { $this->handleApprovalAction('reject'); }
    public function duplicate(): void { $this->cloneOffer('/system/offers/duplicate'); }
    public function createVersion(): void { $this->cloneOffer('/system/offers/create-version'); }
    public function reuseLogistics(): void
    {
        \require_login();
        Auth::requirePermission('offers.edit');
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        $sourceId = (int)($_GET['source_id'] ?? $_POST['source_id'] ?? 0);
        $service = new OfferLogisticsReuseService();

        try {
            $preview = $service->preview($pdo, $sourceId);
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                \csrf_check();
                $targetId = $service->importInto(
                    $pdo,
                    $sourceId,
                    (int)($_POST['customer_id'] ?? 0),
                    (int)($_POST['target_offer_id'] ?? 0),
                    (int)(\current_user_id() ?: 0)
                );
                \redirect('/system/offers/show?id='.$targetId.'&logistics_imported=1');
            }
            echo $this->render('offers/reuse-logistics', ['preview' => $preview, 'sourceId' => $sourceId, 'error' => '']);
        } catch (Throwable $e) {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                try { $preview = $service->preview($pdo, $sourceId); } catch (Throwable) { $preview = ['source'=>['id'=>$sourceId], 'blocks'=>[], 'block_count'=>0, 'freight_line_count'=>0, 'matrix_count'=>0]; }
                echo $this->render('offers/reuse-logistics', ['preview' => $preview, 'sourceId' => $sourceId, 'error' => $e->getMessage()]);
                return;
            }
            http_response_code($e instanceof \DomainException ? 403 : (str_contains($e->getMessage(), 'nicht gefunden') ? 404 : 400));
            echo $this->render('offers/form-error', ['reference' => '', 'message' => $e->getMessage()]);
        }
    }
    public function reuseLogisticsTargets(): void
    {
        \require_login();
        Auth::requirePermission('offers.edit');
        \App\Http\OfferModuleAccess::requireReady();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        try {
            $items = (new OfferLogisticsReuseService())->targets(
                Database::pdo(),
                (int)($_GET['source_id'] ?? 0),
                (int)($_GET['customer_id'] ?? 0)
            );
            echo json_encode(['ok' => true, 'items' => $items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            http_response_code($e instanceof \DomainException ? 403 : 400);
            echo json_encode(['ok' => false, 'items' => [], 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }
    public function hide(): void { (new OfferLifecycleActionService())->hide(); }
    public function restore(): void { (new OfferLifecycleActionService())->restore(); }
    public function commentCreate(): void { (new OfferLifecycleActionService())->createComment(); }
    public function noteCreate(): void { (new OfferLifecycleActionService())->createNote(); }
    public function loadBlockGroup(): void { (new OfferBlockActionService())->loadGroup(); }
    public function loadBlock(): void { (new OfferBlockActionService())->loadBlock(); }
    public function ensureDefaultBlocks(): void { (new OfferBlockActionService())->ensureDefaults(); }
    public function removeBlock(): void
    {
        // Further tenants: signed, tenant-bound removal (Paket C-I); the previous path stays unchanged.
        if (\App\Tenancy\OfferReadMode::enabled()) { echo (new \App\Http\Controller\TenantOfferBlockRemovalController())->remove(); return; }
        (new OfferBlockActionService())->remove();
    }
    public function clearBlocks(): void { (new OfferBlockActionService())->clear(); }
    public function renumberBlocks(): void { (new OfferBlockActionService())->renumber(); }
    public function moveBlock(): void { (new OfferBlockActionService())->move(); }
    public function loadBlockTemplate(): void { (new OfferBlockActionService())->loadTemplate(); }
    public function sourceMailAttach(): void { (new OfferDocumentService())->attachSourceMail(); }
    public function sourceMailDownload(): void { (new OfferDocumentService())->downloadSourceMail(); }
    public function leadDocumentDownload(): void { (new OfferDocumentService())->downloadLeadDocument(); }
    public function relatedDocumentDelete(): void { (new OfferDocumentService())->deleteRelatedDocument(); }
    public function pdfDownload(): void
    {
        require_login(); Auth::requirePermission('offers.view'); \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        $id = (int)($_GET['id'] ?? 0);
        try {
            [$offerFull, $filename, $pdf] = \App\Services\OfferPdfAttachmentService::create($pdo, \current_user_id(), $id);
            $filename = \App\Services\OfferPdfAttachmentService::downloadFilename($offerFull, (string)($offerFull['customer_name'] ?? ''));
            \App\Services\OfferPublicDownloadService::markDownloaded($pdo, $id, \current_user_id());
            Audit::log('offer.pdf.downloaded', current_user_id(), 'offer', (string)$id, ['filename'=>$filename]);
            \App\Http\PdfResponse::stream($pdf, $filename, false);
        } catch (Throwable $e) {
            $message = $e->getMessage();
            echo $this->render('offers/download-error', get_defined_vars());
            exit;
        }
    }
    public function pdfArchiveDownload(): void
    {
        require_login(); Auth::requirePermission('offers.view'); \App\Http\OfferModuleAccess::requireReady(); $pdo=Database::pdo();
        $documentId=(int)($_GET['id'] ?? 0);
        try {
            [$doc, $binary] = \App\Services\OfferPdfArchiveService::download($pdo, $documentId, current_user_id());
            \App\Http\PdfResponse::stream($binary, (string)$doc['file_name'], false);
        } catch (Throwable $e) {
            $message = $e->getMessage();
            echo $this->render('offers/archive-error', get_defined_vars());
            exit;
        }
    }
    public function priceRequestCreateSave(): void { (new OfferPriceRequestService())->create(); }
    public function priceRequestCustomerMasterAddress(): void { (new OfferPriceRequestService())->customerMasterAddress(); }
    public function priceRequestUpdate(): void { (new OfferPriceRequestService())->update(); }
    public function priceRequestRespond(): void { (new OfferPriceRequestService())->respond(); }
    public function priceRequestDelete(): void { (new OfferPriceRequestService())->delete(); }
    public function priceRequestApplyToSpotBlock(): void { (new OfferPriceRequestService())->applyToSpotBlock(); }

    public function cooperationCreate(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); $pdo = Database::pdo();
        \App\Services\CooperationSchemaService::ensure($pdo);
        $offerId = (int)($_POST['offer_id'] ?? ($_GET['offer_id'] ?? 0));
        $offer = \App\Services\CooperationAgreementService::offer($pdo, $offerId);
        if (!$offer) { http_response_code(404); exit('Angebot nicht gefunden'); }
        if (!\App\Services\CooperationAgreementService::isAccepted($offer)) {
            echo $this->render('offers/cooperation-unavailable', ['offerId'=>$offerId]);
            return;
        }
        $customerContacts = \App\Services\CooperationAgreementService::customerContacts($pdo, (int)($offer['customer_id'] ?? 0));
        $wenzelContacts = \App\Services\CooperationAgreementService::wenzelContacts($pdo,isset($offer['tenant_id'])?(int)$offer['tenant_id']:null);
        $existingAgreements = \App\Services\CooperationAgreementService::forOffer($pdo, $offerId);
        if ($existingAgreements) {
            echo $this->render('offers/cooperation-existing', ['offerId'=>$offerId,'existingAgreement'=>$existingAgreements[0]]);
            return;
        }
        $isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
        if ($isPost) { csrf_check(); }
        $draft = OfferCooperationPageService::draft($pdo, $offer, Auth::user() ?: [], $_POST, $customerContacts, $wenzelContacts, $isPost);
        if ($isPost && !$draft['errors']) {
            $number = \App\Services\CooperationAgreementService::create($pdo, $offer, $draft, current_user_id());
            redirect('/system/offers/cooperation-pdf?number='.rawurlencode($number).'&v='.time());
        }
        echo $this->render('offers/cooperation-create', $draft + ['offerId'=>$offerId,'existingAgreements'=>$existingAgreements]);
    }

    private function handleApprovalAction(string $action): void
    {
        \require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); \csrf_check();
        $offerId = (int)($_POST['offer_id'] ?? 0);
        if ($offerId <= 0) { http_response_code(400); echo 'offer_id fehlt'; return; }
        try {
            $result = (new \App\Services\OfferApprovalActionService(server: $_SERVER))->execute(Database::pdo(), $offerId, $action, $_POST, Auth::user() ?: [], Auth::isSuperadmin());
            $query = match ($result['outcome']) {
                'approvers', 'not_assigned' => ['approval_error'=>$result['outcome']],
                'requested' => ['approval_requested'=>1, $result['mail_ok'] ? 'approval_mail_sent' : 'approval_mail_error'=>1],
                'already_decided' => ['approval_already_decided'=>1],
                'partial' => ['approval_decision_saved'=>1],
                'rejected' => ['approval_rejected'=>1],
                'approved' => ['approval_approved'=>1, $result['mail_ok'] ? 'approval_notice_sent' : 'approval_notice_error'=>1, $result['archive_error'] !== '' ? 'pdf_archive_error' : 'pdf_archived'=>1],
            };
            $page = in_array($result['outcome'], ['approved','rejected'], true) ? 'show' : 'approval';
            $this->redirect('/system/offers/'.$page.'?'.http_build_query(['id'=>$offerId]+$query));
        } catch (\Throwable $error) {
            $reference = 'APPROVAL-'.date('Ymd-His').'-'.substr(hash('sha256', $error->getMessage().microtime(true)), 0, 8);
            error_log($reference.' '.$error->getMessage()."\n".$error->getTraceAsString());
            $this->redirect('/system/offers/approval?id='.$offerId.'&approval_action_error=1&ref='.urlencode($reference));
        }
    }

    public function cooperationPdf(): void
    {
        \App\Http\OfferModuleAccess::requireReady(); $pdo=Database::pdo(); \App\Services\CooperationSchemaService::ensure($pdo);
        $id=(int)($_GET['id'] ?? 0); $number=trim((string)($_GET['number'] ?? '')); $agreement=null;
        try {
            $agreement = \App\Services\CooperationAgreementService::find($pdo, $id, $number);
            ob_start();
            [$filename, $pdf] = \App\Services\CooperationPdfService::create($pdo, $agreement, \current_user_id());
            $noise = ob_get_clean();
            if (trim((string)$noise) !== '') { error_log('Cooperation PDF pre-output agreement '.$id.': '.substr((string)$noise,0,1200)); }
            \App\Http\PdfResponse::stream($pdf,$filename,true);
        } catch(\Throwable $e) {
            if(ob_get_level()>0){@ob_end_clean();}
            $reference='KV-PDF-'.date('Ymd-His').'-'.substr(sha1($e->getMessage().microtime(true)),0,8);
            error_log($reference.' cooperation pdf failed agreement '.$id.': '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine()."\n".$e->getTraceAsString());
            http_response_code(500);\App\Core\ServerErrorMonitor::capture($e);
            $message = $e->getMessage();
            echo $this->render('offers/cooperation-pdf-error', get_defined_vars());
        }
    }

    public function cooperationDelete(): void
    {
        \App\Http\OfferModuleAccess::requireReady(); \csrf_check(); $pdo=Database::pdo(); \App\Services\CooperationSchemaService::ensure($pdo);
        $agreementId=(int)($_POST['agreement_id'] ?? 0); $number=trim((string)($_POST['agreement_number'] ?? '')); $returnTo=(string)($_POST['return_to'] ?? 'cooperations');
        try {
            $agreement = \App\Services\CooperationAgreementService::delete($pdo, $agreementId, $number, \current_user_id());
            $offerId = (int)$agreement['offer_id']; $deletedNumber = (string)$agreement['agreement_number'];
            if($returnTo==='offer'){$this->redirect('/system/offers/show?id='.$offerId.'&cooperation_deleted=1&cooperation_number='.rawurlencode($deletedNumber));}
            $this->redirect('/system/offers/cooperations?deleted=1&cooperation_number='.rawurlencode($deletedNumber));
        } catch(\Throwable $e) {
            $reference='KV-DELETE-'.date('Ymd-His').'-'.substr(sha1($e->getMessage().microtime(true)),0,8); error_log($reference.' cooperation delete failed: '.$e->getMessage());
            $message = $e->getMessage();
            echo $this->render('offers/cooperation-delete-error', get_defined_vars());
        }
    }

    public function customerContactCreate(): void
    {
        \require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady();
        $isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        if ($isPost) { \csrf_check(); }
        $pdo = Database::pdo();
        $input = $isPost ? $_POST : $_GET;
        $customerId = (int)($input['customer_id'] ?? 0);
        // Decision W3: in the tenant path the customer right and a customer of the tenant's offers are required.
        \App\Tenancy\LegacyOfferTenantGate::customerContact($customerId);
        $service = new \App\Services\OfferCustomerContactCreateService();
        $customer = $service->customer($pdo, $customerId);
        if (!$customer) { http_response_code(404); echo $this->render('offers/customer-contact-create', ['customer'=>null]); return; }
        $error = '';
        $contactId = $isPost ? 0 : max(0, (int)($_GET['created_contact_id'] ?? 0));
        if ($isPost) {
            try {
                $contactId = $service->save($pdo, $customerId, $input, (int)\current_user_id());
                $this->redirect('/system/offers/customer-contact/create?customer_id='.$customerId.'&created_contact_id='.$contactId);
            }
            catch (\InvalidArgumentException $exception) { $error = $exception->getMessage(); http_response_code(422); }
            catch (\DomainException $exception) { http_response_code(403); header('Cache-Control: no-store'); echo $this->render('offers/customer-contact-create', ['customer'=>$customer, 'failure'=>$exception->getMessage(), 'contactId'=>0]); return; }
        }
        $branches = \App\Services\CustomerAddressService::branches($pdo, $customerId);
        echo $this->render('offers/customer-contact-create', compact('customer','input','error','contactId','branches'));
    }

    public function sendInternalMail(): void
    {
        (new OfferMailController())->send('internal');
    }

    public function publicPortal(): void
    {
        (new OfferPortalController())->index();
    }

    public function create(): void
    {
        $this->offerForm();
    }

    public function edit(): void
    {
        $this->offerForm();
    }

    private function offerForm(): void
    {
        try{
            \App\Http\OfferModuleAccess::requireReady();$pdo=Database::pdo();\App\Services\OfferApprovalSchemaService::ensure($pdo);\App\Services\OfferContactSchemaService::ensureCustomerDefaults($pdo);\App\Services\OfferCustomerContactService::ensureSchema($pdo);\App\Services\OfferEditSchemaService::ensure($pdo);
            $id=(int)($_GET['id']??0);$returnTo=\App\Services\AdminFilterMemoryService::returnUrl($_SESSION, $_POST['return_to']??$_GET['return_to']??'',['/system/offers'],'/system/offers');
            $offer=['offer_number'=>\App\Services\OfferNumberService::build($pdo),'customer_id'=>(int)($_GET['customer_id']??0),'customer_address_id'=>(int)($_GET['customer_address_id']??0),'customer_contact_id'=>(int)($_GET['customer_contact_id']??0),'template_id'=>1,'title'=>'','project_name'=>'','status'=>'draft','offer_date'=>date('Y-m-d'),'valid_until'=>date('Y-m-d',strtotime('+'.(int)\App\Services\OfferSettingStore::get(\App\Core\Database::pdo(), 'default_validity_days','14').' days')),'currency'=>\App\Services\OfferSettingStore::get(\App\Core\Database::pdo(), 'default_currency','EUR'),'internal_note'=>'','customer_note'=>'','load_securing_mode'=>'customer','load_securing_requirements'=>'','show_load_securing'=>0,'customer_reminder_days'=>\App\Services\OfferReminderSettingsService::customerDays(\App\Core\Database::pdo()),'sales_reminder_days'=>\App\Services\OfferReminderSettingsService::salesDays(\App\Core\Database::pdo())];
            $offerMailImportNotice='';$offerMailImportError='';$messageId=trim((string)($_POST['mail_message_id']??$_GET['mail_message_id']??''));$connectionId=(int)($_POST['mail_connection_id']??$_GET['connection_id']??0);$mailboxId=(int)($_POST['mail_mailbox_id']??$_GET['mailbox_id']??0);$folderId=trim((string)($_POST['mail_folder_id']??$_GET['folder_id']??''));$mailSubject=trim((string)($_POST['mail_subject']??''));
            if(!$id&&($_SERVER['REQUEST_METHOD']??'GET')!=='POST'&&$messageId!==''){$prefill=(new OfferMailPrefillService())->apply($pdo,$offer,(int)(\current_user_id()?:0),$messageId,$connectionId,$mailboxId,$folderId);$offer=$prefill['offer'];$offerMailImportNotice=$prefill['notice'];$offerMailImportError=$prefill['error'];$mailSubject=$prefill['subject'];}
            if($id){$stmt=$pdo->prepare('SELECT * FROM offers WHERE id=:id');$stmt->execute([':id'=>$id]);$offer=$stmt->fetch()?:$offer;}
            if ($id > 0 && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' && !\App\Services\OfferStatusService::isEditLocked((string)($offer['status'] ?? 'draft'))) { \App\Http\OfferEditAccess::handleUnlock($pdo, $id); }
            $guard=(new OfferEditGuard())->evaluate($pdo,$id,$offer,(string)($_SERVER['REQUEST_METHOD']??'GET'));$offer=$guard['offer'];if($guard['state']!=='open'){if(($_SERVER['REQUEST_METHOD']??'GET')==='POST')$this->redirect('/system/offers/show?id='.$id.'&edit_locked=1');echo $this->render('offers/edit-locked',['state'=>$guard['state'],'reason'=>$guard['reason'],'offerId'=>$id,'canEditOfferSalesPotential'=>\App\Services\OfferSalesPotentialEditService::allowed() && \App\Services\OfferSalesPotentialService::ready($pdo) && empty($offer['hidden_at'])]);return;}
            $formData=(new OfferFormDataService())->load($pdo,$id,$offer,\App\Services\SalesAssignmentPolicy::canManage());extract($formData,EXTR_SKIP);
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){\csrf_check();try{$saved=(new OfferFormSaveService())->saveWithCreationTemplate($pdo,$id,$offer,$_POST,(int)(\current_user_id()?:0));}catch(\App\Services\OfferCreationTemplateException $validation){$offerFormMessage=$validation->getMessage();$saved=null;http_response_code(422);}catch(OfferFormValidationException $validation){$this->redirect(\App\Services\AdminFilterMemoryService::withQuery($id?'/system/offers/edit?id='.$id:'/system/offers/create',['error'=>$validation->errorCode,'return_to'=>$returnTo]));}if($saved!==null){$id=(int)$saved['id'];if(!empty($saved['owner_changed']))Audit::log('offer.owner_changed',\current_user_id(),'offer',(string)$id,['previous_owner_id'=>(int)$saved['previous_owner_id'],'owner_user_id'=>(int)$saved['owner_user_id']]);if(!empty($saved['offer_company_changed']))Audit::log('offer.company.changed',\current_user_id(),'offer',(string)$id,['previous_offer_company_id'=>(int)$saved['previous_offer_company_id'],'offer_company_id'=>(int)$saved['offer_company_id'],'offer_number'=>(string)$saved['offer_number']]);try{(new OfferContactAssignmentService())->save($pdo,$id,(int)$saved['customer_id'],$saved,$_POST,\App\Services\SalesAssignmentPolicy::canManage());}catch(\Throwable $e){Audit::log('offer.contacts.save_failed',\current_user_id(),'offer',(string)$id,['error'=>$e->getMessage()]);$this->redirect(\App\Services\AdminFilterMemoryService::withQuery('/system/offers/edit?id='.$id,['saved'=>'1','contact_error'=>'1','return_to'=>$returnTo]));}try{(new OfferSourceMailService())->save($pdo,$id,(int)(\current_user_id()?:0),$messageId,$connectionId,$mailboxId,$folderId,$mailSubject);}catch(\Throwable $e){$this->redirect('/system/offers/edit?id='.$id.'&saved=1&mail_document_error='.rawurlencode($e->getMessage()));}Audit::log('offer.saved',\current_user_id(),'offer',(string)$id);if(($_POST['save_action']??'save')==='save_close')$this->redirect(\App\Services\AdminFilterMemoryService::withQuery($returnTo,['saved'=>'1']).'#offer-'.$id);$this->redirect('/system/offers/show?id='.$id.'&saved=1');}
                $creationTemplatePrevious=(int)($offer['template_id']??0);
                $offer=\App\Services\OfferCreationTemplatePostback::values($offer,$_POST);
                $formData=(new OfferFormDataService())->load($pdo,$id,$offer,\App\Services\SalesAssignmentPolicy::canManage());
                $formData=\App\Services\OfferCreationTemplatePostback::data($pdo,$formData,$offer,$_POST,\App\Services\SalesAssignmentPolicy::canManage());
                extract($formData,EXTR_OVERWRITE);
            }
            $offerReturnTo=$returnTo;$offerMailMessageId=$messageId;$offerMailConnectionId=$connectionId;$offerMailMailboxId=$mailboxId;$offerMailFolderId=$folderId;$offerMailSubject=$mailSubject;
            $statusSelection = \App\Services\OfferStatusService::selection(\App\Services\OfferStatusService::options($pdo), (string)($offer['status'] ?? 'draft'));
            $offerFormStatusOptions = $statusSelection['options'];
            $offerFormStatusKey = $statusSelection['key'];
            $customerReminderDefaultDays=\App\Services\OfferReminderSettingsService::customerDays($pdo);
            $salesReminderDefaultDays=\App\Services\OfferReminderSettingsService::salesDays($pdo);
                $dispatcherDerivations = [];
    foreach ((array)($wenzelOfferContactRoles['dispatcher']['contacts'] ?? []) as $dispatcherContact) {
        $dispatcherId = (int)($dispatcherContact['id'] ?? 0);
        if ($dispatcherId <= 0) { continue; }
        $leadLabels = [];
        foreach (\App\Services\OfferContactAreaService::leadContextsForDispatchers($pdo, [$dispatcherId]) as $leadContext) {
            $areas = array_values(array_filter(array_map(static fn(array $area): string => trim((string)($area['name'] ?? '')), (array)($leadContext['areas'] ?? []))));
            $leadLabels[] = trim((string)($leadContext['name'] ?? 'Bereichsleitung')).($areas ? ' · '.implode(', ', $areas) : '');
        }
        $mailLabels = []; $mailChoices = [];
        foreach (\App\Services\OfferContactAreaService::orderMailContextsForDispatchers($pdo, [$dispatcherId]) as $mailContext) {
            $label = trim((string)($mailContext['department_name'] ?? 'Abteilung')).' · '.trim((string)($mailContext['email'] ?? ''));
            $mailLabels[] = $label; $mailChoices[] = ['email'=>$mailContext['email'], 'label'=>$label];
        }
        $dispatcherDerivations[$dispatcherId] = ['area_leads'=>$leadLabels, 'order_mails'=>$mailLabels, 'order_mail_choices'=>$mailChoices];
    }

        $hasCustomerAddress = \App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'customer_address_id');
            $offerSalesPotential = \App\Services\OfferSalesPotentialService::formData($pdo, $offer);
            echo $this->render('offers/form',get_defined_vars());
        }catch(\Throwable $e){$reference='OFFER-FORM-'.date('Ymd-His').'-'.substr(sha1($e->getMessage().microtime(true)),0,8);error_log($reference.' '.$e::class.': '.$e->getMessage());if(!headers_sent())http_response_code(500);\App\Core\ServerErrorMonitor::capture($e);echo $this->render('offers/form-error',['reference'=>$reference,'message'=>$e->getMessage()]);}
    }

    public function blockEdit(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks(); \App\Http\OfferBlockPrerequisites::requireEditor(); $pdo=Database::pdo();

        $offerId = (int)($_GET['offer_id'] ?? $_POST['offer_id'] ?? 0);
        $blockInstanceId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

        if (!$offerId || !$blockInstanceId) {
            redirect('/system/offers');
        }
        // Further tenants: the block must belong to an offer of the workspace tenant (before any write, incl. intro).
        \App\Tenancy\LegacyOfferTenantGate::block($offerId, $blockInstanceId);

        $automaticIntroTemplateApplied = 0;
        $automaticIntroTemplateTitle = '';
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $automaticIntroTemplateTitle = \App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo, $offerId) ? 'Einleitung * Tagespreis' : 'Einleitung * Standard';
            $automaticIntroTemplateApplied = \App\Services\OfferTextTemplateService::applyAutomaticIntro($pdo, $offerId, \current_user_id());
        }

        $defaultTextAlignSelect = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks', 'default_text_align') ? ', ob.default_text_align, ob.default_text_align AS library_default_text_align' : ', NULL AS default_text_align, NULL AS library_default_text_align';
        $defaultDataSelect = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks', 'default_data_json') ? ', ob.default_data_json AS library_default_data_json' : ', NULL AS library_default_data_json';
        $defaultPageSelect = '';
        $defaultPageSelect .= \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks', 'default_page_break_before') ? ', ob.default_page_break_before AS library_default_page_break_before' : ', 0 AS library_default_page_break_before';
        $defaultPageSelect .= \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks', 'default_page_break_after') ? ', ob.default_page_break_after AS library_default_page_break_after' : ', 0 AS library_default_page_break_after';
        $libraryGroupSelect = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks', 'group_code') ? ', ob.group_code AS library_group_code' : ', NULL AS library_group_code';
        $libraryDisplaySelect = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks', 'default_display_number') ? ', ob.default_display_number AS library_default_display_number' : ', NULL AS library_default_display_number';
        $libraryStructureSelect = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks', 'structure_area_key') ? ', ob.structure_area_key AS library_structure_area_key' : ', NULL AS library_structure_area_key';
        // v1424: Ältere/übernommene Instanzen können einen NULL-Wert in is_enabled tragen.
        // Diese Datensätze sind fachlich aktiv und dürfen nicht kommentarlos aus der Bearbeitung fallen.
        try {
            $normalizeEnabled = $pdo->prepare('UPDATE offer_block_instances SET is_enabled=1 WHERE id=:id AND offer_id=:offer_id AND is_enabled IS NULL');
            $normalizeEnabled->execute([':id'=>$blockInstanceId, ':offer_id'=>$offerId]);
        } catch (Throwable $e) {
            // Schema-/Kompatibilitätsfehler dürfen die eigentliche Diagnose nicht verdecken.
        }

        $stmt = $pdo->prepare('SELECT obi.*, ob.name AS library_name, ob.code AS library_code, ob.block_type, ob.description AS library_description, ob.config_json, ob.default_content AS library_default_content, ob.default_title AS library_default_title, ob.sort_order AS library_sort_order, ob.is_required'.$defaultTextAlignSelect.$defaultDataSelect.$defaultPageSelect.$libraryGroupSelect.$libraryDisplaySelect.$libraryStructureSelect.', g.name AS group_name
            FROM offer_block_instances obi
            LEFT JOIN offer_blocks ob ON ob.id=obi.block_id
            LEFT JOIN offer_block_groups g ON g.code=obi.group_code
            WHERE obi.id=:id AND obi.offer_id=:offer_id AND COALESCE(obi.is_enabled,1)=1
            LIMIT 1');
        $stmt->execute([':id'=>$blockInstanceId, ':offer_id'=>$offerId]);
        $block = $stmt->fetch();

        if (!$block) {
            // Nicht mehr still zur Angebotsseite springen: den tatsächlichen Zustand ermitteln.
            $diagnoseStmt = $pdo->prepare('SELECT id, offer_id, COALESCE(is_enabled,1) AS is_enabled FROM offer_block_instances WHERE id=:id LIMIT 1');
            $diagnoseStmt->execute([':id'=>$blockInstanceId]);
            $foundBlock = $diagnoseStmt->fetch();

            if ($foundBlock && (int)($foundBlock['offer_id'] ?? 0) !== $offerId) {
                $correctOfferId = (int)($foundBlock['offer_id'] ?? 0);
                redirect('/system/offers/block-edit/?offer_id='.$correctOfferId.'&id='.$blockInstanceId.'&offer_reference_corrected=1');
            }

            page_start('Baustein nicht bearbeitbar', 'Der angeforderte Angebotsbaustein konnte nicht geöffnet werden.');
            echo '<div class="uk-card uk-card-default uk-card-body w-card">';
            if ($foundBlock && (int)($foundBlock['is_enabled'] ?? 1) === 0) {
                echo '<h2 class="w-card-title">Baustein wurde entfernt</h2><p>Der Baustein gehört zu diesem Angebot, ist aber deaktiviert und wird deshalb nicht mehr als aktiver Angebotsbestandteil geführt.</p>';
            } else {
                echo '<h2 class="w-card-title">Baustein nicht gefunden</h2><p>Der angeforderte Baustein ist diesem Angebot nicht als aktiver Baustein zugeordnet.</p>';
            }
            echo '<div class="uk-flex uk-flex-wrap" style="gap:8px"><a class="uk-button w-primary" href="/system/offers/show?id='.(int)$offerId.'">Zum Angebot</a><a class="uk-button uk-button-default" href="/system/offers">Zur Angebotsliste</a></div></div>';
            page_end();
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { \App\Http\OfferEditAccess::handleUnlock($pdo, $offerId); }

        if (\App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block)) {
            // Auch ältere Instanzen werden in der Bearbeitung ausschließlich als Variable geführt.
            $block['content'] = \App\Services\OfferPaymentTermsService::contentTemplate();
        }

        if (\App\Services\OfferEditLockService::blockIsLocked($pdo, $offerId)) {
            \App\Http\OfferEditAccess::blockPage($pdo, $offerId);
        }

        // Existing bookmarks/navigation now enter the single freight editing step.
        // Already open old forms still POST through their unchanged save path.
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' && \App\Services\OfferBlockEditorRegistry::isFreightMatrix($block)) {
            $query = ['offer_id'=>$offerId, 'block_instance_id'=>$blockInstanceId];
            foreach (['detail_full','saved','from_previous','previous_id','previous_completed','template_loaded'] as $key) {
                if (isset($_GET[$key]) && is_scalar($_GET[$key])) $query[$key] = (string)$_GET[$key];
            }
            redirect('/system/offers/freight?'.http_build_query($query));
        }

        $offerBlockContext = \App\Services\OfferBlockContextService::load($pdo, $offerId);
        $offerCustomerIdForBlock = $offerBlockContext['customer_id'];
        $offerNumberForBlock = $offerBlockContext['offer_number'];

        $isCoverCustomerBlock = \App\Services\OfferValidationService::isCoverCustomerBlock($block);
        $coverCustomerPreview = [];
        if ($isCoverCustomerBlock) {
            try {
                $nameAdditionSelect = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'customers', 'name_addition') ? ',c.name_addition AS customer_name_addition' : ',NULL AS customer_name_addition';
                $streetAdditionSelect = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'customers', 'street_addition') ? ',c.street_addition' : ',NULL AS street_addition';
                $logoSelect = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'customers', 'customer_logo_path') ? ',c.customer_logo_path' : ',NULL AS customer_logo_path';
                $coverStmt = $pdo->prepare('SELECT o.*,c.name AS customer_name,c.main_customer_number,c.street,c.zip,c.city,c.country_code,c.email AS customer_email,c.phone AS customer_phone'
                    .$nameAdditionSelect.$streetAdditionSelect.$logoSelect.',
                    cc.salutation AS contact_salutation,cc.first_name AS contact_first_name,cc.last_name AS contact_last_name,
                    cc.title AS contact_title,cc.position AS contact_position,cc.department AS contact_department,
                    cc.email AS contact_email,cc.phone AS contact_phone,cc.mobile AS contact_mobile
                    FROM offers o
                    INNER JOIN customers c ON c.id=o.customer_id
                    LEFT JOIN customer_contacts cc ON cc.id=o.customer_contact_id
                    WHERE o.id=:offer_id
                    LIMIT 1');
                $coverStmt->execute([':offer_id'=>$offerId]);
                $coverOffer = $coverStmt->fetch() ?: [];
                if ($coverOffer) {
                    $coverOffer = \App\Services\CustomerAddressService::applyOfferRecipient($pdo, $coverOffer);
                    $coverCustomerLines = \App\Services\OfferPdfDocumentService::coverCustomerLines($coverOffer);
                    $coverCountryName = \App\Services\OfferPdfDocumentService::coverCountryName((string)($coverOffer['country_code'] ?? ''));
                    $coverAddressParts = array_values(array_filter([
                        trim((string)($coverOffer['street'] ?? '')),
                        trim((string)($coverOffer['street_addition'] ?? '')),
                        trim(trim((string)($coverOffer['zip'] ?? '').' '.(string)($coverOffer['city'] ?? ''))),
                        $coverCountryName,
                    ], static fn(string $value): bool => $value !== ''));
                    $coverCustomerPreview = [
                        'offer'=>$coverOffer,
                        'customer_lines'=>$coverCustomerLines,
                        'address'=>implode(', ', $coverAddressParts),
                        'contact_email'=>trim((string)($coverOffer['contact_email'] ?? '')),
                        'customer_email'=>trim((string)($coverOffer['customer_email'] ?? '')),
                        'has_logo'=>trim((string)($coverOffer['customer_logo_path'] ?? '')) !== '',
                    ];
                }
            } catch (Throwable $e) {
                error_log('Offer cover customer preview failed for offer '.$offerId.': '.$e->getMessage());
                $coverCustomerPreview = ['error'=>'Kundendaten konnten nicht aus dem Stamm geladen werden.'];
            }
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            csrf_check();
            if (\App\Services\OfferBlockEditorRegistry::kind($block) === 'freight_spot') {
                $selectionError = \App\Services\OfferFreightSpotService::relationTypeSelectionError($_POST);
                if ($selectionError !== null) {
                    http_response_code(422);
                    echo e($selectionError);
                    return;
                }
            }
            try {
            (new \App\Services\OfferBlockEditSaveService())->handle($pdo, $offerId, $blockInstanceId, $block, $offerCustomerIdForBlock);
            } catch (\App\Services\OfferSwapFeeValidationException $exception) {
                $swapFeeError = $exception->getMessage();
                http_response_code(422);
            } catch (\App\Services\FtlPriceListValidationException $exception) {
                $ftlPriceListError = $exception->getMessage();
                http_response_code(422);
            } catch (\App\Services\SpecialTransportValidationException $exception) {
                $specialTransportError = $exception->getMessage();
                $specialTransportErrorField = $exception->field();
                http_response_code(422);
            } catch (\DomainException $exception) {
                if (\App\Services\OfferBlockEditorRegistry::kind($block) !== 'intermodal_route') { throw $exception; }
                $intermodalError = $exception->getMessage();
                http_response_code(422);
            }
        }

        $blockData = \App\Services\OfferBlockDataService::instanceData($block);
        [$block, $blockData] = \App\Services\OfferSvsProhibitedCustomerService::editorValues($block, $blockData);
        [$block, $blockData] = \App\Services\OfferLvsProhibitedCustomerService::editorValues($block, $blockData);
        if (\App\Services\OfferSwapFeeService::applies($block)) {
            // Nutzerauftrag 11.11.2026: Tauschgebühren-Zeilen; das Textfeld zeigt nur den Freitext.
            $swapFeeState = isset($swapFeeError)
                ? ['rows' => array_values(array_filter((array)($_POST['swap_fees'] ?? []), 'is_array')), 'text' => (string)($_POST['content'] ?? ''), 'suggested' => false]
                : \App\Services\OfferSwapFeeService::editorStateForBlock($block);
            $block['content'] = $swapFeeState['text'];
            $swapFeeCatalog = \App\Services\OfferSwapFeeService::catalog($pdo);
            if (isset($swapFeeError)) {
                foreach (['title', 'edit_status'] as $field) {
                    if (isset($_POST[$field]) && is_string($_POST[$field])) $block[$field] = $_POST[$field];
                }
                foreach (['page_break_mode', 'text_align'] as $field) {
                    if (isset($_POST[$field]) && is_string($_POST[$field])) $blockData[$field] = $_POST[$field];
                }
            }
        }

        if (isset($specialTransportError)) {
            // Eingaben nach einem Prüfungsfehler erhalten (globale Pflichtfeldregel 20.10.2026).
            foreach (['content', 'title', 'edit_status'] as $field) {
                if (isset($_POST[$field]) && is_string($_POST[$field])) $block[$field] = $_POST[$field];
            }
            foreach (['post_content', 'page_break_mode', 'text_align'] as $field) {
                if (isset($_POST[$field]) && is_string($_POST[$field])) $blockData[$field] = $_POST[$field];
            }
            $specialTransportData = \App\Services\SpecialTransportOfferService::formDataFromPost($_POST);
        }

        if (isset($ftlPriceListError)) {
            $ftlPriceListRevision = \App\Services\FtlPriceListWriteService::revision($block);
            foreach (['content', 'title', 'edit_status'] as $field) {
                if (isset($_POST[$field]) && is_string($_POST[$field])) $block[$field] = $_POST[$field];
            }
            foreach (['post_content', 'page_break_mode', 'text_align'] as $field) {
                if (isset($_POST[$field]) && is_string($_POST[$field])) $blockData[$field] = $_POST[$field];
            }
            $blockData['ftl_price_list'] = [
                'loading_place'=>is_string($_POST['ftl_loading_place'] ?? null) ? $_POST['ftl_loading_place'] : '',
                'source'=>is_string($_POST['ftl_price_source'] ?? null) ? $_POST['ftl_price_source'] : '',
                'rows'=>[],
            ];
        }
        $isFreightBlock = \App\Services\OfferBlockEditorRegistry::isFreightMatrix($block);
        $freightMatrixPicker = [
            'ready' => false,
            'sets' => [],
            'country_options' => [],
            'zone_model_options' => [],
            'pallet_options' => [],
            'weight_options' => [],
            'selected_country' => '',
            'selected_zone_model' => '',
            'selected_pallet' => '',
            'selected_set_id' => 0,
        ];
        if ($isFreightBlock && \App\Services\FreightMatrixCatalogService::tariffReady()) {
            try {
                $recipientCountry = \App\Services\OfferLogisticsContextService::recipientCountryForFreightBlock((int)$offerId, (int)$blockInstanceId);
                $freightSets = $pdo->query('SELECT s.*, '.\App\Services\FreightMatrixOwnership::zoneSelect($pdo).', zm.sort_order AS zone_model_sort_order FROM freight_tariff_sets s LEFT JOIN freight_zone_models zm ON zm.id=s.zone_model_id WHERE s.is_active=1'.\App\Tenancy\LegacyOfferResourceFilter::scope($pdo, 'tariff', 's').' ORDER BY s.is_default DESC, s.country_code, zm.sort_order, zm.name, s.pallet_type_name, s.max_weight_from_kg, s.max_weight_to_kg, s.name')->fetchAll();
                $freightSets = \App\Services\OfferLogisticsContextService::filterFreightSetsByDestinationCountry($freightSets, $recipientCountry);
                // Further tenants choose only tariff sets owned by or granted to them (the tenant PDF requires it).
                if (($resourceTenant = \App\Tenancy\LegacyOfferTenantGate::tenant()) !== null) { $freightSets = (new \App\Tenancy\TenantOfferResources($pdo))->filter($resourceTenant, 'tariff', $freightSets); }
                $countryOptions = [];
                foreach ($freightSets as $set) {
                    $country = strtoupper(trim((string)($set['country_code'] ?? '')));
                    if ($country === '') { $country = 'AT'; }
                    $countryOptions[$country] = $country;
                }

                $selectedSetId = (int)($_GET['tariff_set_id'] ?? 0);
                $hasMatrixFilterInput = array_key_exists('country_code', $_GET) || array_key_exists('zone_model_id', $_GET) || array_key_exists('pallet_type_code', $_GET);
                if ($selectedSetId <= 0 && !$hasMatrixFilterInput && $blockInstanceId > 0) {
                    try {
                        $storedData = \App\Services\OfferBlockDataService::instanceData(['data_json' => (string)($block['data_json'] ?? '')]);
                        $selectedSetId = (int)($storedData['freight_tariff_set_id'] ?? $storedData['tariff_set_id'] ?? 0);
                    } catch (Throwable) {}
                }

                $selectedCountry = strtoupper(trim((string)($_GET['country_code'] ?? '')));
                $selectedZoneModel = trim((string)($_GET['zone_model_id'] ?? ''));
                $selectedPallet = trim((string)($_GET['pallet_type_code'] ?? ''));

                if ($selectedSetId > 0) {
                    foreach ($freightSets as $set) {
                        if ((int)$set['id'] === $selectedSetId) {
                            $selectedCountry = strtoupper(trim((string)($set['country_code'] ?? $selectedCountry)));
                            $selectedZoneModel = (string)($set['zone_model_id'] ?? $selectedZoneModel);
                            $selectedPallet = \App\Services\FreightMatrixCatalogService::loadingUnitCode($set);
                            break;
                        }
                    }
                }

                if ($recipientCountry !== '' && isset($countryOptions[$recipientCountry])) { $selectedCountry = $recipientCountry; }
                if ($selectedCountry === '' || !isset($countryOptions[$selectedCountry])) { $selectedCountry = (string)array_key_first($countryOptions); }

                $zoneModelOptions = [];
                foreach ($freightSets as $set) {
                    $country = strtoupper(trim((string)($set['country_code'] ?? '')));
                    if ($country === '') { $country = 'AT'; }
                    if ($selectedCountry !== '' && $country !== $selectedCountry) { continue; }
                    $zoneModelId = (string)($set['zone_model_id'] ?? '');
                    if ($zoneModelId === '') { $zoneModelId = '0'; }
                    $zoneModelOptions[$zoneModelId] = \App\Services\FreightMatrixCatalogService::zoneModelLabel($set);
                }
                if ($selectedZoneModel === '' || !isset($zoneModelOptions[$selectedZoneModel])) { $selectedZoneModel = (string)array_key_first($zoneModelOptions); }

                $palletOptions = [];
                foreach ($freightSets as $set) {
                    $country = strtoupper(trim((string)($set['country_code'] ?? '')));
                    if ($country === '') { $country = 'AT'; }
                    $zoneModelId = (string)($set['zone_model_id'] ?? '');
                    if ($zoneModelId === '') { $zoneModelId = '0'; }
                    if ($selectedCountry !== '' && $country !== $selectedCountry) { continue; }
                    if ($selectedZoneModel !== '' && $zoneModelId !== $selectedZoneModel) { continue; }
                    $palletCode = \App\Services\FreightMatrixCatalogService::loadingUnitCode($set);
                    if ($palletCode === '') { $palletCode = 'default'; }
                    $palletLabel = \App\Services\FreightMatrixCatalogService::loadingUnitLabel($set);
                    $palletOptions[$palletCode] = $palletLabel;
                }
                if ($selectedPallet === '' || !isset($palletOptions[$selectedPallet])) { $selectedPallet = (string)array_key_first($palletOptions); }

                $weightOptions = [];
                foreach ($freightSets as $set) {
                    $country = strtoupper(trim((string)($set['country_code'] ?? '')));
                    if ($country === '') { $country = 'AT'; }
                    $zoneModelId = (string)($set['zone_model_id'] ?? '');
                    if ($zoneModelId === '') { $zoneModelId = '0'; }
                    $palletCode = \App\Services\FreightMatrixCatalogService::loadingUnitCode($set);
                    if ($palletCode === '') { $palletCode = 'default'; }
                    if ($country !== $selectedCountry || $zoneModelId !== $selectedZoneModel || $palletCode !== $selectedPallet) { continue; }
                    $label = trim((string)($set['name'] ?? 'Matrix'));
                    $from = $set['max_weight_from_kg'] ?? null;
                    $to = $set['max_weight_to_kg'] ?? ($set['max_weight_kg'] ?? null);
                    if ($from !== null || $to !== null) {
                        $label .= ' · ';
                        if ($from !== null && $from !== '') { $label .= number_format((float)$from, 0, ',', '.').'–'; }
                        $label .= ($to !== null && $to !== '') ? number_format((float)$to, 0, ',', '.').' kg' : 'offen';
                    }
                    $weightOptions[(int)$set['id']] = $label;
                }
                if ($selectedSetId <= 0 || !isset($weightOptions[$selectedSetId])) { $selectedSetId = (int)array_key_first($weightOptions); }
                $freightMatrixPicker = [
                    'ready' => (bool)$freightSets,
                    'sets' => $freightSets,
                    'country_options' => $countryOptions,
                    'zone_model_options' => $zoneModelOptions,
                    'pallet_options' => $palletOptions,
                    'weight_options' => $weightOptions,
                    'selected_country' => $selectedCountry,
                    'selected_zone_model' => $selectedZoneModel,
                    'selected_pallet' => $selectedPallet,
                    'selected_set_id' => $selectedSetId,
                ];
            } catch (Throwable $e) {
                $freightMatrixPicker['error'] = $e->getMessage();
            }
        }

        $navStmt = $pdo->prepare('SELECT id, display_number, document_sort_order, sort_order FROM offer_block_instances WHERE offer_id=:offer_id AND is_enabled=1');
        $navStmt->execute([':offer_id'=>$offerId]);
        $navBlocks = \App\Services\OfferBlockOrderingService::sortInstances($navStmt->fetchAll());
        $prevId = 0;
        $nextId = 0;
        foreach ($navBlocks as $navIndex => $navBlock) {
            if ((int)($navBlock['id'] ?? 0) === $blockInstanceId) {
                $prevId = isset($navBlocks[$navIndex - 1]) ? (int)$navBlocks[$navIndex - 1]['id'] : 0;
                $nextId = isset($navBlocks[$navIndex + 1]) ? (int)$navBlocks[$navIndex + 1]['id'] : 0;
                break;
            }
        }

        $editorKind = \App\Services\OfferBlockEditorRegistry::kind($block);
        $intermodalConnections = [];
        $intermodalTerminals = [];
        $intermodalCustomerAddresses = [];
        $intermodalCustomerAddressError = '';
        $intermodalEquipment = [];
        $intermodalIncludedCatalog = [];
        $intermodalRelationDefaults = [];
        $intermodalCatalogRelations = [];
        if ($editorKind === 'intermodal_route') {
            // Vorschau „Mögliche Relationen“: aktueller Katalogstand, Übernahme erst beim Speichern (25.11.2026).
            $intermodalCatalogRelations = \App\Services\IntermodalTerminalRelationCatalog::snapshot($pdo);
            $intermodalTerminals = \App\Services\IntermodalQuickEntryService::terminals($pdo);
            $intermodalEquipment = \App\Services\LoadEquipmentCatalogService::optionsForCategory($pdo, 'rail_intermodal');
            $intermodalIncludedCatalog = \App\Services\IntermodalIncludedServiceCatalog::rows($pdo);
            // Vorbelegung neuer Relationen aus der aktuellen Bausteinvorlage (Bausteinpflege).
            $intermodalLibraryDefaults = json_decode((string)($block['library_default_data_json'] ?? ''), true);
            $intermodalRelationDefaults = is_array($intermodalLibraryDefaults['intermodal_defaults'] ?? null) ? $intermodalLibraryDefaults['intermodal_defaults'] : [];
            if (isset($intermodalError)) {
                $blockData['intermodal'] = \App\Services\IntermodalBlockService::formData($blockData['intermodal'] ?? $blockData, $_POST);
            }
        }

        if ($editorKind === 'freight_spot') {
            $defaultTrailerName = (new \App\Services\TransportVehicleService($pdo))->defaultTrailerName();
            $loadingUnits = \App\Services\LoadEquipmentCatalogService::labels($pdo);
            // Paket C-II-b2 (W1/W5): tenant dispatchers, selectable with the right "Preisanfrage stellen".
            $spotDispatcherClosed = !\App\Tenancy\TenantPriceRequestAccess::display('create');
            $spotDispatcherUsers = $spotDispatcherClosed ? [] : \App\Services\SpotPriceRequestService::dispatcherUsers($pdo);
            $selectedSpotDispatcherUserId = (int)($blockData['spot_dispatcher_user_id'] ?? 0);
            if ($selectedSpotDispatcherUserId <= 0) {
                $selectedSpotDispatcherUserId = \App\Services\OfferSpotDispatcherService::userId($pdo, (int)$offerId);
            }
        }
        $seaCustomerAddresses = [];
        $seaFreightCatalogs = [];
        if ($editorKind === 'sea_freight' && $offerCustomerIdForBlock > 0) {
            try {
                $seaCustomerAddresses = \App\Services\SpotPriceRequestService::customerMasterAddresses($pdo, $offerCustomerIdForBlock);
            } catch (Throwable $e) {
                error_log('Sea freight customer address lookup failed for offer '.$offerId.': '.$e->getMessage());
            }
        }
        if ($editorKind === 'sea_freight') {
            $seaFreightCatalogs = \App\Services\SeaFreightOfferService::catalogsForBlockInstance($block);
            $seaFreightCatalogs['load_equipment_options'] = \App\Services\LoadEquipmentCatalogService::optionsForCategory($pdo, 'sea_freight');
        }
        $textTemplates = \App\Services\OfferTextTemplateService::forBlock((int)($block['block_id'] ?? 0), (string)($block['sector_code'] ?? ''));
        if (($resourceTenant = \App\Tenancy\LegacyOfferTenantGate::tenant()) !== null) { $textTemplates = (new \App\Tenancy\TenantOfferResources($pdo))->filter($resourceTenant, 'text_template', $textTemplates); }
        $globalVariables = [];
        try {
            if (\App\Services\OfferTextVariableService::globalVariablesReady()) {
                $globalVariables = $pdo->query('SELECT variable_key, label FROM global_text_variables WHERE is_active=1 ORDER BY sort_order, variable_key')->fetchAll();
            }
        } catch (Throwable) {}

        $sentEditOverride = \App\Http\OfferEditAccess::confirmed($_GET, $_POST);
        $countryOptions = \App\Services\CountryCatalogService::options($pdo);
        $serviceOptionsForm = $editorKind === 'service_options' ? \App\Services\OfferServiceOptionsService::formData($blockData['service_options'] ?? [], 'service', $block, $blockData) : [];
        $eligibleLogisticsBlocks = $editorKind === 'logistics_group' ? \App\Services\OfferBlockEditSupplementService::logisticsChildren($pdo, (int)$offerId, (int)$blockInstanceId) : [];
        $eligibleContactBlocks = $editorKind === 'contact_group' ? \App\Services\OfferBlockEditSupplementService::contactChildren($pdo, (int)$offerId, (int)$blockInstanceId) : [];
        $seaOfferValidUntil = $editorKind === 'sea_freight' ? \App\Services\SeaFreightOfferService::validUntilForOffer($pdo, (int)$offerId) : '';
        $svsReady = ($block['block_code'] ?? '') === 'surcharge.svs' && \App\Services\OfferModuleReadinessService::insuranceScale($pdo);
        $svsRows = $svsReady ? \App\Services\OfferBlockEditSupplementService::insuranceRows($pdo) : [];
        $positionParts = \App\Services\OfferBlockEditSupplementService::position($pdo, $block, (int)$offerId);
        if ($isFreightBlock && isset($_GET['matrix_check'])) { extract(\App\Services\OfferBlockEditSupplementService::check($pdo, $freightMatrixPicker), EXTR_OVERWRITE); }
        if ($isFreightBlock && isset($_GET['matrix_preview'])) { extract(\App\Services\OfferBlockEditSupplementService::preview($pdo, (int)($freightMatrixPicker['selected_set_id'] ?? 0)), EXTR_OVERWRITE); }
        $offerPdfOpenAllowed = \App\Tenancy\OfferPdfOpenVisibility::allowed($pdo, (int)$offerId);
        echo (new \App\Views\ViewRenderer())->render('offers/block-edit', get_defined_vars());
        exit;
    }

    public function trash(): string
    {
        \require_login();
        Auth::requirePermission('offers.view');
        Auth::requirePermission(\App\Auth\TrashPermission::OFFERS);
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        OfferVisibilitySchemaService::ensure($pdo);

        $q = trim((string)($_GET['q'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));
        $statusOptions = \App\Services\OfferStatusService::options($pdo);
        $total = OfferTrashService::count($pdo, $q, $status);
        $pagination = \App\Services\PaginationService::state($_GET, $total, 25);
        $offers = OfferTrashService::forPage($pdo, $q, $status, (int)$pagination['per_page'], (int)$pagination['offset']);
        $statusColors = \App\Services\OfferStatusColorService::load($pdo);
        foreach ($offers as &$offer) {
            $offer['status_html'] = \App\Views\OfferStatusRenderer::badge((string)$offer['status'], $statusOptions, colors: $statusColors);
            $offer['trash_badge_html'] = OfferTrashRenderer::badge($offer);
        }
        unset($offer);

        return $this->render('offers/trash', [
            'q' => $q,
            'status' => $status,
            'statusOptions' => $statusOptions,
            'offers' => $offers,
            'hidden' => isset($_GET['hidden']),
            'csrfField' => \csrf_field(),
            'paginationTopHtml' => \App\Views\PaginationRenderer::render($_GET, (string)($_SERVER['REQUEST_URI'] ?? ''), $pagination),
            'paginationBottomHtml' => \App\Views\PaginationRenderer::render($_GET, (string)($_SERVER['REQUEST_URI'] ?? ''), $pagination),
            'pagination' => $pagination,
        ]);
    }

    public function priceRequests(): string
    {
        \require_login();
        Auth::requirePermission('offers.view');
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        \App\Services\SpotPriceRequestSchemaService::schemaEnsure($pdo);
        \App\Tenancy\TenantPriceRequestAccess::guard('view');

        $status = trim((string)($_GET['status'] ?? ''));
        $typeRaw = strtolower(trim((string)($_GET['type'] ?? '')));
        $type = in_array($typeRaw, ['ltl', 'piecegut', 'ftl', 'stueckgut', 'stückgut', 'sg'], true)
            ? \App\Services\SpotPriceRequestService::typeNormalize($typeRaw)
            : '';
        $search = trim((string)($_GET['q'] ?? ''));
        $where = [];
        $params = [];
        if ($status !== '' && isset(\App\Services\SpotPriceRequestService::statuses()[$status])) {
            $where[] = 'spr.status_code=:status';
            $params[':status'] = $status;
        }
        if (in_array($type, ['ltl', 'piecegut', 'ftl'], true)) {
            $where[] = 'spr.request_type=:type';
            $params[':type'] = $type;
        }
        if ($search !== '') {
            $where[] = '(spr.title LIKE :q OR o.offer_number LIKE :q OR o.title LIKE :q OR c_offer.name LIKE :q OR c_direct.name LIKE :q OR spr.data_json LIKE :q)';
            $params[':q'] = '%'.$search.'%';
        }

        $sql = 'SELECT spr.*, o.offer_number, o.title AS offer_title, COALESCE(c_direct.name,c_offer.name) AS customer_name, u.name AS created_by_name, lu.name AS locked_by_name, GROUP_CONCAT(DISTINCT du.name ORDER BY du.name SEPARATOR ", ") AS dispatcher_names FROM spot_price_requests spr LEFT JOIN offers o ON o.id=spr.offer_id LEFT JOIN customers c_offer ON c_offer.id=o.customer_id LEFT JOIN customers c_direct ON c_direct.id=spr.customer_id LEFT JOIN users u ON u.id=spr.created_by LEFT JOIN users lu ON lu.id=spr.locked_by LEFT JOIN spot_price_request_dispatchers d ON d.request_id=spr.id LEFT JOIN users du ON du.id=d.user_id';
        if ($where) {
            $sql .= ' WHERE '.implode(' AND ', $where);
        }
        // Paket C-II-b2: only requests of the current tenant (previous path: of the legacy owner).
        $sql .= ($where ? '' : ' WHERE 1=1').\App\Tenancy\TenantPriceRequestAccess::scope($pdo);
        $sql .= ' GROUP BY spr.id ORDER BY FIELD(spr.status_code,"submitted","in_progress","answered","cancelled"), spr.created_at DESC, spr.id DESC LIMIT 300';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $requests = $stmt->fetchAll() ?: [];
        $conversationStatuses = [];
        $conversationStatusLoadError = false;
        try {
            $conversationStatuses = (new \App\Services\PriceRequestConversationService())->statusesForRequests($pdo, array_column($requests, 'id'));
        } catch (Throwable) {
            $conversationStatusLoadError = true;
            error_log('Price request overview conversation status load failed.');
        }

        return $this->render('offers/price-requests', [
            'status' => $status,
            'type' => $type,
            'search' => $search,
            'statusOptions' => \App\Services\SpotPriceRequestService::statuses(),
            'requests' => $requests,
            'conversationStatuses' => $conversationStatuses,
            'conversationStatusLoadError' => $conversationStatusLoadError,
        ]);
    }

    public function priceRequestCreate(): void
    {
        (new OfferPriceRequestService())->createPage();
    }

    public function priceRequestEdit(): void
    {
        (new OfferPriceRequestService())->edit();
    }

    public function priceRequestShow(): void
    {
        (new OfferPriceRequestService())->show();
    }

    public function priceRequestReject(): void
    {
        (new OfferPriceRequestService())->reject();
    }

    public function priceRequestSearchForSpot(): void
    {
        (new OfferPriceRequestService())->searchForSpot();
    }

    public function index(): string
    {
        \require_login();
        Auth::requirePermission('offers.view');
        \App\Http\OfferModuleAccess::requireReady();
        return $this->render('offers/index', (new \App\Services\OfferListPageService())->data(
            Database::pdo(), $_GET, \current_user_id(), Auth::user() ?: []
        ));
    }

    public function cooperations(): string
    {
        \require_login();
        Auth::requirePermission('offers.view');
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        \App\Services\CooperationSchemaService::ensure($pdo);

        $q = trim((string)($_GET['q'] ?? ''));
        $total = \App\Services\CooperationAgreementService::count($pdo, $q);
        $pagination = \App\Services\PaginationService::state($_GET, $total, 25);
        $agreements = \App\Services\CooperationAgreementService::forPage($pdo, $q, (int)$pagination['per_page'], (int)$pagination['offset']);

        return $this->render('offers/cooperations', [
            'q' => $q,
            'agreements' => $agreements,
            'total' => $total,
            'pagination' => $pagination,
            'canDeleteCooperations' => Auth::can('offers.edit'),
        ]);
    }
    private function cloneOffer(string $path): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); $pdo=Database::pdo(); \App\Services\OfferApprovalSchemaService::ensure($pdo);
        $sourceId=(int)($_GET['source_id'] ?? $_POST['source_id'] ?? 0);
        if ($sourceId <= 0) { http_response_code(400); exit('source_id fehlt'); }
        try {
            $newId = \App\Services\OfferCloneService::create($pdo, $sourceId, current_user_id(), $path === '/system/offers/duplicate' ? 'duplicate' : 'version');
            redirect('/system/offers/edit?id='.$newId.'&saved=1');
        } catch (Throwable $e) {
            $message = $e->getMessage();
            echo $this->render('offers/clone-error', get_defined_vars());
            exit;
        }
    }

}
