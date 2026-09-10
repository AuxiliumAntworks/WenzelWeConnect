<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use DomainException;

/** Maintains library defaults without changing existing offer snapshots. */
final class SeaFreightSettingsService
{
    public function blocks(PDO $pdo): array
    {
        return array_values(array_filter(
            $pdo->query('SELECT * FROM offer_blocks ORDER BY name, id')->fetchAll(PDO::FETCH_ASSOC),
            static fn(array $block): bool => empty($block['deleted_at'])
                && OfferBlockEditorRegistry::kind($block) === 'sea_freight'
        ));
    }

    public function defaults(array $block): array
    {
        $data = json_decode((string)($block['default_data_json'] ?? ''), true);
        return is_array($data['sea_freight'] ?? null) ? $data['sea_freight'] : [];
    }

    public function revision(array $block): string
    {
        return hash('sha256', (string)($block['default_data_json'] ?? ''));
    }

    public function save(PDO $pdo, int $blockId, array $post, int $userId): void
    {
        $stmt = $pdo->prepare('SELECT * FROM offer_blocks WHERE id=:id');
        $stmt->execute([':id'=>$blockId]);
        $block = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$block || !empty($block['deleted_at']) || OfferBlockEditorRegistry::kind($block) !== 'sea_freight') {
            throw new DomainException('Seefracht-Baustein nicht gefunden.');
        }
        if (!hash_equals($this->revision($block), (string)($post['revision'] ?? ''))) {
            throw new DomainException('Die Vorgaben wurden inzwischen geändert. Bitte die Seite neu laden und die Änderungen erneut eintragen.');
        }
        foreach (['sea_carrier_options_present', 'sea_incoterm_definitions_present', 'sea_default_incoterm_legend_setting_present', 'sea_extra_definitions_present'] as $marker) {
            if (!isset($post[$marker])) { throw new DomainException('Das Formular ist unvollständig. Bitte die Seite neu laden.'); }
        }
        $raw = (string)($block['default_data_json'] ?? '');
        $data = $raw === '' ? [] : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) { throw new DomainException('Die gespeicherten Bausteinvorgaben sind ungültig.'); }
        $sea = $this->defaults($block);
        $sea['extra_definitions'] = SeaFreightOfferService::definitionsFromPost($post['sea_extra_definitions'] ?? []);
        $sea['carrier_options'] = SeaFreightOfferService::carrierOptionsFromPost($post['sea_carrier_options'] ?? []);
        $sea['incoterm_definitions'] = SeaFreightOfferService::incotermDefinitionsFromPost($post['sea_incoterm_definitions'] ?? []);
        $sea['show_incoterm_legend_pdf'] = isset($post['sea_default_show_incoterm_legend_pdf']);
        $data['sea_freight'] = $sea;
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        // Compare the loaded JSON as well, so a concurrent edit cannot be overwritten.
        $update = $pdo->prepare("UPDATE offer_blocks SET default_data_json=:data, updated_by=:user, updated_at=CURRENT_TIMESTAMP WHERE id=:id AND COALESCE(default_data_json, '')=:previous");
        $update->execute([':data'=>$json, ':user'=>$userId, ':id'=>$blockId, ':previous'=>$raw]);
        if ($update->rowCount() === 0 && $json !== $raw) {
            throw new DomainException('Die Vorgaben wurden inzwischen geändert. Bitte die Seite neu laden.');
        }
    }
}
