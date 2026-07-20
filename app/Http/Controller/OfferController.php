<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;

final class OfferController extends AbstractController
{
    public function show(): void
    {
        \wenzel_offer_show_page_dispatch();
    }

    public function approval(): void
    {
        \wenzel_offer_approval_page_dispatch();
    }

    public function pdf(): void
    {
        \wenzel_offer_pdf_dispatch();
    }

    public function pdfArchives(): string
    {
        \require_login();
        Auth::requirePermission('offers.view');
        \require_offers_ready();
        $pdo = Database::pdo();
        \wenzel_offer_approval_schema_ensure($pdo);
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
            $archives = \wenzel_offer_pdf_archives($pdo, $offerId);
        } catch (\Throwable $e) {
            return $this->render('offers/pdf-archives', ['error' => $e->getMessage()]);
        }

        $statusOptions = \wenzel_offer_status_options($pdo);
        $statusKey = \wenzel_offer_status_key((string)($offer['status'] ?? 'draft'));

        return $this->render('offers/pdf-archives', [
            'error' => '',
            'offerId' => $offerId,
            'offer' => $offer,
            'archives' => $archives,
            'statusOptions' => $statusOptions,
            'statusLabel' => $statusOptions[$statusKey] ?? $statusKey,
            'approvalMeta' => \wenzel_offer_approval_status_meta(\wenzel_offer_approval_status($offer)),
        ]);
    }

    public function downloadLog(): void
    {
        \wenzel_offer_download_log_page_dispatch();
    }

    public function documents(): void
    {
        \wenzel_offer_documents_dispatch();
    }

    public function sendMail(): void
    {
        \wenzel_offer_send_mail_page_dispatch('/admin/offers/send-mail');
    }

    public function sendLinkMail(): void
    {
        \wenzel_offer_send_mail_page_dispatch('/admin/offers/send-link-mail');
    }

    public function freightPdfCheck(): void
    {
        \wenzel_offer_freight_pdf_check_dispatch();
    }

    public function loadBlockCheck(): void
    {
        \wenzel_offer_load_block_check_dispatch();
    }

    public function contactAsset(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $type = (string)($_GET['type'] ?? '');
        if ($id <= 0 || !in_array($type, ['photo', 'signature'], true)) { http_response_code(404); return; }
        $field = $type === 'signature' ? 'signature_svg_path' : 'photo_path';
        try {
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
            header('Content-Type: '.$mime);
            readfile($file);
        } catch (\Throwable) { http_response_code(404); }
    }

    public function blocksFinishAll(): void
    {
        \require_offers_ready(); \csrf_check(); $pdo=Database::pdo();
        $offerId=(int)($_POST['offer_id'] ?? 0);
        $offerStmt=$pdo->prepare('SELECT * FROM offers WHERE id=:id LIMIT 1'); $offerStmt->execute([':id'=>$offerId]); $offer=$offerStmt->fetch();
        if(!$offer){http_response_code(404); echo 'Angebot nicht gefunden'; return;}
        if(\wenzel_offer_status_is_edit_locked((string)($offer['status'] ?? 'draft')) || \wenzel_offer_sent_edit_is_locked($offer)){\redirect('/admin/offers/show?id='.$offerId.'&blocks_finish_error=locked');}
        if(!\db_table_exists($pdo,'offer_block_instances') || !\db_column_exists('offer_block_instances','edit_status')){\redirect('/admin/offers/show?id='.$offerId.'&blocks_finish_error=schema');}
        $stmt=$pdo->prepare('UPDATE offer_block_instances SET edit_status="complete",updated_by=:updated_by,updated_at=NOW() WHERE offer_id=:offer_id AND is_enabled=1 AND COALESCE(edit_status,"open")<>"complete"');
        $stmt->execute([':offer_id'=>$offerId, ':updated_by'=>(int)(\current_user_id() ?: 0) ?: null]);
        $changed=(int)$stmt->rowCount();
        Audit::log('offer.blocks.finished_all',\current_user_id(),'offer',(string)$offerId,['changed'=>$changed]);
        \redirect('/admin/offers/show?id='.$offerId.'&blocks_finished='.$changed.'#offer-blocks');
    }

    public function customerInternalNote(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $empty=['ok'=>false,'note'=>'','customer_name'=>''];
        $customerId=(int)($_GET['customer_id'] ?? 0);
        if($customerId<=0){echo json_encode($empty, JSON_UNESCAPED_UNICODE); return;}
        try {
            $stmt=Database::pdo()->prepare('SELECT id,name,main_customer_number,internal_note FROM customers WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$customerId]); $row=$stmt->fetch();
            if(!$row){echo json_encode($empty, JSON_UNESCAPED_UNICODE); return;}
            $note=trim(\editorjs_plain_text((string)($row['internal_note'] ?? '')));
            echo json_encode(['ok'=>true,'customer_id'=>(int)$row['id'],'customer_name'=>(string)($row['name'] ?? ''),'customer_number'=>(string)($row['main_customer_number'] ?? ''),'note'=>$note,'has_note'=>$note!==''], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        } catch(\Throwable) { http_response_code(500); echo json_encode($empty+['error'=>'note_lookup_failed'], JSON_UNESCAPED_UNICODE); }
    }

    public function priceRequestUnlock(): void
    {
        \require_offers_ready(); \csrf_check(); $pdo=Database::pdo(); \wenzel_spot_price_request_schema_ensure($pdo);
        $id=(int)($_POST['id'] ?? 0); $request=\wenzel_spot_price_request_full($pdo,$id);
        if(!$request){\redirect('/admin/offers/price-requests');}
        $result=\wenzel_spot_price_request_release_lock($pdo,$id,$request) ? 'unlocked=1' : 'unlock_denied=1';
        \redirect('/admin/offers/price-requests/show?id='.$id.'&'.$result);
    }

    public function customerSearch(): void { \wenzel_offer_customer_search_dispatch(); }
    public function contactSearch(): void { \wenzel_offer_contact_search_dispatch(); }
    public function addressSearch(): void { \wenzel_offer_address_search_dispatch(); }
    public function statusUpdate(): void { \wenzel_offer_status_update_dispatch(); }
    public function approvalRequest(): void { $this->handleApprovalAction('request'); }
    public function approvalApprove(): void { $this->handleApprovalAction('approve'); }
    public function approvalReject(): void { $this->handleApprovalAction('reject'); }
    public function duplicate(): void { \wenzel_offer_clone_dispatch('/admin/offers/duplicate'); }
    public function createVersion(): void { \wenzel_offer_clone_dispatch('/admin/offers/create-version'); }
    public function hide(): void { \wenzel_offer_hide_dispatch(); }
    public function restore(): void { \wenzel_offer_restore_dispatch(); }
    public function commentCreate(): void { \wenzel_offer_comment_create_dispatch(); }
    public function noteCreate(): void { \wenzel_offer_note_create_dispatch(); }
    public function loadBlockGroup(): void { \wenzel_offer_load_block_group_dispatch(); }
    public function loadBlock(): void { \wenzel_offer_load_block_dispatch(); }
    public function ensureDefaultBlocks(): void { \wenzel_offer_ensure_default_blocks_dispatch(); }
    public function removeBlock(): void { \wenzel_offer_remove_block_dispatch(); }
    public function clearBlocks(): void { \wenzel_offer_clear_blocks_dispatch(); }
    public function renumberBlocks(): void { \wenzel_offer_renumber_blocks_dispatch(); }
    public function moveBlock(): void { \wenzel_offer_move_block_dispatch(); }
    public function loadBlockTemplate(): void { \wenzel_offer_load_block_template_dispatch(); }
    public function sourceMailAttach(): void { \wenzel_offer_source_mail_attach_dispatch(); }
    public function sourceMailDownload(): void { \wenzel_offer_source_mail_download_dispatch(); }
    public function pdfDownload(): void { \wenzel_offer_pdf_download_dispatch(); }
    public function pdfArchiveDownload(): void { \wenzel_offer_pdf_archive_download_dispatch(); }
    public function priceRequestCreateSave(): void { \wenzel_offer_price_request_create_save_dispatch(); }
    public function priceRequestCustomerMasterAddress(): void { \wenzel_offer_price_request_customer_master_address_dispatch(); }
    public function priceRequestUpdate(): void { \wenzel_offer_price_request_update_dispatch(); }
    public function priceRequestRespond(): void { \wenzel_offer_price_request_respond_dispatch(); }
    public function priceRequestDelete(): void { \wenzel_offer_price_request_delete_dispatch(); }
    public function priceRequestApplyToSpotBlock(): void { \wenzel_offer_price_request_apply_to_spot_block_dispatch(); }

    public function cooperationCreate(): void
    {
        \wenzel_offer_cooperation_create_page_dispatch();
    }

    private function handleApprovalAction(string $action): void
    {
        \require_offers_ready(); \csrf_check(); $pdo=Database::pdo(); \wenzel_offer_approval_schema_ensure($pdo);
        $offerId=(int)($_POST['offer_id'] ?? 0);
        if($offerId<=0){http_response_code(400);echo 'offer_id fehlt';return;}
        $note=\wenzel_approval_note_plain((string)($_POST['approval_note'] ?? ''));
        try {
            if($action==='request'){
                $responsible=(int)($_POST['responsible_contact_id'] ?? 0);
                if($responsible<=0){\redirect('/admin/offers/approval?id='.$offerId.'&approval_error=responsible');}
                $userId=\current_user_id();
                $stmt=$pdo->prepare('UPDATE offers SET status=IF(status IN ("accepted","rejected","expired","cancelled","archived"),status,"approval_pending"),approval_status="requested",approval_responsible_contact_id=:rid,approval_requested_by=:requested_by,approval_requested_at=NOW(),approval_decided_by=NULL,approval_decided_at=NULL,approval_note=:note,updated_by=:updated_by,updated_at=NOW() WHERE id=:id');
                $stmt->execute([':rid'=>$responsible,':requested_by'=>$userId,':note'=>$note,':updated_by'=>$userId,':id'=>$offerId]);
                $mail=\wenzel_offer_approval_request_mail($pdo,$offerId,$responsible,$note);
                $logNote=$mail['ok']?$note:trim($note."\n\nMailversand Fehler: ".(string)$mail['error']);
                \wenzel_offer_approval_log($pdo,$offerId,'requested',$responsible,$logNote);
                Audit::log('offer.approval.requested',$userId,'offer',(string)$offerId,['responsible_contact_id'=>$responsible,'mail_sent'=>$mail['ok'],'mail_error'=>$mail['error'] ?? '']);
                \redirect('/admin/offers/approval?id='.$offerId.'&approval_requested=1'.($mail['ok']?'&approval_mail_sent=1':'&approval_mail_error=1'));
            }
            if($action==='approve'){
                $userId=\current_user_id();
                $stmt=$pdo->prepare('UPDATE offers SET status="approved",approval_status="approved",approval_decided_by=:decided_by,approval_decided_at=NOW(),approval_note=:note,updated_by=:updated_by,updated_at=NOW() WHERE id=:id AND COALESCE(approval_status,"")<>"approved"');
                $stmt->execute([':decided_by'=>$userId,':note'=>$note,':updated_by'=>$userId,':id'=>$offerId]);
                if($stmt->rowCount()<1){\redirect('/admin/offers/approval?id='.$offerId.'&approval_already_approved=1');}
                $archiveError='';try{\wenzel_offer_archive_pdf_snapshot($pdo,$offerId,'approved');}catch(\Throwable $e){$archiveError=$e->getMessage();error_log('Offer approval PDF archive failed: '.$archiveError);}
                $mail=\wenzel_offer_approval_granted_mail($pdo,$offerId,$note);
                $logNote=$mail['ok']?$note:trim($note."\n\nBenachrichtigung Fehler: ".(string)$mail['error']);
                \wenzel_offer_approval_log($pdo,$offerId,'approved',null,$logNote);
                Audit::log('offer.approval.approved',$userId,'offer',(string)$offerId,['notification_sent'=>$mail['ok'],'notification_to'=>$mail['to'] ?? '','notification_cc'=>$mail['cc'] ?? '','notification_recipients'=>$mail['recipients'] ?? [],'notification_error'=>$mail['error'] ?? '']);
                \redirect('/admin/offers/approval?id='.$offerId.'&approval_approved=1'.($mail['ok']?'&approval_notice_sent=1':'&approval_notice_error=1').($archiveError!==''?'&pdf_archive_error=1':'&pdf_archived=1'));
            }
            $userId=\current_user_id();
            $stmt=$pdo->prepare('UPDATE offers SET status=IF(status="approval_pending","review",status),approval_status="rejected",approval_decided_by=:decided_by,approval_decided_at=NOW(),approval_note=:note,updated_by=:updated_by,updated_at=NOW() WHERE id=:id');
            $stmt->execute([':decided_by'=>$userId,':note'=>$note,':updated_by'=>$userId,':id'=>$offerId]);
            \wenzel_offer_approval_log($pdo,$offerId,'rejected',null,$note); Audit::log('offer.approval.rejected',$userId,'offer',(string)$offerId,[]);
            \redirect('/admin/offers/approval?id='.$offerId.'&approval_rejected=1');
        } catch(\Throwable $e) {
            $reference='APPROVAL-'.date('Ymd-His').'-'.substr(hash('sha256',$e->getMessage().microtime(true)),0,8);
            error_log($reference.' '.$e->getMessage()."\n".$e->getTraceAsString());
            \redirect('/admin/offers/approval?id='.$offerId.'&approval_action_error=1&ref='.urlencode($reference));
        }
    }

    public function cooperationPdf(): void
    {
        \require_offers_ready(); $pdo=Database::pdo(); \wenzel_cooperation_schema_ensure($pdo);
        $id=(int)($_GET['id'] ?? 0); $number=trim((string)($_GET['number'] ?? '')); $agreement=null;
        try {
            if($number!==''){$stmt=$pdo->prepare('SELECT * FROM cooperation_agreements WHERE agreement_number=:number LIMIT 1');$stmt->execute([':number'=>$number]);}
            else{$stmt=$pdo->prepare('SELECT * FROM cooperation_agreements WHERE id=:id LIMIT 1');$stmt->execute([':id'=>$id]);}
            $agreement=$stmt->fetch(); if(!$agreement){throw new \RuntimeException('Kooperationsvereinbarung nicht gefunden.');}
            $offer=\wenzel_cooperation_offer($pdo,(int)$agreement['offer_id']); if(!$offer){throw new \RuntimeException('Referenziertes Angebot nicht gefunden.');}
            ob_start(); $rows=\offer_pdf_rows((int)$offer['id']); $settings=\wenzel_cooperation_pdf_settings($agreement,$offer);
            $settings['intro_override_html']=\offer_content_html_for_pdf(trim((string)$agreement['intro_text']),$offer,(int)$offer['id']);
            $letterhead=\branding_asset_path('cooperation_letterhead_pdf') ?: \branding_asset_path('offer_letterhead_pdf');
            if(!class_exists('\\Mpdf\\Mpdf')){throw new \RuntimeException('mPDF ist nicht verfügbar.');}
            $pdf=\render_offer_pdf_mpdf($offer,$rows,$settings,$letterhead); $noise=ob_get_clean();
            if(trim((string)$noise)!==''){error_log('Cooperation PDF pre-output agreement '.$id.': '.substr((string)$noise,0,1200));}
            $filename='kooperationsvereinbarung-'.preg_replace('/[^A-Za-z0-9_-]+/','-',(string)$agreement['agreement_number']).'.pdf';
            \wenzel_pdf_stream_clean($pdf,$filename,true);
        } catch(\Throwable $e) {
            if(ob_get_level()>0){@ob_end_clean();}
            $reference='KV-PDF-'.date('Ymd-His').'-'.substr(sha1($e->getMessage().microtime(true)),0,8);
            error_log($reference.' cooperation pdf failed agreement '.$id.': '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine()."\n".$e->getTraceAsString());
            http_response_code(500); \page_start('Kooperationsvereinbarung nicht verfügbar','Das PDF konnte nicht erzeugt werden.');
            echo '<div class="uk-alert-danger" uk-alert><strong>Kooperationsvereinbarung konnte nicht erzeugt werden.</strong><br>'.\e($e->getMessage()).'<br><span class="w-small">Fehlerreferenz: '.\e($reference).'</span></div>';
            $offerId=isset($agreement['offer_id'])?(int)$agreement['offer_id']:0;
            echo '<p>'.($offerId>0?'<a class="uk-button uk-button-default" href="/admin/offers/show?id='.$offerId.'">Zurück zum Angebot</a> ':'').'<a class="uk-button uk-button-default" href="/admin/offers">Zur Angebotsliste</a></p>'; \page_end();
        }
    }

    public function cooperationDelete(): void
    {
        \require_offers_ready(); \csrf_check(); $pdo=Database::pdo(); \wenzel_cooperation_schema_ensure($pdo);
        $agreementId=(int)($_POST['agreement_id'] ?? 0); $number=trim((string)($_POST['agreement_number'] ?? '')); $returnTo=(string)($_POST['return_to'] ?? 'cooperations');
        try {
            if($agreementId>0){$stmt=$pdo->prepare('SELECT ca.*,o.offer_number FROM cooperation_agreements ca JOIN offers o ON o.id=ca.offer_id WHERE ca.id=:id LIMIT 1');$stmt->execute([':id'=>$agreementId]);}
            elseif($number!==''){$stmt=$pdo->prepare('SELECT ca.*,o.offer_number FROM cooperation_agreements ca JOIN offers o ON o.id=ca.offer_id WHERE ca.agreement_number=:number LIMIT 1');$stmt->execute([':number'=>$number]);}
            else{throw new \RuntimeException('Keine Kooperationsvereinbarung übergeben.');}
            $agreement=$stmt->fetch(); if(!$agreement){throw new \RuntimeException('Kooperationsvereinbarung nicht gefunden.');}
            $offerId=(int)$agreement['offer_id']; $deletedNumber=(string)$agreement['agreement_number'];
            $delete=$pdo->prepare('DELETE FROM cooperation_agreements WHERE id=:id LIMIT 1'); $delete->execute([':id'=>(int)$agreement['id']]);
            if((int)$delete->rowCount()!==1){throw new \RuntimeException('Kooperationsvereinbarung konnte nicht gelöscht werden.');}
            Audit::log('offer.cooperation.deleted',\current_user_id(),'offer',(string)$offerId,['agreement_id'=>(int)$agreement['id'],'agreement_number'=>$deletedNumber,'offer_number'=>(string)($agreement['offer_number'] ?? '')]);
            if($returnTo==='offer'){\redirect('/admin/offers/show?id='.$offerId.'&cooperation_deleted=1&cooperation_number='.rawurlencode($deletedNumber));}
            \redirect('/admin/offers/cooperations?deleted=1&cooperation_number='.rawurlencode($deletedNumber));
        } catch(\Throwable $e) {
            $reference='KV-DELETE-'.date('Ymd-His').'-'.substr(sha1($e->getMessage().microtime(true)),0,8); error_log($reference.' cooperation delete failed: '.$e->getMessage());
            \page_start('Kooperationsvereinbarung löschen','Die Kooperationsvereinbarung konnte nicht gelöscht werden.');
            echo '<div class="uk-alert-danger" uk-alert><strong>Kooperationsvereinbarung konnte nicht gelöscht werden.</strong><br>'.\e($e->getMessage()).'<br><span class="w-small">Fehlerreferenz: '.\e($reference).'</span></div><p><a class="uk-button uk-button-default" href="/admin/offers/cooperations">Zur Übersicht</a></p>'; \page_end();
        }
    }

    public function customerContactCreate(): void
    {
        \require_offers_ready(); \csrf_check(); $pdo=Database::pdo();
        $offerId=(int)($_POST['offer_id'] ?? 0); $customerId=(int)($_POST['customer_id'] ?? 0);
        $hasAddress=\db_column_exists('customer_contacts','customer_address_id'); $addressId=$hasAddress?(int)($_POST['customer_address_id'] ?? 0):0;
        if($customerId<=0){\redirect($offerId?'/admin/offers/edit?id='.$offerId:'/admin/offers/create');}
        if($addressId>0 && !\wenzel_customer_branch_address_is_valid($pdo,$customerId,$addressId)){\redirect($offerId?'/admin/offers/edit?id='.$offerId.'&error=address_invalid':'/admin/offers/create?customer_id='.$customerId.'&error=address_invalid');}
        $data=[':customer_id'=>$customerId,':customer_address_id'=>$addressId?:null,':salutation'=>trim((string)($_POST['salutation'] ?? '')),':title'=>trim((string)($_POST['title'] ?? '')),':first_name'=>trim((string)($_POST['first_name'] ?? '')),':last_name'=>trim((string)($_POST['last_name'] ?? '')),':position'=>trim((string)($_POST['position'] ?? '')),':department'=>trim((string)($_POST['department'] ?? '')),':email'=>trim((string)($_POST['email'] ?? '')),':phone'=>trim((string)($_POST['phone'] ?? '')),':mobile'=>trim((string)($_POST['mobile'] ?? '')),':is_primary'=>isset($_POST['is_primary'])?1:0,':is_offer_contact'=>1,':created_by'=>\current_user_id(),':updated_by'=>\current_user_id()];
        if($hasAddress){$sql='INSERT INTO customer_contacts (customer_id,customer_address_id,salutation,title,first_name,last_name,position,department,email,phone,mobile,is_primary,is_offer_contact,created_by,updated_by,created_at,updated_at) VALUES (:customer_id,:customer_address_id,:salutation,:title,:first_name,:last_name,:position,:department,:email,:phone,:mobile,:is_primary,:is_offer_contact,:created_by,:updated_by,NOW(),NOW())';}
        else{unset($data[':customer_address_id']);$sql='INSERT INTO customer_contacts (customer_id,salutation,title,first_name,last_name,position,department,email,phone,mobile,is_primary,is_offer_contact,created_by,updated_by,created_at,updated_at) VALUES (:customer_id,:salutation,:title,:first_name,:last_name,:position,:department,:email,:phone,:mobile,:is_primary,:is_offer_contact,:created_by,:updated_by,NOW(),NOW())';}
        $pdo->prepare($sql)->execute($data); $contactId=(int)$pdo->lastInsertIdForTable('customer_contacts');
        if($offerId>0){$addressSet=\db_column_exists('offers','customer_address_id')?', customer_address_id=:customer_address_id':'';$params=[':contact_id'=>$contactId,':uid'=>\current_user_id(),':offer_id'=>$offerId];if($addressSet!==''){$params[':customer_address_id']=$addressId?:null;}$pdo->prepare('UPDATE offers SET customer_contact_id=:contact_id'.$addressSet.',updated_by=:uid,updated_at=NOW() WHERE id=:offer_id')->execute($params);\redirect('/admin/offers/edit?id='.$offerId.'&saved=1');}
        \redirect('/admin/offers/create?customer_id='.$customerId.'&customer_contact_id='.$contactId.($addressId>0?'&customer_address_id='.$addressId:''));
    }

    public function sendInternalMail(): void
    {
        \wenzel_offer_send_mail_page_dispatch('/admin/offers/send-internal-mail');
    }

    public function publicPortal(): void
    {
        \wenzel_offer_public_portal_dispatch();
    }

    public function create(): void
    {
        \wenzel_offer_form_dispatch('/admin/offers/create');
    }

    public function edit(): void
    {
        \wenzel_offer_form_dispatch('/admin/offers/edit');
    }

    public function blockEdit(): void
    {
        \wenzel_offer_block_edit_dispatch();
    }

    public function trash(): string
    {
        \require_login();
        Auth::requirePermission('offers.view');
        \require_offers_ready();
        $pdo = Database::pdo();
        \wenzel_offer_visibility_schema_ensure($pdo);

        $q = trim((string)($_GET['q'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));
        $statusOptions = \wenzel_offer_status_options($pdo);
        $where = ['o.hidden_at IS NOT NULL'];
        $params = [];
        if ($q !== '') {
            $like = '%'.$q.'%';
            $where[] = '(o.offer_number LIKE :q_offer OR o.title LIKE :q_title OR o.project_name LIKE :q_project OR c.name LIKE :q_customer OR c.main_customer_number LIKE :q_number)';
            foreach ([':q_offer', ':q_title', ':q_project', ':q_customer', ':q_number'] as $key) {
                $params[$key] = $like;
            }
        }
        if ($status !== '') {
            $where[] = 'o.status=:status';
            $params[':status'] = $status;
        }

        $whereSql = ' WHERE '.implode(' AND ', $where);
        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM offers o JOIN customers c ON c.id=o.customer_id'.$whereSql);
        $countStmt->execute($params);
        $total = (int)($countStmt->fetchColumn() ?: 0);
        $pagination = \wenzel_admin_pagination_state($total, 25);
        $stmt = $pdo->prepare('SELECT o.*, c.name AS customer_name, c.main_customer_number, u.name AS hidden_by_name FROM offers o JOIN customers c ON c.id=o.customer_id LEFT JOIN users u ON u.id=o.hidden_by'.$whereSql.' ORDER BY o.hidden_at DESC, o.id DESC LIMIT '.(int)$pagination['per_page'].' OFFSET '.(int)$pagination['offset']);
        $stmt->execute($params);

        return $this->render('offers/trash', [
            'q' => $q,
            'status' => $status,
            'statusOptions' => $statusOptions,
            'offers' => $stmt->fetchAll() ?: [],
            'pagination' => $pagination,
        ]);
    }

    public function priceRequests(): string
    {
        \require_login();
        Auth::requirePermission('offers.view');
        \require_offers_ready();
        $pdo = Database::pdo();
        \wenzel_spot_price_request_schema_ensure($pdo);

        $status = trim((string)($_GET['status'] ?? ''));
        $typeRaw = strtolower(trim((string)($_GET['type'] ?? '')));
        $type = in_array($typeRaw, ['ltl', 'piecegut', 'ftl', 'stueckgut', 'stückgut', 'sg'], true)
            ? \wenzel_spot_request_type_normalize($typeRaw)
            : '';
        $search = trim((string)($_GET['q'] ?? ''));
        $where = [];
        $params = [];
        if ($status !== '' && isset(\wenzel_spot_request_statuses()[$status])) {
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
        $sql .= ' GROUP BY spr.id ORDER BY FIELD(spr.status_code,"submitted","in_progress","answered","cancelled"), spr.created_at DESC, spr.id DESC LIMIT 300';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $this->render('offers/price-requests', [
            'status' => $status,
            'type' => $type,
            'search' => $search,
            'statusOptions' => \wenzel_spot_request_statuses(),
            'requests' => $stmt->fetchAll() ?: [],
        ]);
    }

    public function priceRequestCreate(): void
    {
        \wenzel_spot_price_request_create_page_dispatch();
    }

    public function priceRequestEdit(): void
    {
        \wenzel_offer_price_request_edit_dispatch();
    }

    public function priceRequestShow(): void
    {
        \wenzel_offer_price_request_show_dispatch();
    }

    public function priceRequestReject(): void
    {
        \wenzel_offer_price_request_reject_dispatch();
    }

    public function priceRequestSearchForSpot(): void
    {
        \wenzel_offer_price_request_search_for_spot_dispatch();
    }

    public function index(): string
    {
        \require_login();
        Auth::requirePermission('offers.view');
        \require_offers_ready();
        $pdo = Database::pdo();
        \wenzel_offer_visibility_schema_ensure($pdo);
        \wenzel_offer_approval_schema_ensure($pdo);

        $q = trim((string)($_GET['q'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));
        $scope = trim((string)($_GET['scope'] ?? ''));
        if ($scope === 'all') { $scope = ''; }
        if (!in_array($scope, ['', 'mine', 'approvals'], true)) { $scope = ''; }

        $statusOptions = \wenzel_offer_status_options($pdo);
        $approvalScopeActive = $scope === 'approvals';
        $approvalSchemaReady = \db_column_exists('offers', 'approval_status') && \db_column_exists('offers', 'approval_responsible_contact_id');
        $approvalContactIds = [];
        $approvalContactLabels = [];
        $offerListScope = null;
        $where = [];
        $params = [];

        if (\db_column_exists('offers', 'hidden_at')) { $where[] = 'o.hidden_at IS NULL'; }
        if ($scope === 'mine') {
            $offerListScope = \dashboard_offer_scope($pdo, Auth::user() ?: [], 'o');
            $where[] = '('.implode(' OR ', $offerListScope['where']).')';
            $params = array_merge($params, $offerListScope['params']);
        } elseif ($approvalScopeActive) {
            $approvalContactIds = \wenzel_offer_current_user_approval_contact_ids($pdo, Auth::user() ?: []);
            $approvalContactLabels = \wenzel_offer_contact_labels($pdo, $approvalContactIds);
            if ($approvalSchemaReady && $approvalContactIds) {
                $placeholders = [];
                foreach ($approvalContactIds as $index => $contactId) {
                    $key = ':approval_contact_'.$index;
                    $placeholders[] = $key;
                    $params[$key] = $contactId;
                }
                $where[] = "COALESCE(o.approval_status,'not_requested') = 'requested'";
                $where[] = 'o.approval_responsible_contact_id IN ('.implode(',', $placeholders).')';
            } else {
                $where[] = '1=0';
            }
        }
        if ($q !== '') {
            $where[] = '(o.offer_number LIKE :q_offer OR o.title LIKE :q_title OR o.project_name LIKE :q_project OR c.name LIKE :q_customer OR c.main_customer_number LIKE :q_number)';
            $like = '%'.$q.'%';
            foreach ([':q_offer', ':q_title', ':q_project', ':q_customer', ':q_number'] as $key) { $params[$key] = $like; }
        }
        if ($status !== '') { $where[] = 'o.status=:status'; $params[':status'] = $status; }

        $whereSql = $where ? ' WHERE '.implode(' AND ', $where) : '';
        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM offers o JOIN customers c ON c.id=o.customer_id'.$whereSql);
        $countStmt->execute($params);
        $total = (int)($countStmt->fetchColumn() ?: 0);
        $pagination = \wenzel_admin_pagination_state($total, 25);
        $stmt = $pdo->prepare('SELECT o.*,c.name customer_name,c.main_customer_number FROM offers o JOIN customers c ON c.id=o.customer_id'.$whereSql.' ORDER BY o.created_at DESC LIMIT '.(int)$pagination['per_page'].' OFFSET '.(int)$pagination['offset']);
        $stmt->execute($params);

        $title = 'Angebote';
        $subtitle = 'Vorbereitung für Angebots- und Kalkulationsprozesse mit Kundenverknüpfung, Status und Angebotsnummern.';
        if ($scope === 'mine' && $offerListScope) {
            $title = 'Meine Angebote';
            $subtitle = 'Vorgefiltert auf den angemeldeten Benutzer: '.(string)($offerListScope['label'] ?? 'Benutzerbezug').'.';
        } elseif ($approvalScopeActive) {
            $title = 'Meine Freigaben';
            $subtitle = 'Alle Angebote, die vom angemeldeten Benutzer freigegeben werden sollen.';
        }

        return $this->render('offers/index', [
            'q'=>$q, 'status'=>$status, 'scope'=>$scope, 'statusOptions'=>$statusOptions,
            'approvalScopeActive'=>$approvalScopeActive, 'approvalSchemaReady'=>$approvalSchemaReady,
            'approvalContactIds'=>$approvalContactIds, 'approvalContactLabels'=>$approvalContactLabels,
            'offerListScope'=>$offerListScope, 'offers'=>$stmt->fetchAll() ?: [], 'total'=>$total,
            'pagination'=>$pagination, 'title'=>$title, 'subtitle'=>$subtitle,
        ]);
    }

    public function cooperations(): string
    {
        \require_login();
        Auth::requirePermission('offers.view');
        \require_offers_ready();
        $pdo = Database::pdo();
        \wenzel_cooperation_schema_ensure($pdo);

        $q = trim((string)($_GET['q'] ?? ''));
        $params = [];
        $whereSql = '';
        if ($q !== '') {
            $like = '%'.$q.'%';
            $whereSql = ' WHERE (ca.agreement_number LIKE :q_agreement OR ca.original_offer_number LIKE :q_offer OR o.offer_number LIKE :q_offer_current OR o.title LIKE :q_title OR c.name LIKE :q_customer OR c.main_customer_number LIKE :q_customer_number)';
            foreach ([':q_agreement', ':q_offer', ':q_offer_current', ':q_title', ':q_customer', ':q_customer_number'] as $key) { $params[$key] = $like; }
        }
        $fromSql = ' FROM cooperation_agreements ca JOIN offers o ON o.id=ca.offer_id JOIN customers c ON c.id=o.customer_id LEFT JOIN users u ON u.id=ca.created_by';
        $countStmt = $pdo->prepare('SELECT COUNT(*)'.$fromSql.$whereSql);
        $countStmt->execute($params);
        $total = (int)($countStmt->fetchColumn() ?: 0);
        $pagination = \wenzel_admin_pagination_state($total, 25);
        $stmt = $pdo->prepare('SELECT ca.*, o.offer_number, o.title AS offer_title, o.status AS offer_status, c.name AS customer_name, c.main_customer_number, u.name AS created_by_name'.$fromSql.$whereSql.' ORDER BY ca.created_at DESC, ca.id DESC LIMIT '.(int)$pagination['per_page'].' OFFSET '.(int)$pagination['offset']);
        $stmt->execute($params);

        return $this->render('offers/cooperations', [
            'q' => $q,
            'agreements' => $stmt->fetchAll() ?: [],
            'total' => $total,
            'pagination' => $pagination,
            'canDeleteCooperations' => Auth::can('offers.edit'),
        ]);
    }
}
