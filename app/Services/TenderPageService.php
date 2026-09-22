<?php
namespace App\Services;
use PDO;
use RuntimeException;
use Throwable;

final class TenderPageService
{
    public static function approval(PDO $pdo, int $id): array {

        $t = \App\Services\TenderRepository::full($pdo, $id);
        $recipients = \App\Services\TenderMailService::approvalRecipients($pdo, $t);
                return compact('id', 't', 'recipients');
    }

    public static function form(PDO $pdo, array $tender, ?int $actorId): array {

        if ((int)($tender['id'] ?? 0) <= 0) {
            if ((int)($tender['processor_contact_id'] ?? 0) <= 0) {
                $tender['processor_contact_id'] = \App\Services\OfferContactDefaultService::userProcessorId($pdo, $actorId);
            }
            if ((int)($tender['sales_contact_id'] ?? 0) <= 0) {
                $tender['sales_contact_id'] = \App\Services\OfferContactDefaultService::userSalesId($pdo, $actorId);
            }
        }
        [$customers,$customerContacts,$wenzelContacts,$users]=\App\Services\TenderRepository::formSelects($pdo);
        $tenderSalesPotential = TenderSalesPotentialService::formData($pdo, $tender);
        return compact('tender', 'customers', 'customerContacts', 'wenzelContacts', 'users', 'tenderSalesPotential');
    }

