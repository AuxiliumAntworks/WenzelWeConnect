<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/** Resolve unchanged import entries against their stored original, scoped to one lead. */
final class LeadImportedMailService
{
    public static function forEntries(PDO $pdo, int $leadId, array $entries): array
    {
        if (!$entries || !DatabaseSchema::columns($pdo, 'lead_email_imports')) { return []; }
        \App\Tenancy\LeadRequestContext::access($pdo)?->requireRecord($leadId);
        $query = $pdo->prepare('SELECT * FROM lead_email_imports WHERE lead_id=:lead_id AND body_html IS NOT NULL AND body_html<>\'\' ORDER BY imported_at DESC,id DESC');
        $query->execute([':lead_id'=>$leadId]);
        $originals = [];
        foreach ($query->fetchAll() ?: [] as $mail) {
            $text = self::entryText($mail);
            $originals[$text] ??= $mail;
        }
        $result = [];
        foreach ($entries as $entry) {
            $text = trim((string)($entry['entry_text'] ?? ''));
            if (isset($originals[$text])) { $result[(int)$entry['id']] = $originals[$text]; }
        }
        return $result;
    }

    public static function sourceMail(array $lead, array $mails): ?array
    {
        if (($lead['source'] ?? '') !== 'outlook_mail') { return null; }
        $metadata = json_decode((string)($lead['metadata_json'] ?? ''), true);
        $messageId = (string)($metadata['graph_message_id'] ?? '');
        if ($messageId === '') { return null; }
        foreach ($mails as $mail) {
            if ((string)$mail['graph_message_id'] === $messageId
                && trim((string)($lead['description'] ?? '')) === trim((string)$mail['body_text'])) { return $mail; }
        }
        return null;
    }

    public static function entryText(array $mail): string
    {
        $lines = [];
        if (!empty($mail['source_mailbox_address'])) { $lines[] = 'Postfach: '.$mail['source_mailbox_address']; }
        $lines[] = 'E-Mail aus Outlook importiert';
        foreach (['mail_subject'=>'Betreff', 'mail_from'=>'Von', 'mail_to'=>'An', 'mail_cc'=>'CC'] as $key=>$label) {
            $value = trim((string)($mail[$key] ?? ''));
            if ($value !== '') { $lines[] = $label.': '.$value; }
        }
        if (!empty($mail['mail_date'])) { $lines[] = 'Datum: '.date('d.m.Y H:i', strtotime((string)$mail['mail_date'])); }
        $body = trim((string)($mail['body_text'] ?? ''));
        if ($body !== '') { $lines[] = ''; $lines[] = $body; }
        return trim(implode("\n", $lines));
    }
}
