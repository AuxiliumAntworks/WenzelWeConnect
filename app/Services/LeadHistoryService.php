<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use DomainException;
use PDO;
use Throwable;

/** Lead history storage; HTTP access and calendar/notification delivery stay at the caller. */
final class LeadHistoryService
{
    public static function entry(PDO $pdo, int $leadId, int $entryId): array
    {
        $stmt = $pdo->prepare('SELECT id,lead_id,user_id,entry_text,result_code,follow_up_at,created_at,updated_at FROM lead_entries WHERE id=:entry_id AND lead_id=:lead_id LIMIT 1');
        $stmt->execute([':entry_id'=>$entryId, ':lead_id'=>$leadId]);
        return $stmt->fetch() ?: throw new DomainException('Verlaufseintrag nicht gefunden.', 404);
    }

    public static function input(array $input): array
    {
        $entryText = trim((string)($input['entry_text'] ?? ''));
        // Preserve Editor.js bytes; normalize only historical plain text.
        if (!editorjs_is_json($entryText)) {
            $entryText = preg_replace('/[\t ]+\R/u', "\n", $entryText) ?? $entryText;
            $entryText = preg_replace('/\R{2,}/u', "\n", $entryText) ?? $entryText;
        }
        if (!editorjs_has_visible_content($entryText)) { throw new DomainException('empty', 422); }
        $entryResultCode = trim((string)($input['entry_result_code'] ?? ''));
        if (!array_key_exists($entryResultCode, LeadCatalogService::results())) { $entryResultCode = ''; }
        $raw = trim((string)($input['entry_follow_up_at'] ?? ''));
        $entryFollowUpAt = $raw !== '' ? str_replace('T', ' ', $raw).(strlen($raw) === 16 ? ':00' : '') : null;
        if ($entryResultCode === 'new_appointment' && $entryFollowUpAt === null) { throw new DomainException('followup_required', 422); }
        return compact('entryText', 'entryResultCode', 'entryFollowUpAt');
    }

