<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferContactBlockService
{
    public static function outputRoles(array $data, ?array $legacyDefaults = null): array {
        $supported = ['processor','sales','dispatcher','area_lead'];
        $configured = $data['contact_output_roles'] ?? null;
        if (!is_array($configured)) {
            $defaults = $legacyDefaults ?? array_fill_keys($supported, 1);
            return array_map(static fn(string $role): int => !empty($defaults[$role]) ? 1 : 0, array_combine($supported, $supported));
        }
        $roles = [];
        foreach ($supported as $role) { $roles[$role] = !empty($configured[$role]) ? 1 : 0; }
        return $roles;
    }

    public static function isGroup(array $block): bool {
        return \App\Services\OfferBlockEditorRegistry::kind($block) === 'contact_group';
    }

    public static function placeholderSource(array $block, array $data = []): string {
        $config = \App\Services\OfferBlockDataService::config($block);
        $defaultSource = \App\Services\OfferBlockEditorRegistry::contactPlaceholderDefaultSource($block);
        $source = strtolower(trim((string)($data['placeholder_source'] ?? $config['placeholder_source'] ?? $config['source'] ?? '')));

        // Der konkrete Baustein gewinnt immer gegen alte/verschleppte data_json-Werte.
        // Dadurch kann ein Ansprechpartner-Block nicht mehr versehentlich Firmendaten ausgeben.
        if ($defaultSource === 'booking_contact') {
            return 'booking_contact';
        }
        if ($defaultSource === 'contact_persons') {
            return 'contact_persons';
        }
        if ($defaultSource === 'company_contact') {
            return 'company_contact';
        }

        if ($source === '') {
            return $defaultSource;
        }
        if (in_array($source, ['booking_contact','booking_contacts','auftragsbuchung','order_booking'], true)) {
            return 'booking_contact';
        }
        if (in_array($source, ['contact_persons','ansprechpartner','wenzel_contacts','offer_contacts'], true)) {
            return 'contact_persons';
        }
        if (in_array($source, ['company_contact','corporate_contact','company','firma','firmenkontakt'], true)) {
            return 'company_contact';
        }
        return $defaultSource;
    }

    public static function isCompany(array $block): bool {
        return \App\Services\OfferBlockEditorRegistry::isContactPlaceholder($block) && self::placeholderSource($block, \App\Services\OfferBlockDataService::effectiveInstanceData($block)) === 'company_contact';
    }

    public static function isPersons(array $block): bool {
        return \App\Services\OfferBlockEditorRegistry::isContactPlaceholder($block) && self::placeholderSource($block, \App\Services\OfferBlockDataService::effectiveInstanceData($block)) === 'contact_persons';
    }

    public static function isBooking(array $block): bool {
        return \App\Services\OfferBlockEditorRegistry::isContactPlaceholder($block) && self::placeholderSource($block, \App\Services\OfferBlockDataService::effectiveInstanceData($block)) === 'booking_contact';
    }

    public static function childIds(array $blocks): array {
        $ids = [];
        foreach ($blocks as $block) {
            $id = (int)($block['id'] ?? 0);
            if ($id <= 0) { continue; }
            if (\App\Services\OfferStructureService::parentAreaForChild(\App\Services\OfferStructureService::area($block)) === 'contact_container') {
                $ids[$id] = true;
            }
        }
        return $ids;
    }

    public static function selectedChildIds(array $contactBlock): array {
        // v522: nur Legacy. Die Struktur-Engine ordnet Kinder regelbasiert zu.
        $data = \App\Services\OfferBlockDataService::effectiveInstanceData($contactBlock);
        $raw = $data['contact_child_ids'] ?? [];
        if (!is_array($raw)) { $raw = []; }
        $ids = [];
        foreach ($raw as $id) { $id=(int)$id; if ($id>0) { $ids[$id]=true; } }
        return $ids;
    }

    public static function childIdsAssignedElsewhere(PDO $pdo, int $offerId, int $currentContactBlockId = 0): array {
        return [];
    }

    public static function blockCodeForKey(string $key): string {
        return match ($key) {
            'company', 'company_contact' => 'wenzel.contact_placeholder',
            'persons', 'contact_persons', 'ansprechpartner' => 'wenzel.contact_persons_placeholder',
            'booking', 'booking_contact', 'auftragskontakt' => 'wenzel.booking_contact_placeholder',
            default => '',
        };
    }

    public static function childDeletedOrSuppressed(PDO $pdo, int $offerId, string $key): bool {
        if ($offerId <= 0 || !db_table_exists($pdo, 'offer_block_instances')) { return false; }
        $code = self::blockCodeForKey($key);
        if ($code === '') { return false; }
        $source = match ($key) {
            'company', 'company_contact' => 'company_contact',
            'persons', 'contact_persons', 'ansprechpartner' => 'contact_persons',
            'booking', 'booking_contact', 'auftragskontakt' => 'booking_contact',
            default => $key,
        };
        try {
            $groupStmt = $pdo->prepare('SELECT data_json FROM offer_block_instances WHERE offer_id=:offer_id AND block_code="wenzel.contact_group" AND COALESCE(is_enabled,1)=1 ORDER BY id DESC LIMIT 1');
            $groupStmt->execute([':offer_id'=>$offerId]);
            $groupData = json_decode((string)($groupStmt->fetchColumn() ?: ''), true);
            if (is_array($groupData)) {
                $suppressed = (array)($groupData['contact_child_suppressed_sources'] ?? []);
                if (in_array($source, array_map('strval', $suppressed), true)) { return true; }
            }

            $stmt = $pdo->prepare('SELECT COUNT(*) FROM offer_block_instances WHERE offer_id=:offer_id AND block_code=:code AND COALESCE(is_enabled,1)=0');
            $stmt->execute([':offer_id'=>$offerId, ':code'=>$code]);
            return (int)$stmt->fetchColumn() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    public static function groupSections(array $blocks, array $contactBlock = []): array {
        $sections = ['company'=>[], 'persons'=>[], 'booking'=>[]];
        foreach (\App\Services\OfferStructureService::sortBlocks($blocks) as $block) {
            if (\App\Services\OfferStructureService::area($block) === 'contact_container') { continue; }
            $area = \App\Services\OfferStructureService::area($block);
            if ($area === 'contact_company') { $sections['company'][] = $block; continue; }
            if ($area === 'contact_persons') { $sections['persons'][] = $block; continue; }
            if ($area === 'contact_booking') { $sections['booking'][] = $block; continue; }
        }
        return $sections;
    }

    public static function sectionsForOutput(array $blocks, array $contactBlock = []): array {
        $rawSections = self::groupSections($blocks, $contactBlock);
        $filteredSections = \App\Services\OfferBlockOrderingService::filterSectionsByParentNumber($rawSections, $contactBlock);
        $sections = $filteredSections;
        foreach (['company','persons','booking'] as $sectionKey) {
            if (empty($sections[$sectionKey]) && !empty($rawSections[$sectionKey])) {
                $sections[$sectionKey] = $rawSections[$sectionKey];
            }
        }

        return $sections;
    }
}
