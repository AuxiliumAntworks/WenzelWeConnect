<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;

final class LeadReportOptionsService
{
    public static function ready(PDO $pdo): bool
    {
        return isset(DatabaseSchema::columns($pdo, 'leads')['pdf_page_break_after_attendees']);
    }

    /** Older or unrelated forms preserve the saved option. */
    public static function fromPost(PDO $pdo, array $post): ?bool
    {
        if (!isset($post['lead_report_options_present'])) return null;
        if (!self::ready($pdo)) throw new DomainException('Die Leadbericht-Einstellungen sind noch nicht verfügbar. Bitte die Administration informieren.');
        $value = $post['pdf_page_break_after_attendees'] ?? '0';
        if (!in_array($value, ['0', '1', 0, 1], true)) throw new DomainException('Die Auswahl für den Seitenumbruch ist ungültig.');
        return (string)$value === '1';
    }

    /** Save atomically with the lead master data. */
    public static function save(PDO $pdo, int $leadId, ?bool $pageBreak): void
    {
        if ($pageBreak === null) return;
        if (!$pdo->inTransaction()) throw new \LogicException('Lead report options require the lead save transaction.');
        $pdo->prepare('UPDATE leads SET pdf_page_break_after_attendees=:page_break WHERE id=:id')
            ->execute([':page_break'=>(int)$pageBreak, ':id'=>$leadId]);
    }

    public static function formData(PDO $pdo, array $lead): array
    {
        return ['ready'=>self::ready($pdo), 'page_break'=>!empty($lead['pdf_page_break_after_attendees'])];
    }

    /** Organizer first; a person counts once even when also explicitly invited. */
    public static function participants(array $lead, array $attendees): array
    {
        $rows = array_merge([[
            'attendee_type'=>'organizer', 'reference_id'=>$lead['responsible_user_id'] ?? null,
            'display_name'=>$lead['user_name'] ?? '', 'email'=>$lead['user_email'] ?? '',
            'response_status'=>'organizer',
        ]], $attendees);
        $people = [];
        $seen = [];
        foreach ($rows as $row) {
            $name = trim((string)($row['display_name'] ?? ''));
            $email = mb_strtolower(trim((string)($row['email'] ?? '')), 'UTF-8');
            if ($name === '' && $email === '') continue;
            $type = (string)($row['attendee_type'] ?? 'external');
            $referenceId = (int)($row['reference_id'] ?? 0);
            $keys = $email !== '' ? ['email:'.$email] : [];
            if ($referenceId > 0 && in_array($type, ['internal', 'organizer', 'customer_contact'], true)) {
                $keys[] = ($type === 'customer_contact' ? 'contact:' : 'user:').$referenceId;
            }
            $duplicate = false;
            foreach ($keys as $key) if (isset($seen[$key])) $duplicate = true;
            foreach ($keys as $key) $seen[$key] = true;
            if (!$duplicate) $people[] = $row;
        }
        return $people;
    }
}
