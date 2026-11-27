<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;
use PDO;

/**
 * Einstellungsseite „Projekt- u. Sondertransporte“ (Nutzerentscheidung 26.11.2026): globaler Katalog der Punkte
 * „In der Frachtpauschale inkludiert / nicht inkludiert“, gespeichert in default_data_json des Bausteins.
 * Gespeicherte Angebote behalten ihren Stand; neue Bausteine übernehmen den Katalog beim Einfügen.
 */
final class SpecialTransportSettingsService
{
    /** Bausteine mit diesem Editor (in der Regel genau „special.transport“). */
    public function blocks(PDO $pdo): array
    {
        $rows = $pdo->query("SELECT id, code, name, is_active, config_json, default_data_json FROM offer_blocks WHERE code='special.transport' OR config_json LIKE '%special_transport%' ORDER BY name, id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_values(array_filter($rows, static fn(array $block): bool => OfferBlockEditorRegistry::kind($block) === 'special_transport'));
    }

    public function catalog(array $block): array
    {
        return SpecialTransportOfferService::catalogFromBlock(['default_data_json' => $block['default_data_json'] ?? '']);
    }

    public function revision(array $block): string
    {
        return hash('sha256', (string)($block['default_data_json'] ?? ''));
    }

    /**
     * @throws SpecialTransportValidationException bei ungültigen Eingaben (Feld wird markiert)
     * @throws DomainException bei fehlendem Baustein oder zwischenzeitlicher Änderung
     * @return array{included:int,excluded:int}
     */
    public function save(PDO $pdo, int $blockId, array $post, int $userId): array
    {
        if (!isset($post['special_transport_catalog_present'])) { throw new DomainException('Das Formular ist unvollständig. Bitte die Seite neu laden.'); }
        $catalog = SpecialTransportOfferService::catalogFromPost($post);
        $stmt = $pdo->prepare('SELECT id, code, config_json, default_data_json FROM offer_blocks WHERE id=:id');
        $stmt->execute([':id' => $blockId]);
        $block = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$block || OfferBlockEditorRegistry::kind($block) !== 'special_transport') {
            throw new DomainException('Baustein „Projekt- u. Sondertransporte“ nicht gefunden.');
        }
        if (!hash_equals($this->revision($block), (string)($post['revision'] ?? ''))) {
            throw new DomainException('Der Katalog wurde inzwischen geändert. Bitte die Seite neu laden und die Änderungen erneut eintragen.');
        }
        $raw = (string)($block['default_data_json'] ?? '');
        $data = $raw === '' ? [] : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) { throw new DomainException('Die gespeicherten Bausteinvorgaben sind ungültig.'); }
        $section = is_array($data[SpecialTransportOfferService::KEY] ?? null) ? $data[SpecialTransportOfferService::KEY] : [];
        $section['catalog'] = $catalog;
        $data[SpecialTransportOfferService::KEY] = $section;
        $data['editor'] = SpecialTransportOfferService::EDITOR;
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        // Geladenen Stand mitvergleichen, damit eine parallele Änderung nicht überschrieben wird.
        $update = $pdo->prepare("UPDATE offer_blocks SET default_data_json=:data, updated_at=CURRENT_TIMESTAMP WHERE id=:id AND COALESCE(default_data_json, '')=:previous");
        $update->execute([':data' => $json, ':id' => $blockId, ':previous' => $raw]);
        if ($update->rowCount() === 0 && $json !== $raw) {
            throw new DomainException('Der Katalog wurde inzwischen geändert. Bitte die Seite neu laden.');
        }
        return ['included' => count($catalog['included']), 'excluded' => count($catalog['excluded'])];
    }
}
