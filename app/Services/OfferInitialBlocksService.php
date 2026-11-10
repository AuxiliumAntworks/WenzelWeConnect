<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/**
 * Creates the common starting content inside the new offer's transaction only.
 * User decision 09.11.2026: offers of further tenants receive the same starting content as Wenzel offers;
 * the tenant path authorizes through the tenant action rule instead of the legacy authority.
 */
final class OfferInitialBlocksService
{
    public const CODES = ['cover.customer', 'intro.signature', 'wenzel.contact_group',
        'wenzel.contact_placeholder', 'wenzel.contact_persons_placeholder', 'wenzel.booking_contact_placeholder'];

    public static function create(PDO $pdo, int $offerId, int $actor, ?int $tenant = null): void
    {
        if (!$pdo->inTransaction() || $offerId <= 0) { throw new \LogicException('Neue Angebotsgrundausstattung benötigt die Anlagetransaktion.'); }
        $authorize = self::authority($pdo, $actor, $tenant);
        $authorize();
        $columns = DatabaseSchema::columns($pdo, 'offer_blocks');
        $query = $pdo->prepare('SELECT * FROM offer_blocks WHERE is_active=1 AND code IN ('.implode(',', array_fill(0, count(self::CODES), '?')).')'
            .(isset($columns['deleted_at']) ? ' AND deleted_at IS NULL' : '').' ORDER BY sort_order,id LOCK IN SHARE MODE');
        $query->execute(self::CODES);
        $blocks = $query->fetchAll(PDO::FETCH_ASSOC);
        if (array_diff(self::CODES, array_column($blocks, 'code'))) {
            throw new OfferCreationTemplateException('Die Grundbausteine für Deckblatt, Einleitung und Kontakt sind nicht vollständig aktiv verfügbar. Bitte die Bausteinverwaltung prüfen. Das Angebot wurde nicht angelegt; Ihre Eingaben bleiben erhalten.');
        }
        $existing = $pdo->prepare('SELECT id FROM offer_block_instances WHERE offer_id=? LIMIT 1');
        $existing->execute([$offerId]);
        if ($existing->fetchColumn()) { throw new \LogicException('Grundausstattung darf nur bei der Neuanlage eingefügt werden.'); }
        $layout = new OfferStructureLayout(array_column(OfferStructureService::defaultRules(), null, 'area_key'));
        foreach ($blocks as $index => $block) {
            $config = OfferBlockDataService::config($block);
            $hint = isset($config['page']) ? 'Seite '.$config['page'] : (isset($config['page_from']) ? 'ab Seite '.$config['page_from'] : null);
            OfferBlockInstanceService::create($pdo, $block, $offerId, ($index + 1) * 10, $actor, $hint, $layout->area($block));
        }
        $query = $pdo->prepare('SELECT id,block_code,data_json FROM offer_block_instances WHERE offer_id=? ORDER BY id');
        $query->execute([$offerId]);
        $created = array_column($query->fetchAll(PDO::FETCH_ASSOC), null, 'block_code');
        $group = $created['wenzel.contact_group'];
        $children = array_map(static fn(string $code): int => (int)$created[$code]['id'], array_slice(self::CODES, 3));
        $data = json_decode((string)$group['data_json'], true, flags: JSON_THROW_ON_ERROR);
        $data['contact_child_ids'] = $children;
        $data['contact_child_ids_touched'] = true;
        $data['contact_child_suppressed_sources'] = [];
        $pdo->prepare('UPDATE offer_block_instances SET data_json=? WHERE offer_id=? AND id=?')
            ->execute([json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $offerId, (int)$group['id']]);
        if (isset(DatabaseSchema::columns($pdo, 'offer_block_instances')['structure_parent_id'])) {
            $pdo->prepare('UPDATE offer_block_instances SET structure_parent_id=? WHERE offer_id=? AND id IN (?,?,?)')
                ->execute([(int)$group['id'], $offerId, ...$children]);
        }
        if ($tenant !== null) {
            $offer = $pdo->prepare('SELECT * FROM offers WHERE id=? AND tenant_id=?');
            $offer->execute([$offerId, $tenant]);
            $offerRow = $offer->fetch(PDO::FETCH_ASSOC);
            if (!$offerRow) { throw new \DomainException('Das neue Angebot gehört nicht zum gewählten Mandanten.'); }
            $rows = $pdo->prepare('SELECT * FROM offer_block_instances WHERE offer_id=? ORDER BY id');
            $rows->execute([$offerId]);
            // Same content check as block insertion in the tenant path: only local references, permitted blocks.
            (new \App\Tenancy\TenantOfferCalculationAccess($pdo))->validate($tenant, ['offer'=>$offerRow, 'offer_block_instances'=>$rows->fetchAll(PDO::FETCH_ASSOC)]);
        }
        $authorize();
        $pdo->prepare('INSERT INTO audit_logs (user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,?,?,?,?,NOW())')
            ->execute([$actor, 'offer.blocks.initialized', 'offer', (string)$offerId,
                json_encode(['codes'=>self::CODES, 'instance_ids'=>array_map('intval', array_column($created, 'id'))]
                    + ($tenant !== null ? ['tenant_id'=>$tenant] : []), JSON_THROW_ON_ERROR)]);
    }

    /** Current actor check, run before and after the writes in the same transaction. */
    private static function authority(PDO $pdo, int $actor, ?int $tenant): \Closure
    {
        if ($tenant === null) {
            \App\Tenancy\LegacyOfferAccess::requireLegacy();
            $legacy = new OfferServiceGroupService($pdo);
            return static fn() => $legacy->authorizeActor($actor, true);
        }
        $access = new \App\Tenancy\TenantOfferAccess($pdo);
        return static fn() => $access->requireAction($actor, $tenant, 'create');
    }
}
