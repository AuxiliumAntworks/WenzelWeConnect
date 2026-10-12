<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

/** Explicit clear action: preserve old instances and create fresh general defaults. */
final class OfferBlockResetService
{
    public function __construct(private readonly PDO $pdo) {}

    public function reset(int $offerId, int $actorId): array
    {
        if ($this->pdo->inTransaction()) { throw new \LogicException('Eigene Transaktion erforderlich.'); }
        \App\Tenancy\LegacyOfferAccess::requireLegacy();
        $this->pdo->beginTransaction();
        try {
            // Reuse the live legacy-offer authority, including SysadminAccess,
            // account/role checks and the existing offer editing lock.
            $authority = new OfferServiceGroupService($this->pdo);
            $authority->authorizeActor($actorId, true);
            $offerQuery = $this->pdo->prepare('SELECT * FROM offers WHERE id=? FOR UPDATE');
            $offerQuery->execute([$offerId]);
            $offer = $offerQuery->fetch(PDO::FETCH_ASSOC);
            if (!$offer) { throw new \DomainException('Angebot nicht verfügbar.'); }
            if (OfferEditLockService::isLocked($offer)) { throw new \DomainException('Das Angebot ist für die Bearbeitung gesperrt.'); }
            $lock = $this->pdo->prepare('SELECT id,is_enabled FROM offer_block_instances WHERE offer_id=? ORDER BY id FOR UPDATE');
            $lock->execute([$offerId]);
            $prior = $lock->fetchAll(PDO::FETCH_ASSOC);
            $cleared = count(array_filter($prior, static fn(array $row): bool => (int)$row['is_enabled'] === 1));
            $blocks = $this->pdo->query("SELECT * FROM offer_blocks WHERE is_active=1 AND code IN
                ('cover.customer','intro.signature','wenzel.contact_group','wenzel.contact_placeholder','wenzel.contact_persons_placeholder','wenzel.booking_contact_placeholder')
                ORDER BY sort_order,id LOCK IN SHARE MODE")->fetchAll(PDO::FETCH_ASSOC);
            if (!$blocks) { throw new \DomainException('Keine aktiven allgemeinen Standardbausteine verfügbar; das Angebot wurde nicht geleert.'); }
            $this->pdo->prepare('UPDATE offer_block_instances SET is_enabled=0,updated_by=?,updated_at=NOW() WHERE offer_id=? AND is_enabled=1')
                ->execute([$actorId, $offerId]);
            $layout = new OfferStructureLayout(array_column(OfferStructureService::defaultRules(), null, 'area_key'));
            foreach ($blocks as $index => $block) {
                $config = OfferBlockDataService::config($block);
                $hint = isset($config['page']) ? 'Seite '.$config['page'] : (isset($config['page_from']) ? 'ab Seite '.$config['page_from'] : null);
                OfferBlockInstanceService::create($this->pdo, $block, $offerId, ($index + 1) * 10, $actorId, $hint, $layout->area($block));
            }
            // Bind fresh contact children to the fresh group, never to disabled
            // instances or selections retained in the old offer copies.
            OfferContactBlockService::applyTemplateSelection($this->pdo, $offerId, $blocks);
            $active = $this->pdo->prepare('SELECT id,structure_area FROM offer_block_instances WHERE offer_id=? AND is_enabled=1 ORDER BY id');
            $active->execute([$offerId]);
            $created = $active->fetchAll(PDO::FETCH_ASSOC);
            $parentIds = array_column($created, 'id', 'structure_area');
            $parent = $this->pdo->prepare('UPDATE offer_block_instances SET structure_parent_id=? WHERE id=? AND offer_id=? AND is_enabled=1');
            foreach ($created as $row) {
                $parentArea = $layout->parentAreaForChild((string)$row['structure_area']);
                if ($parentArea !== '' && isset($parentIds[$parentArea])) { $parent->execute([$parentIds[$parentArea], $row['id'], $offerId]); }
            }
            $authority->authorizeActor($actorId, true);
            $result = ['count'=>$cleared, 'defaults_loaded'=>count($created), 'default_instance_ids'=>array_map('intval', array_column($created, 'id'))];
            // Unlike the best-effort legacy audit helper, failure here must roll
            // back the reset and the newly created defaults together.
            $this->pdo->prepare('INSERT INTO audit_logs (user_id,event_type,entity_type,entity_id,ip_address,user_agent,message,new_data,created_at) VALUES (?,?,?,?,?,?,NULL,?,NOW())')
                ->execute([$actorId, 'offer.blocks.cleared', 'offer', (string)$offerId, $_SERVER['REMOTE_ADDR'] ?? null, $_SERVER['HTTP_USER_AGENT'] ?? null, json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
            if (!$this->pdo->inTransaction()) { throw new \RuntimeException('Die Transaktion wurde unerwartet beendet.'); }
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }
}
