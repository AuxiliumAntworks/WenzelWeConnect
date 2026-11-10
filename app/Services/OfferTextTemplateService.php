<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

final class OfferTextTemplateService
{
    public static function deactivate(PDO $pdo, int $id, ?int $userId, ?int $tenant = null): void
    {
        if ($id <= 0) { return; }
        // Only own text templates are changeable (tenant path: the tenant's; previous path: LegacyOfferResourceFilter).
        $pdo->prepare('UPDATE offer_text_templates SET is_active=0,updated_by=:user,updated_at=NOW() WHERE id=:id'.self::own($pdo, 'offer_text_templates', $tenant))
            ->execute([':user'=>$userId, ':id'=>$id]);
    }

    public static function save(PDO $pdo, int $id, array $input, ?int $userId, ?int $tenant = null): int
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
            $pdo->prepare('UPDATE offer_text_templates SET block_id=:block_id,title=:title,freight_type=:freight_type,content=:content,text_align=:text_align,is_default=:is_default,is_active=:is_active,sort_order=:sort_order,updated_by=:updated_by,updated_at=NOW() WHERE id=:id'.self::own($pdo, 'offer_text_templates', $tenant))->execute($params);
        } else {
            $params[':created_by'] = $userId;
            $pdo->prepare('INSERT INTO offer_text_templates (block_id,title,freight_type,content,text_align,is_default,is_active,sort_order,created_by,updated_by,created_at,updated_at) VALUES (:block_id,:title,:freight_type,:content,:text_align,:is_default,:is_active,:sort_order,:created_by,:updated_by,NOW(),NOW())')->execute($params);
            $id = (int)$pdo->lastInsertIdForTable('offer_text_templates');
            // Decision T4: a new text template belongs to the creating tenant (previous path: the legacy owner).
            \App\Tenancy\TenantOfferTemplateMaintenance::register($pdo, 'text_template', $id, $tenant);
        }
        return $id;
    }

    /** Decision T8: rows of the selected tenant tab; without tab the workspace rule (TenantOfferTemplateMaintenance::own). */
    private static function own(PDO $pdo, string $alias, ?int $tenant): string
    {
        return $tenant === null
            ? \App\Tenancy\TenantOfferTemplateMaintenance::own($pdo, 'text_template', $alias)
            : \App\Tenancy\TenantOfferTemplateMaintenance::ownFor($pdo, 'text_template', $alias, $tenant);
    }

    public static function settingsData(PDO $pdo, int $editId, ?int $tenant = null): array
    {
        $edit = null;
        if ($editId > 0) {
            $stmt = $pdo->prepare('SELECT t.* FROM offer_text_templates t WHERE t.id=:id'.self::own($pdo, 't', $tenant));
            $stmt->execute([':id'=>$editId]);
            $edit = $stmt->fetch() ?: null;
        }
        return [
            'edit'=>$edit,
            'form'=>$edit ?: ['id'=>0,'block_id'=>0,'title'=>'','freight_type'=>'general','content'=>'','text_align'=>'justify','is_default'=>0,'is_active'=>1,'sort_order'=>100],
            'freightTypes'=>self::freightTypes(),
            'alignments'=>OfferTextAlignmentService::options(),
            'blocks'=>$pdo->query('SELECT id,name,code FROM offer_blocks WHERE is_active=1 ORDER BY sort_order,name')->fetchAll(),
            'rows'=>$pdo->query('SELECT t.*,b.name AS block_name,b.code AS block_code FROM offer_text_templates t LEFT JOIN offer_blocks b ON b.id=t.block_id WHERE 1=1'.self::own($pdo, 't', $tenant).' ORDER BY t.is_active DESC,t.freight_type,t.sort_order,t.title')->fetchAll(),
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
            $where = ['t.is_active=1'];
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
            // Previous path only; tenant mode filters by ownership/grant in the caller (OfferController).
            $legacy = \App\Tenancy\LegacyOfferTenantGate::active() ? '' : \App\Tenancy\LegacyOfferResourceFilter::condition($pdo, 'text_template', 't');
            $stmt = $pdo->prepare('SELECT t.* FROM offer_text_templates t WHERE '.implode(' AND ', $where).$legacy.' ORDER BY t.is_default DESC, t.sort_order, t.title');
            $stmt->execute($params);
            return $stmt->fetchAll();
        } catch (Throwable) { return []; }
    }

    /** Exakt benannte Einleitungsvorlage für das ermittelte Angebotsprofil. */
    public static function automaticIntro(PDO $pdo, string $profile): ?array {
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_text_templates')) { return null; }
        $title = $profile === 'daily_price' ? 'Einleitung * Tagespreis' : 'Einleitung * Standard';
        try {
            $legacy = \App\Tenancy\LegacyOfferTenantGate::active() ? '' : \App\Tenancy\LegacyOfferResourceFilter::condition($pdo, 'text_template', 't');
            $stmt = $pdo->prepare('SELECT t.*
            FROM offer_text_templates t
            WHERE t.is_active=1 AND LOWER(TRIM(t.title))=LOWER(TRIM(:title))'.$legacy.'
            ORDER BY (t.block_id IS NOT NULL) DESC, t.is_default DESC, t.sort_order, t.id
            LIMIT 1');
            $stmt->execute([':title'=>$title]);
            return $stmt->fetch() ?: null;
        } catch (Throwable $e) {
            error_log('Automatic intro template load failed: '.$e->getMessage());
            return null;
        }
    }

    /**
     * Erhält den beim Laden übernommenen Bausteinstandard und individuelle Texte.
     * Nur die bisherige Tagespreis-Statuspflege bleibt aktiv; separate Mustertexte
     * dürfen weder bei Erstaufruf noch bei einem Profilwechsel Inhalte ersetzen.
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

        // Creation and explicit reload already copy the library content and data.
        // Never replace that snapshot (including an intentionally empty standard).
        return 0;
    }
}
