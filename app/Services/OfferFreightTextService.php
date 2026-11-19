<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Auth\SysadminAccess;
use DomainException;
use PDO;

/** Edits the existing block fields, in the same transaction as the freight matrix. */
final class OfferFreightTextService
{
    public static function draftKey(int $offer, int $block): string
    {
        return 'freight_text_'.$offer.'_'.$block;
    }

    public static function block(PDO $pdo, int $offer, int $block, bool $lock = false): ?array
    {
        $alignment = \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'offer_blocks', 'default_text_align') ? 'b.default_text_align' : 'NULL AS default_text_align';
        $group = \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'offer_blocks', 'group_code') ? 'b.group_code' : 'NULL';
        $s = $pdo->prepare('SELECT i.*, b.name AS library_name, b.code AS library_code, b.block_type, b.config_json, '.$group.' AS library_group_code, '.$alignment.'
            FROM offer_block_instances i LEFT JOIN offer_blocks b ON b.id=i.block_id
            WHERE i.id=:block AND i.offer_id=:offer AND COALESCE(i.is_enabled,1)=1'.($lock ? ' FOR UPDATE' : ''));
        $s->execute([':block'=>$block, ':offer'=>$offer]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        return $row && OfferBlockEditorRegistry::isFreightMatrix($row) ? $row : null;
    }

    public static function values(array $block): array
    {
        $data = json_decode((string)($block['data_json'] ?? '{}'), true) ?: [];
        return [
            'content'=>(string)($block['content'] ?? ''),
            'post_content'=>(string)($data['post_content'] ?? ''),
            'title'=>(string)($block['title'] ?? ''),
            'text_align'=>OfferTextAlignmentService::normalize($data['text_align'] ?? $block['default_text_align'] ?? 'left'),
            'page_break_mode'=>OfferBlockPageFlowService::mode($block, $data),
        ];
    }

    public static function revision(array $block): string
    {
        return hash('sha256', json_encode([(int)$block['id'], (int)$block['offer_id'], self::values($block)], JSON_THROW_ON_ERROR));
    }

    public static function formData(PDO $pdo, int $offer, int $block): ?array
    {
        $row = self::block($pdo, $offer, $block);
        if (!$row) return null;
        $draft = $_SESSION[self::draftKey($offer, $block)] ?? [];
        $saved = self::values($row);
        $values = $saved;
        foreach ($values as $key=>$_) {
            if (is_string($draft['post'][$key] ?? null)) $values[$key] = $draft['post'][$key];
        }
        return ['values'=>$values, 'saved'=>$saved, 'revision'=>(empty($draft['error']) && is_string($draft['post']['freight_text_revision'] ?? null) ? $draft['post']['freight_text_revision'] : self::revision($row)),
            'error'=>$draft['error'] ?? '', 'draft'=>$draft['post'] ?? []];
    }

    public static function remember(int $offer, int $block, array $post, string $error): void
    {
        // Do not persist tokens or unrelated submitted fields in the recovery draft.
        $allowed = ['freight_text_revision','content','post_content','title','text_align','page_break_mode','edit_status','freight_type',
            'offer_line_price','offer_row_from','offer_row_until','offer_row_per_unit','bulkiness_rows','offer_row_hint'];
        $draft = [];
        foreach ($post as $key=>$value) {
            if (in_array($key, $allowed, true) || str_starts_with($key, 'matrix_basis_')) $draft[$key] = $value;
        }
        $_SESSION[self::draftKey($offer, $block)] = ['post'=>$draft, 'error'=>$error];
    }

    public static function save(PDO $pdo, int $offer, int $block, array $post, int $actor): void
    {
        // Old open freight forms do not contain these fields and must leave texts alone.
        if (!array_key_exists('freight_text_present', $post)) return;
        if (!$pdo->inTransaction()) throw new \LogicException('Frachttexte benötigen die Speichertransaktion.');
        // Further tenants: the offer must belong to the workspace tenant (Paket C-I); previous path unchanged.
        \App\Tenancy\LegacyOfferTenantGate::requireOffer($offer);
        SysadminAccess::allows($pdo, $actor, true);
        if (!Auth::can('offers.edit') || (int)(Auth::user()['id'] ?? 0) !== $actor) throw new DomainException('Zugriff verweigert.');
        $s = $pdo->prepare('SELECT * FROM offers WHERE id=:offer FOR UPDATE');
        $s->execute([':offer'=>$offer]);
        $owner = $s->fetch();
        if (!$owner || OfferEditLockService::isLocked($owner)) throw new DomainException('Das Angebot kann derzeit nicht bearbeitet werden.');
        $row = self::block($pdo, $offer, $block, true);
        if (!$row) throw new DomainException('Der Frachtbaustein gehört nicht zum Angebot oder ist nicht mehr aktiv.');
        if (!is_string($post['freight_text_revision'] ?? null) || !hash_equals(self::revision($row), $post['freight_text_revision'])) {
            throw new DomainException('Die Bausteintexte oder PDF-Einstellungen wurden inzwischen geändert. Bitte den gespeicherten Stand mit deinen erhaltenen Eingaben vergleichen, bevor du erneut speicherst.');
        }
        $values = [];
        foreach (self::values($row) as $key=>$_) {
            if (!is_string($post[$key] ?? null)) throw new DomainException('Die Bausteintexte oder PDF-Einstellungen sind unvollständig.');
            $values[$key] = $post[$key];
        }
        if (!array_key_exists($values['text_align'], OfferTextAlignmentService::options())
            || !array_key_exists($values['page_break_mode'], OfferBlockPageFlowService::options())) {
            throw new DomainException('Bitte gültige PDF-Einstellungen auswählen.');
        }
        if ($values === self::values($row)) return;
        $data = json_decode((string)($row['data_json'] ?: '{}'), true, 512, JSON_THROW_ON_ERROR) ?: [];
        $data['post_content'] = $values['post_content'];
        $data['text_align'] = $values['text_align'];
        $data['page_break_mode'] = $values['page_break_mode'];
        $data['page_break_before'] = in_array($values['page_break_mode'], ['before','before_after'], true) ? 1 : 0;
        $data['page_break_after'] = in_array($values['page_break_mode'], ['after','before_after'], true) ? 1 : 0;
        $parts = ['content=:content','title=:title','data_json=:data','updated_by=:actor','updated_at=NOW()'];
        $params = [':content'=>$values['content'], ':title'=>$values['title'], ':data'=>json_encode($data, JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR), ':actor'=>$actor, ':block'=>$block, ':offer'=>$offer];
        foreach (['page_break_before','page_break_after'] as $key) {
            if (array_key_exists($key, $row)) { $parts[] = $key.'=:'.$key; $params[':'.$key] = $data[$key]; }
        }
        $pdo->prepare('UPDATE offer_block_instances SET '.implode(',', $parts).' WHERE id=:block AND offer_id=:offer')->execute($params);
        $pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(:actor,:event,:type,:id,:data,NOW())')
            ->execute([':actor'=>$actor, ':event'=>'offer.freight_text_saved', ':type'=>'offer', ':id'=>(string)$offer,
                ':data'=>json_encode(['block_instance_id'=>$block, 'fields'=>array_keys($values)], JSON_THROW_ON_ERROR)]);
    }
}
