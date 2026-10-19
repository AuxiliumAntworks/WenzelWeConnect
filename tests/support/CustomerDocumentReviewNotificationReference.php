<?php
declare(strict_types=1);
// Literal server method, 16.10.2026. Only visibility, sender/URL and transport are substituted.
final class ReviewNotificationReferenceTransport {
 public static array $messages=[];
 public static function attachments(...$args):bool {self::$messages[]=$args;return true;}
}
final class CustomerDocumentReviewNotificationReference {
    public function notifyInternalUsers(PDO $pdo, array $userIds, array $document, string $subject, string $message, bool $includeApprovalDetails = false): void
    {
        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = $pdo->prepare('SELECT id,name,email FROM users WHERE id IN ('.$placeholders.') AND status="active"');
        $stmt->execute($userIds);
        [$fromEmail, $fromName, $replyTo] = ['sender@example.invalid','Synthetic sender','reply@example.invalid'];
        $adminUrl = 'http://127.0.0.1:8088/system/documents/show?id='.(int)$document['id'];
        $approvalDetailsHtml = '';
        if ($includeApprovalDetails) {
            $contactName = trim(implode(' ', array_filter([
                trim((string)($document['contact_title'] ?? '')),
                trim((string)($document['contact_first_name'] ?? '')),
                trim((string)($document['contact_last_name'] ?? '')),
            ])));
            $offerReference = implode(' · ', array_filter([
                trim((string)($document['offer_number'] ?? '')),
                trim((string)($document['offer_title'] ?? '')),
            ]));
            $documentDate = trim((string)($document['document_date'] ?? ''));
            $documentDateLabel = $documentDate !== '' && strtotime($documentDate) !== false
                ? date('d.m.Y', strtotime($documentDate))
                : '—';
            $approvalDetails = [
                'Kundenname'=>(string)($document['customer_name'] ?? ''),
                'Ansprechpartner'=>$contactName,
                'Interner Titel'=>(string)($document['title'] ?? ''),
                'Betreff'=>(string)($document['subject'] ?? ''),
                'Bezug zu Angebot'=>$offerReference,
                'Datum'=>$documentDateLabel,
                'Freigaberegel'=>(string)($document['approval_mode'] ?? 'all') === 'any'
                    ? 'Eine Freigabe reicht (1 von X)'
                    : 'Alle müssen freigeben (X von X)',
            ];
            $approvalDetailsHtml = '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;max-width:680px;border-collapse:collapse;margin:20px 0;border:1px solid #dfe5ec;border-radius:8px">';
            foreach ($approvalDetails as $label=>$value) {
                $displayValue = trim($value) !== '' ? $value : '—';
                $approvalDetailsHtml .= '<tr><th scope="row" style="width:180px;padding:9px 12px;text-align:left;vertical-align:top;border-bottom:1px solid #e8edf2;background:#f6f8fa;font-size:13px">'.e($label).'</th>'
                    .'<td style="padding:9px 12px;vertical-align:top;border-bottom:1px solid #e8edf2;font-size:13px">'.e($displayValue).'</td></tr>';
            }
            $approvalDetailsHtml .= '</table>';
        }
        foreach ($stmt->fetchAll() as $user) {
            $to = trim((string)$user['email']);
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { continue; }
            $html = '<div style="font-family:Montserrat,Arial,sans-serif"><p>'.nl2br(e($message)).'</p>'.$approvalDetailsHtml
                .'<p><a href="'.e($adminUrl).'">Dokument im System öffnen</a></p><p>'.e((string)$document['document_number']).'</p></div>';
            if (!ReviewNotificationReferenceTransport::attachments($to, $subject, $html, $fromEmail, $fromName, $replyTo, [], '', '', true)) {
                throw new RuntimeException('Interne Nachricht an '.$to.' konnte nicht versendet werden.');
            }
        }
    }

}
