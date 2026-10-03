<?php
declare(strict_types=1);

namespace App\Tenancy;

/** Pure projection of recorded events; never derives decisions from today's offer or user assignments. */
final class TenantOfferApprovalHistory
{
    public static function contacts(array $events): array
    {
        $ids = [];
        foreach ($events as $event) {
            foreach (self::snapshot($event, 'after_values')['approvals'] ?? [] as $row) {
                $id = (int)($row['approver_contact_id'] ?? 0);
                if ($id > 0) { $ids[$id] = $id; }
            }
        }
        return array_values($ids);
    }

    public static function project(array $events, array $contacts): array
    {
        $result = [];
        foreach ($events as $event) {
            $base = [
                'id'=>$event['id'], 'source'=>'tenant_offer_workflow_audit',
                'offer_id'=>$event['offer_id'], 'created_at'=>$event['created_at'],
                'user_id'=>$event['actor_id'], 'user_name'=>$event['user_name'], 'username'=>$event['username'],
                'responsible_contact_id'=>null, 'responsible_name'=>null, 'responsible_email'=>null,
                'action'=>$event['action_code'], 'note'=>'Protokolldetails nicht eindeutig lesbar; keine Entscheidung rekonstruiert.',
                'history_incomplete'=>true,
            ];
            $after = self::snapshot($event, 'after_values');
            $before = self::snapshot($event, 'before_values');
            $action = (string)$event['action_code'];
            $outcome = $after['outcome'] ?? null;
            if (!$after || !is_string($after['offer']['approval_note'] ?? null)) { $result[] = $base; continue; }
            $note = $after['offer']['approval_note'];
            if ($action === 'approval.request' && $outcome === 'requested'
                && ($after['offer']['approval_status'] ?? null) === 'requested' && $after['approvals']) {
                $pending = array_filter($after['approvals'], static fn(array $row): bool => ($row['status'] ?? '') === 'pending');
                if (count($pending) !== count($after['approvals'])) { $result[] = $base; continue; }
                foreach ($pending as $row) {
                    $result[] = array_replace($base, self::contact($row, $contacts), [
                        'action'=>'requested', 'note'=>$note, 'history_incomplete'=>false,
                    ]);
                }
                continue;
            }
            $decision = match ($action) { 'approval.approve'=>'approved', 'approval.reject'=>'rejected', default=>null };
            $authority = $after['decision_authority'] ?? 'assigned_approver';
            if (!$before || !$decision || !in_array($outcome, [$decision, 'partial'], true)
                || !in_array($authority, ['assigned_approver','global_sysadmin'], true)
                || ($after['offer']['approval_status'] ?? null) !== ($outcome === 'partial' ? 'requested' : $decision)) {
                $result[] = $base; continue;
            }
            $previous = array_column($before['approvals'], null, 'id');
            $changed = array_values(array_filter($after['approvals'], static function(array $row) use ($previous, $decision, $event): bool {
                $old = $previous[$row['id'] ?? 0] ?? [];
                return ($old['status'] ?? '') === 'pending' && ($row['status'] ?? '') === $decision
                    && (int)($old['approver_contact_id'] ?? 0) === (int)$row['approver_contact_id']
                    && self::id($row['decided_by_user_id'] ?? null) === (int)$event['actor_id'];
            }));
            $sysadmin = $authority === 'global_sysadmin';
            if (count($changed) > 1 || (!$sysadmin && count($changed) !== 1) || ($sysadmin && $outcome === 'partial')) {
                $result[] = $base; continue;
            }
            $result[] = array_replace($base, $changed ? self::contact($changed[0], $contacts) : [], [
                'action'=>$outcome === 'partial' ? $decision.'_partial' : $decision,
                'note'=>$sysadmin ? trim("Entscheidung als globaler Sysadmin.\n\n".\App\Services\OfferApprovalService::notePlain($note)) : $note,
                'decision_authority'=>$authority, 'history_incomplete'=>false,
            ]);
        }
        return $result;
    }

    /** Preserve legacy rows verbatim; source + id + contact provide deterministic collision-safe ties. */
    public static function merge(array $legacy, array $projected, ?int $limit = null): array
    {
        $rows = array_merge($legacy, $projected);
        usort($rows, static function(array $a, array $b): int {
            // DATETIME and DATETIME(6) must compare equally at the same instant.
            $time = static fn(array $row): string => str_pad(str_contains((string)$row['created_at'], '.') ? (string)$row['created_at'] : $row['created_at'].'.', 26, '0');
            return strcmp($time($b), $time($a))
                ?: strcmp((string)($b['source'] ?? ''), (string)($a['source'] ?? ''))
                ?: ((int)$b['id'] <=> (int)$a['id'])
                ?: ((int)($a['responsible_contact_id'] ?? 0) <=> (int)($b['responsible_contact_id'] ?? 0));
        });
        return $limit === null ? $rows : array_slice($rows, 0, $limit);
    }

    private static function contact(array $row, array $contacts): array
    {
        $id = (int)$row['approver_contact_id'];
        return ['responsible_contact_id'=>$id, 'responsible_name'=>$contacts[$id]['name'] ?? null,
            'responsible_email'=>$contacts[$id]['email'] ?? null];
    }

    private static function id(mixed $value): int
    {
        return (int)filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    }

    private static function snapshot(array $event, string $field): ?array
    {
        $value = json_decode((string)($event[$field] ?? ''), true);
        if (!is_array($value) || !is_array($value['offer'] ?? null) || !is_array($value['approvals'] ?? null)
            || self::id($value['offer']['id'] ?? null) !== (int)$event['offer_id']
            || self::id($value['offer']['tenant_id'] ?? null) !== (int)$event['tenant_id']) { return null; }
        $ids = $contacts = [];
        foreach ($value['approvals'] as $row) {
            if (!is_array($row) || self::id($row['offer_id'] ?? null) !== (int)$event['offer_id']
                || self::id($row['id'] ?? null) < 1 || self::id($row['approver_contact_id'] ?? null) < 1
                || isset($ids[$row['id']]) || isset($contacts[$row['approver_contact_id']])) { return null; }
            $ids[$row['id']] = $contacts[$row['approver_contact_id']] = true;
        }
        return $value;
    }
}
