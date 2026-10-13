<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

final class OfferAutomaticIntroReference
{
    public static function deactivate(PDO $pdo, int $id, ?int $userId): void
    {
        if ($id <= 0) { return; }
        $pdo->prepare('UPDATE offer_text_templates SET is_active=0,updated_by=:user,updated_at=NOW() WHERE id=:id')
            ->execute([':user'=>$userId, ':id'=>$id]);
    }

    public static function save(PDO $pdo, int $id, array $input, ?int $userId): int
    {
        $freight = trim((string)($input['freight_type'] ?? 'general'));
        if (!array_key_exists($freight, self::freightTypes())) { $freight = 'general'; }
        $blockId = (int)($input['block_id'] ?? 0);
        $params = [
            ':block_id'=>$blockId > 0 ? $blockId : null,
            ':title'=>trim((string)($input['title'] ?? '')) ?: 'Neuer Mustertext',
            ':freight_type'=>$freight,
            ':content'=>trim((string)($input['content'] ?? '')),
            ':text_align'=>OfferTextAlignmentService::normalize($input['text_align'] ?? 'left'),
            ':is_default'=>isset($input['is_default']) ? 1 : 0,
            ':is_active'=>isset($input['is_active']) ? 1 : 0,
            ':sort_order'=>(int)($input['sort_order'] ?? 100),
            ':updated_by'=>$userId,
        ];
        if ($id > 0) {
            $params[':id'] = $id;
            $pdo->prepare('UPDATE offer_text_templates SET block_id=:block_id,title=:title,freight_type=:freight_type,content=:content,text_align=:text_align,is_default=:is_default,is_active=:is_active,sort_order=:sort_order,updated_by=:updated_by,updated_at=NOW() WHERE id=:id')->execute($params);
        } else {
            $params[':created_by'] = $userId;
            $pdo->prepare('INSERT INTO offer_text_templates (block_id,title,freight_type,content,text_align,is_default,is_active,sort_order,created_by,updated_by,created_at,updated_at) VALUES (:block_id,:title,:freight_type,:content,:text_align,:is_default,:is_active,:sort_order,:created_by,:updated_by,NOW(),NOW())')->execute($params);
            $id = (int)$pdo->lastInsertIdForTable('offer_text_templates');
        }
        return $id;
    }

    public static function settingsData(PDO $pdo, int $editId): array
    {
        $edit = null;
        if ($editId > 0) {
            $stmt = $pdo->prepare('SELECT * FROM offer_text_templates WHERE id=:id');
            $stmt->execute([':id'=>$editId]);
            $edit = $stmt->fetch() ?: null;
        }
        return [
            'edit'=>$edit,
            'form'=>$edit ?: ['id'=>0,'block_id'=>0,'title'=>'','freight_type'=>'general','content'=>'','text_align'=>'justify','is_default'=>0,'is_active'=>1,'sort_order'=>100],
            'freightTypes'=>self::freightTypes(),
            'alignments'=>OfferTextAlignmentService::options(),
            'blocks'=>$pdo->query('SELECT id,name,code FROM offer_blocks WHERE is_active=1 ORDER BY sort_order,name')->fetchAll(),
            'rows'=>$pdo->query('SELECT t.*,b.name AS block_name,b.code AS block_code FROM offer_text_templates t LEFT JOIN offer_blocks b ON b.id=t.block_id ORDER BY t.is_active DESC,t.freight_type,t.sort_order,t.title')->fetchAll(),
        ];
    }

    public static function ready(): bool {
        try {
            $pdo = Database::pdo();
            return \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_text_templates');
        } catch (Throwable) { return false; }
    }

    public static function freightTypes(): array {
        return [
            'general' => 'Allgemein',
            'road' => 'Straße',
            'rail' => 'Schiene',
            'sea' => 'Schiff / Seefracht',
            'air' => 'Luft',
            'combined' => 'Kombiniert',
        ];
    }

    public static function forBlock(?int $blockId = null, string $freightType = ''): array {
        try {
            $pdo = Database::pdo();
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_text_templates')) { return []; }
            $where = ['is_active=1'];
            $params = [];
            if ($blockId && $blockId > 0) {
                $where[] = '(block_id IS NULL OR block_id=:block_id)';
                $params[':block_id'] = $blockId;
            } else {
                $where[] = 'block_id IS NULL';
            }
            $freightType = trim($freightType);
            if ($freightType !== '') {
                $where[] = '(freight_type="general" OR freight_type=:freight_type)';
                $params[':freight_type'] = $freightType;
            }
            $stmt = $pdo->prepare('SELECT * FROM offer_text_templates WHERE '.implode(' AND ', $where).' ORDER BY is_default DESC, sort_order, title');
            $stmt->execute($params);
            return $stmt->fetchAll();
        } catch (Throwable) { return []; }
    }