    public static function create(PDO $pdo, int $leadId, array $input, ?int $actorId): array
    {
        $data = self::input($input);
        self::atomic($pdo, static function() use ($pdo, $leadId, $actorId, $data): void {
            \App\Tenancy\LeadRecordAccess::forRecord($pdo,(int)$actorId,$leadId)?->requireRecord($leadId,true);
            $pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,follow_up_at,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,:result_code,:follow_up_at,NOW(),NOW())')->execute([
                ':lead_id'=>$leadId, ':user_id'=>$actorId ?: null, ':entry_text'=>$data['entryText'], ':result_code'=>$data['entryResultCode'] ?: null, ':follow_up_at'=>$data['entryFollowUpAt'],
            ]);
            self::touch($pdo, $leadId, $actorId, $data['entryFollowUpAt'] !== null);
        });
        Audit::log('lead.entry.created', $actorId, 'lead', (string)$leadId, ['entry_length'=>mb_strlen($data['entryText']), 'result_code'=>$data['entryResultCode'], 'follow_up_at'=>$data['entryFollowUpAt']]);
        return $data;
    }

    public static function update(PDO $pdo, int $leadId, int $entryId, array $input, ?int $actorId, bool $isAdmin): array
    {
        $existingEntry = self::entry($pdo, $leadId, $entryId);
        $isAdmin=$isAdmin || (\App\Tenancy\LeadTenantMode::enabled() && \App\Auth\SysadminAccess::allows($pdo,(int)$actorId));
        if (!$isAdmin && ($actorId === null || $actorId < 1 || (int)$existingEntry['user_id'] !== $actorId)) {
            throw new DomainException('Dieser Verlaufseintrag darf nur vom Ersteller oder von einem Administrator bearbeitet werden.', 403);
        }
        $data = self::input($input);
        // Text-only history edits retain existing result and follow-up metadata.
        if (!array_key_exists('entry_result_code', $input)) {
            $data['entryResultCode'] = (string)($existingEntry['result_code'] ?? '');
        }
        if (!array_key_exists('entry_follow_up_at', $input)) {
            $data['entryFollowUpAt'] = $existingEntry['follow_up_at'] ?? null;
        }
        $reopen = array_key_exists('entry_follow_up_at', $input) && $data['entryFollowUpAt'] !== null;
        self::atomic($pdo, static function() use ($pdo, $leadId, $entryId, $actorId, $data, $reopen): void {
            \App\Tenancy\LeadRecordAccess::forRecord($pdo,(int)$actorId,$leadId)?->requireRecord($leadId,true);
            $pdo->prepare('UPDATE lead_entries SET entry_text=:entry_text,result_code=:result_code,follow_up_at=:follow_up_at,updated_at=NOW() WHERE id=:entry_id AND lead_id=:lead_id')->execute([
                ':entry_text'=>$data['entryText'], ':result_code'=>$data['entryResultCode'] ?: null, ':follow_up_at'=>$data['entryFollowUpAt'], ':entry_id'=>$entryId, ':lead_id'=>$leadId,
            ]);
            self::touch($pdo, $leadId, $actorId, $reopen);
        });
        Audit::log('lead.entry.updated', $actorId ?: null, 'lead', (string)$leadId, ['entry_id'=>$entryId,
            'before'=>['text'=>(string)$existingEntry['entry_text'], 'result_code'=>(string)($existingEntry['result_code'] ?? ''), 'follow_up_at'=>$existingEntry['follow_up_at'] ?? null],
            'after'=>['text'=>$data['entryText'], 'result_code'=>$data['entryResultCode'], 'follow_up_at'=>$data['entryFollowUpAt']],
        ]);
        return $data + ['existingEntry'=>$existingEntry];
    }

    public static function comment(PDO $pdo, int $leadId, int $entryId, string $text, ?int $actorId): string
    {
        $text = trim($text);
        $text = preg_replace('/[\t ]+\R/u', "\n", $text) ?? $text;
        $text = preg_replace('/\R{3,}/u', "\n\n", $text) ?? $text;
        if ($entryId < 1 || $text === '') { throw new DomainException('empty', 422); }
        self::entry($pdo, $leadId, $entryId);
        self::atomic($pdo, static function() use ($pdo, $leadId, $entryId, $text, $actorId): void {
            \App\Tenancy\LeadRecordAccess::forRecord($pdo,(int)$actorId,$leadId)?->requireRecord($leadId,true);
            $pdo->prepare('INSERT INTO lead_entry_comments (lead_entry_id,lead_id,user_id,comment_text,created_at) VALUES (:entry_id,:lead_id,:user_id,:comment_text,NOW())')->execute([
                ':entry_id'=>$entryId, ':lead_id'=>$leadId, ':user_id'=>$actorId ?: null, ':comment_text'=>$text,
            ]);
            self::touch($pdo, $leadId, $actorId, false);
        });
        Audit::log('lead.entry.comment.created', $actorId ?: null, 'lead', (string)$leadId, ['entry_id'=>$entryId, 'comment_length'=>mb_strlen($text)]);
        return $text;
    }

    public static function delete(PDO $pdo, int $leadId, int $entryId, ?int $actorId, bool $isAdmin): void
    {
        $isAdmin=$isAdmin || (\App\Tenancy\LeadTenantMode::enabled() && \App\Auth\SysadminAccess::allows($pdo,(int)$actorId));
        if (!$isAdmin) { throw new DomainException('Nur Administratoren dürfen Verlaufseinträge löschen.', 403); }
        $existingEntry = self::entry($pdo, $leadId, $entryId);
        self::atomic($pdo, static function() use ($pdo, $leadId, $entryId, $actorId): void {
            \App\Tenancy\LeadRecordAccess::forRecord($pdo,(int)$actorId,$leadId)?->requireRecord($leadId,true);
            $pdo->prepare('DELETE FROM lead_entries WHERE id=:entry_id AND lead_id=:lead_id')->execute([':entry_id'=>$entryId, ':lead_id'=>$leadId]);
            self::touch($pdo, $leadId, $actorId, false);
        });
        Audit::log('lead.entry.deleted', $actorId ?: null, 'lead', (string)$leadId, ['entry_id'=>$entryId, 'deleted_text'=>(string)$existingEntry['entry_text'], 'created_at'=>(string)$existingEntry['created_at']]);
    }

    private static function touch(PDO $pdo, int $leadId, ?int $actorId, bool $reopen): void
    {
        $sets = 'updated_by=:user_id,updated_at=NOW()';
        if ($reopen) {
            $sets .= ',completed_at=CASE WHEN status_code IN ("completed","cancelled") THEN NULL ELSE completed_at END,status_code=CASE WHEN status_code IN ("completed","cancelled") THEN "open" ELSE status_code END';
        }
        $pdo->prepare('UPDATE leads SET '.$sets.' WHERE id=:lead_id')->execute([':user_id'=>$actorId ?: null, ':lead_id'=>$leadId]);
    }

    private static function atomic(PDO $pdo, callable $operation): void
    {
        $pdo->beginTransaction();
        try { $operation(); $pdo->commit(); }
        catch (Throwable $error) { if ($pdo->inTransaction()) { $pdo->rollBack(); } throw $error; }
    }
}
