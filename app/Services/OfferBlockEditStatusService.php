<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

/** Resolves edit-status defaults and applies explicit status changes to existing instances. */
final class OfferBlockEditStatusService
{
    public static function options(): array {
        return [
            'open' => 'offen',
            'complete' => 'fertig',
            'skipped' => 'übersprungen',
        ];
    }

    public static function normalize(?string $status): string {
        $status = strtolower(trim((string)$status));
        return array_key_exists($status, self::options()) ? $status : 'open';
    }

    public static function label(?string $status): string {
        $status = self::normalize($status);
        return self::options()[$status] ?? 'offen';
    }

    public static function defaultForBlock(array $block): string {
        $code = strtolower(trim((string)($block['block_code'] ?? $block['library_code'] ?? $block['code'] ?? '')));
        $group = strtolower(trim((string)($block['group_code'] ?? $block['resolved_group_code'] ?? $block['library_group_code'] ?? '')));
        $type = strtolower(trim((string)($block['block_type'] ?? '')));
        $name = strtolower(trim((string)(($block['library_name'] ?? '') . ' ' . ($block['name'] ?? '') . ' ' . ($block['title'] ?? ''))));
        $editor = method_exists(\App\Services\OfferBlockEditorRegistry::class, 'kind') ? \App\Services\OfferBlockEditorRegistry::kind($block) : strtolower(trim((string)(\App\Services\OfferBlockDataService::config($block)['editor'] ?? '')));

        if ($code === 'wenzel.contact_persons_placeholder' || in_array($group, ['contact_persons','ansprechpartner'], true) || str_contains($name, 'ansprechpartner')) {
            return 'open';
        }

        $data = \App\Services\OfferBlockDataService::defaultData($block);
        foreach (['default_edit_status','edit_status_default','edit_status'] as $key) {
            if (array_key_exists($key, $data) && trim((string)$data[$key]) !== '') {
                return self::normalize((string)$data[$key]);
            }
        }

        // System-/Rahmenbausteine werden in Angeboten nicht fachlich bearbeitet.
        // Sie gelten beim Laden als fertig, sofern in den Einstellungen nichts anderes definiert wurde.
        if (in_array($editor, ['contact_group','contact_placeholder','logistics_group'], true)) { return 'complete'; }
        if (in_array($code, ['cover.customer','terms.conditions','logistics.services','logistics.bundle','logistik.leistungen','logistics.payment_terms','wenzel.contact_group','wenzel.contact_placeholder','wenzel.booking_contact_placeholder'], true)) { return 'complete'; }
        if (str_starts_with($code, 'terms.')) { return 'complete'; }
        if ($type === 'terms') { return 'complete'; }
        if (in_array($group, ['cover','terms','bedingungen','conditions','contact','contacts','company_contact','booking_contact','contact_group','contacts_group','kontakt_gesamt','logistics_group','logistik_leistungen'], true)) { return 'complete'; }
        if (str_contains($name, 'deckblatt') || str_contains($name, 'kontakt') || str_contains($name, 'logistikbaustein') || str_contains($name, 'logistik-leistungen') || str_contains($name, 'übernahmebedingungen') || str_contains($name, 'uebernahmebedingungen') || str_contains($name, 'offert') || str_contains($name, 'bedingungen für tagespreise') || str_contains($name, 'bedingungen fuer tagespreise')) { return 'complete'; }

        return 'open';
    }

    public static function applyDefaultToInstances(PDO $pdo, int $blockId, string $status, ?int $actorId): int {
        $status = self::normalize($status);
        if ($blockId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances') || !isset(\App\Core\DatabaseSchema::cachedColumns($pdo, 'offer_block_instances')['edit_status'])) {
            return 0;
        }
        $params = [':status' => $status, ':block_id' => $blockId, ':updated_by' => $actorId];
        $sql = 'UPDATE offer_block_instances SET edit_status=:status, updated_by=:updated_by, updated_at=NOW() WHERE block_id=:block_id AND is_enabled=1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->rowCount();
    }
}
