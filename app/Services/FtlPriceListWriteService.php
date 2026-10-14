<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\Auth;
use PDO;

/** Existing offer authority and state rules, rechecked while holding the write locks. */
final class FtlPriceListWriteService
{
    public static function revision(array $block): string
    {
        $values = [];
        foreach (['id','offer_id','data_json','content','title','edit_status','updated_at','is_enabled'] as $key) $values[$key] = (string)($block[$key] ?? '');
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    public static function execute(PDO $pdo, int $actor, int $offer, int $blockId, string $revision, array $sets, array $params): void
    {
        if ($pdo->inTransaction()) throw new \LogicException('Eigene Transaktion erforderlich.');
        $pdo->beginTransaction();
        try {
            (new OfferServiceGroupService($pdo))->authorize($actor, $offer, true);
            if (Auth::isViewAsActive() && !Auth::can('offers.edit')) throw new \DomainException('Die gewählte Rollenansicht darf keine Angebote bearbeiten.');
            $statement = $pdo->prepare('SELECT obi.*, ob.config_json, ob.code AS library_code FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.id=? AND obi.offer_id=? FOR UPDATE');
            $statement->execute([$blockId, $offer]); $row = $statement->fetch(PDO::FETCH_ASSOC);
            if (!$row || !(int)($row['is_enabled'] ?? 1) || OfferBlockEditorRegistry::kind($row) !== 'ftl_price_list') throw new \DomainException('Komplettladung-Baustein nicht verfügbar.');
            if ($revision === '' || !hash_equals(self::revision($row), $revision)) {
                throw new \DomainException('Der Baustein wurde inzwischen geändert. Ihre Eingaben wurden nicht gespeichert. Bitte mit dem aktuellen Stand vergleichen.');
            }
            $statement = $pdo->prepare('UPDATE offer_block_instances SET '.implode(', ', $sets).' WHERE id=:id AND offer_id=:offer_id');
            $statement->execute($params);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($error instanceof \DomainException) throw new FtlPriceListValidationException($error->getMessage(), 0, $error);
            throw $error;
        }
    }
}