    public static function note(PDO $pdo, int $noteId): array {

        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        $stmt=$pdo->prepare('SELECT n.*,t.title AS tender_title,c.name AS customer_name
            FROM tender_notes n
            JOIN tenders t ON t.id=n.tender_id
            JOIN customers c ON c.id=t.customer_id
            WHERE n.id=:id LIMIT 1');
        $stmt->execute([':id'=>$noteId]);
        $note=$stmt->fetch();
        if(!$note){ throw new RuntimeException('Notiz nicht gefunden.'); }
        $tenderId=(int)$note['tender_id'];

        $documentStmt=$pdo->prepare('SELECT id,original_name,document_group FROM tender_documents WHERE tender_id=:id ORDER BY document_group,created_at DESC,id DESC');
        $documentStmt->execute([':id'=>$tenderId]);
        $documents=$documentStmt->fetchAll() ?: [];

        $imageStmt=$pdo->prepare('SELECT id FROM tender_note_images WHERE note_id=:note_id AND tender_id=:tender_id ORDER BY id');
        $imageStmt->execute([':note_id'=>$noteId,':tender_id'=>$tenderId]);
        $imageIds=array_map('intval',$imageStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        $bodyHtml=\App\Services\TenderNoteService::noteSanitizeHtml((string)$note['body_html'],$imageIds);

                return compact('noteId', 'note', 'tenderId', 'documents', 'imageIds', 'bodyHtml');
    }

    public static function detail(PDO $pdo, int $id): array {

        $t=\App\Services\TenderRepository::full($pdo,$id); $counts=\App\Services\TenderRepository::counts($pdo,$id); [$ampel,$ampelText]=\App\Services\TenderRepository::ampel($t,$counts);
        \App\Services\TenderDocumentService::syncResponseDocuments($pdo,$id);
        $requestContactFirst=\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts','first_name')?'wc.first_name':'NULL';
        $requestContactLast=\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts','last_name')?'wc.last_name':'NULL';
        $docs=$pdo->prepare('SELECT d.*, u.name AS user_name, ta.request_id AS response_request_id, wc.name AS response_contact_name, '.$requestContactFirst.' AS response_contact_first_name, '.$requestContactLast.' AS response_contact_last_name FROM tender_documents d LEFT JOIN users u ON u.id=d.uploaded_by LEFT JOIN tender_price_request_message_attachments ta ON ta.id=COALESCE(d.source_message_attachment_id,(SELECT MAX(ta_recent.id) FROM tender_price_request_message_attachments ta_recent WHERE ta_recent.tender_document_id=d.id)) LEFT JOIN tender_price_requests tr ON tr.id=ta.request_id LEFT JOIN wenzel_contacts wc ON wc.id=tr.assigned_contact_id WHERE d.tender_id=:id ORDER BY (ta.request_id IS NOT NULL) DESC,d.created_at DESC,d.id DESC'); $docs->execute([':id'=>$id]); $documents=$docs->fetchAll() ?: [];
        $seenRequestDocuments=[];
        $documents=array_values(array_filter($documents,static function(array $document) use (&$seenRequestDocuments): bool {
            if((string)($document['document_group'] ?? '')!=='request'){ return true; }
            $key=mb_strtolower(trim((string)($document['original_name'] ?? ''))).'|'.(int)($document['size_bytes'] ?? 0).'|'.(string)($document['created_at'] ?? '');
            if(isset($seenRequestDocuments[$key])){ return false; }
            $seenRequestDocuments[$key]=true;
            return true;
        }));
        $counts['docs']=count($documents);
        $progress=\App\Services\TenderRepository::progress($t,$counts);
        $documentsByGroup=\App\Services\TenderDocumentService::documentsByGroup($documents);
        $req=$pdo->prepare('SELECT r.*, wc.name AS contact_name, '.$requestContactFirst.' AS contact_first_name, '.$requestContactLast.' AS contact_last_name, wc.email AS contact_email, u.name AS creator_name, (SELECT COUNT(*) FROM tender_price_request_messages m WHERE m.request_id=r.id) AS message_count FROM tender_price_requests r LEFT JOIN wenzel_contacts wc ON wc.id=r.assigned_contact_id LEFT JOIN users u ON u.id=r.created_by WHERE r.tender_id=:id ORDER BY r.created_at DESC,r.id DESC'); $req->execute([':id'=>$id]); $requests=$req->fetchAll() ?: [];
        $requestIds=array_map(static fn($r)=>(int)$r['id'],$requests); $messages=[]; $requestDocuments=[]; $messageAttachments=[]; $requestAttachments=[];
        if($requestIds){
            $in=implode(',',array_fill(0,count($requestIds),'?'));
            $messageIds=[];
            $ms=$pdo->prepare('SELECT * FROM tender_price_request_messages WHERE request_id IN ('.$in.') ORDER BY created_at ASC,id ASC'); $ms->execute($requestIds);
            foreach($ms->fetchAll() ?: [] as $m){ $messages[(int)$m['request_id']][]=$m; $messageIds[]=(int)$m['id']; }
            if($messageIds){ $min=implode(',',array_fill(0,count($messageIds),'?')); $as=$pdo->prepare('SELECT a.*,m.sender_name AS message_sender_name,m.created_at AS message_created_at FROM tender_price_request_message_attachments a LEFT JOIN tender_price_request_messages m ON m.id=a.message_id WHERE a.message_id IN ('.$min.') ORDER BY a.created_at ASC,a.id ASC'); $as->execute($messageIds); foreach($as->fetchAll() ?: [] as $a){ $messageAttachments[(int)$a['message_id']][]=$a; $requestAttachments[(int)$a['request_id']][]=$a; } }
            $ds=$pdo->prepare('SELECT rd.request_id, d.* FROM tender_price_request_documents rd JOIN tender_documents d ON d.id=rd.document_id WHERE rd.request_id IN ('.$in.') ORDER BY rd.request_id ASC, d.document_group ASC, d.created_at DESC, d.id DESC'); $ds->execute($requestIds);
            foreach($ds->fetchAll() ?: [] as $d){ $requestDocuments[(int)$d['request_id']][]=$d; }
        }
        [$customers,$ccs,$wcs,$users]=\App\Services\TenderRepository::formSelects($pdo);
        $act=$pdo->prepare('SELECT a.*,u.name AS user_name FROM tender_activity_log a LEFT JOIN users u ON u.id=a.actor_user_id WHERE a.tender_id=:id ORDER BY a.created_at DESC,a.id DESC LIMIT 30'); $act->execute([':id'=>$id]); $activity=$act->fetchAll() ?: [];
        $noteStmt=$pdo->prepare('SELECT n.*,u.name AS user_name,d.original_name AS document_name,
            (SELECT GROUP_CONCAT(ni.id ORDER BY ni.id SEPARATOR ",") FROM tender_note_images ni WHERE ni.note_id=n.id) AS image_ids
            FROM tender_notes n
            LEFT JOIN users u ON u.id=n.created_by
            LEFT JOIN tender_documents d ON d.id=n.document_id AND d.tender_id=n.tender_id
            WHERE n.tender_id=:id
            ORDER BY n.created_at DESC,n.id DESC');
        $noteStmt->execute([':id'=>$id]);
        $tenderNotes=$noteStmt->fetchAll() ?: [];

                $reminderRules = self::reminders($pdo, $id)['rules'];
        $canViewTenderSalesPotential = TenderSalesPotentialService::canView() && TenderSalesPotentialService::ready($pdo);
        $canEditTenderSalesPotential = $canViewTenderSalesPotential && TenderSalesPotentialService::canEdit();
        return compact('id', 't', 'counts', 'ampel', 'ampelText', 'documents', 'progress', 'documentsByGroup', 'requests', 'messages', 'requestDocuments', 'messageAttachments', 'requestAttachments', 'customers', 'ccs', 'wcs', 'users', 'activity', 'tenderNotes', 'reminderRules', 'canViewTenderSalesPotential', 'canEditTenderSalesPotential');
    }

    public static function reminders(PDO $pdo, int $tenderId): array {

        $st = $pdo->prepare('SELECT * FROM tender_general_reminders WHERE tender_id=:id ORDER BY status_code ASC, reminder_kind ASC, offset_unit ASC, offset_value ASC, id ASC');
        $st->execute([':id'=>$tenderId]);
        $rules = $st->fetchAll() ?: [];
                return compact('rules');
    }

    public static function publicRequestRecord(PDO $pdo, string $token): ?array {

        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        $st=$pdo->prepare('SELECT r.*, t.title AS tender_title, t.submission_deadline, c.name AS customer_name, wc.name AS contact_name, wc.email AS contact_email FROM tender_price_requests r JOIN tenders t ON t.id=r.tender_id JOIN customers c ON c.id=t.customer_id LEFT JOIN wenzel_contacts wc ON wc.id=r.assigned_contact_id WHERE r.access_token=:token LIMIT 1');
        $st->execute([':token'=>$token]); $r=$st->fetch();
        return $r ?: null;
    }
    public static function publicRequest(PDO $pdo, array $r, string $token): array {
        $rid=(int)$r['id']; $tid=(int)$r['tender_id'];
        $docs=$pdo->prepare('SELECT d.* FROM tender_documents d JOIN tender_price_request_documents rd ON rd.document_id=d.id WHERE rd.request_id=:rid ORDER BY d.created_at DESC,d.id DESC'); $docs->execute([':rid'=>$rid]); $documents=$docs->fetchAll() ?: [];
        $ms=$pdo->prepare('SELECT * FROM tender_price_request_messages WHERE request_id=:rid ORDER BY created_at ASC,id ASC'); $ms->execute([':rid'=>$rid]); $messages=$ms->fetchAll() ?: [];
        $messageAttachments=[]; $messageIds=array_map(static fn($m)=>(int)$m['id'],$messages); if($messageIds){ $in=implode(',',array_fill(0,count($messageIds),'?')); $as=$pdo->prepare('SELECT * FROM tender_price_request_message_attachments WHERE message_id IN ('.$in.') ORDER BY created_at ASC,id ASC'); $as->execute($messageIds); foreach($as->fetchAll() ?: [] as $a){ $messageAttachments[(int)$a['message_id']][]=$a; } }
        return compact('r','rid','tid','token','documents','messages','messageAttachments');
    }
    public static function finalDocuments(PDO $pdo, int $tenderId, int $expiresAt, string $token): ?array {

        if ($tenderId < 1 || $expiresAt < 1 || \App\Services\TenderPublicService::publicTokenIsExpired($expiresAt) || !hash_equals(\App\Services\TenderPublicService::publicFinalDocumentsToken($tenderId, $expiresAt), $token)) {
            return null;
        }
        $t = \App\Services\TenderRepository::full($pdo, $tenderId);
        $documents = \App\Services\TenderDocumentService::finalDocuments($pdo, $tenderId);
        return compact('tenderId','expiresAt','token','t','documents');
    }
}