    /** Exakt benannte Einleitungsvorlage für das ermittelte Angebotsprofil. */
    public static function automaticIntro(PDO $pdo, string $profile): ?array {
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_text_templates')) { return null; }
        $title = $profile === 'daily_price' ? 'Einleitung * Tagespreis' : 'Einleitung * Standard';
        try {
            $stmt = $pdo->prepare('SELECT *
            FROM offer_text_templates
            WHERE is_active=1 AND LOWER(TRIM(title))=LOWER(TRIM(:title))
            ORDER BY (block_id IS NOT NULL) DESC, is_default DESC, sort_order, id
            LIMIT 1');
            $stmt->execute([':title'=>$title]);
            return $stmt->fetch() ?: null;
        } catch (Throwable $e) {
            error_log('Automatic intro template load failed: '.$e->getMessage());
            return null;
        }
    }

    /**
     * Übernimmt abhängig vom Angebotsprofil einmalig die passende Einleitung.
     * Solange das Profil gleich bleibt, werden spätere manuelle Änderungen nicht
     * überschrieben. Bei einem Wechsel Standard <-> Tagespreis wird neu vorbelegt.
     */
    public static function applyAutomaticIntro(PDO $pdo, int $offerId, ?int $userId): int {
        // Adding or deleting a service must not rewrite an existing offer-wide introduction.
        if (OfferServiceGroupPolicy::offerHasGroups($pdo,$offerId)) return 0;
        if ($offerId <= 0) { return 0; }
        $profile = \App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo, $offerId) ? 'daily_price' : 'standard';

        // Reine Frachtkosten-Tagespreisangebote benötigen keine zusätzliche
        // Bearbeitungsprüfung der automatisch befüllten Einleitung. Der Status wird
        // unabhängig davon korrigiert, ob die Tagespreisvorlage bereits früher
        // übernommen wurde.
        if ($profile === 'daily_price' && \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'edit_status')) {
            try {
                $completeIntro = $pdo->prepare('UPDATE offer_block_instances obi
                LEFT JOIN offer_blocks ob ON ob.id=obi.block_id
                SET obi.edit_status="complete", obi.updated_by=:updated_by, obi.updated_at=NOW()
                WHERE obi.offer_id=:offer_id
                  AND obi.is_enabled=1
                  AND obi.edit_status<>"complete"
                  AND (obi.block_code="intro.signature" OR ob.group_code="intro" OR ob.block_type="intro_text")');
                $completeIntro->execute([
                    ':updated_by'=>$userId,
                    ':offer_id'=>$offerId,
                ]);

                $completeContacts = $pdo->prepare('UPDATE offer_block_instances obi
                LEFT JOIN offer_blocks ob ON ob.id=obi.block_id
                SET obi.edit_status="complete", obi.updated_by=:updated_by, obi.updated_at=NOW()
                WHERE obi.offer_id=:offer_id
                  AND obi.is_enabled=1
                  AND obi.edit_status<>"complete"
                  AND (obi.block_code="wenzel.contact_persons_placeholder"
                    OR ob.code="wenzel.contact_persons_placeholder"
                    OR ob.group_code IN ("contact_persons","ansprechpartner")
                    OR LOWER(COALESCE(ob.name,"")) LIKE "%ansprechpartner%")');
                $completeContacts->execute([
                    ':updated_by'=>$userId,
                    ':offer_id'=>$offerId,
                ]);
            } catch (Throwable $e) {
                error_log('Automatic daily price block status update failed: '.$e->getMessage());
            }
        }

        $template = self::automaticIntro($pdo, $profile);
        if (!$template || trim((string)($template['content'] ?? '')) === '') { return 0; }

        try {
            $stmt = $pdo->prepare('SELECT obi.id, obi.data_json
            FROM offer_block_instances obi
            LEFT JOIN offer_blocks ob ON ob.id=obi.block_id
            WHERE obi.offer_id=:offer_id
              AND obi.is_enabled=1
              AND (obi.block_code="intro.signature" OR ob.group_code="intro" OR ob.block_type="intro_text")
            ORDER BY obi.sort_order, obi.id');
            $stmt->execute([':offer_id'=>$offerId]);
            $updated = 0;
            foreach ($stmt->fetchAll() ?: [] as $intro) {
                $data = json_decode((string)($intro['data_json'] ?? ''), true);
                if (!is_array($data)) { $data = []; }
                $appliedProfile = trim((string)($data['auto_intro_template_profile'] ?? ''));
                if ($appliedProfile === '' && !empty($data['auto_daily_price_intro_template_applied'])) {
                    $appliedProfile = 'daily_price';
                }
                if ($appliedProfile === $profile) { continue; }

                unset($data['auto_daily_price_intro_template_applied']);
                unset($data['auto_intro_template_manually_edited']);
                $data['auto_intro_template_applied'] = true;
                $data['auto_intro_template_profile'] = $profile;
                $data['auto_text_template_id'] = (int)($template['id'] ?? 0);
                $data['auto_text_template_title'] = (string)($template['title'] ?? ($profile === 'daily_price' ? 'Einleitung * Tagespreis' : 'Einleitung * Standard'));
                if (trim((string)($template['text_align'] ?? '')) !== '') {
                    $data['text_align'] = \App\Services\OfferTextAlignmentService::normalize((string)$template['text_align']);
                }

                $update = $pdo->prepare('UPDATE offer_block_instances
                SET content=:content, data_json=:data_json, updated_by=:updated_by, updated_at=NOW()
                WHERE id=:id');
                $update->execute([
                    ':content'=>(string)$template['content'],
                    ':data_json'=>json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ':updated_by'=>$userId,
                    ':id'=>(int)$intro['id'],
                ]);
                $updated++;
            }
            return $updated;
        } catch (Throwable $e) {
            error_log('Automatic intro template apply failed: '.$e->getMessage());
            return 0;
        }
    }
}
