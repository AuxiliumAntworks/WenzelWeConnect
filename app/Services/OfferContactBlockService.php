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

    /** Contact-only projection of effectiveInstanceData; no unrelated warehouse catalog expansion. */
    public static function pdfData(array $block): array {
        $raw = json_decode((string)($block['data_json'] ?? ''), true);
        $raw = is_array($raw) ? $raw : [];
        $defaults = OfferBlockDataService::libraryDefaultDataFromJoin($block);
        $data = [];
        foreach (['booking_headline','booking_intro_text','booking_footer_text'] as $key) {
            $value = (string)($raw[$key] ?? '');
            $data[$key] = $value === '' ? ($defaults[$key] ?? '') : $value;
        }
        // The existing normalizer does not pass raw contact_output_roles through;
        // personsForPdf still applies the saved offer-wide role controls.
        $config = OfferBlockDataService::config($block);
        $data['placeholder_source'] = $defaults['placeholder_source'] ?? $config['placeholder_source'] ?? $config['source'] ?? OfferBlockEditorRegistry::contactPlaceholderDefaultSource($block);
        return $data;
    }

    public static function isCompany(array $block): bool {
        return \App\Services\OfferBlockEditorRegistry::isContactPlaceholder($block) && self::placeholderSource($block) === 'company_contact';
    }

    public static function isPersons(array $block): bool {
        return \App\Services\OfferBlockEditorRegistry::isContactPlaceholder($block) && self::placeholderSource($block) === 'contact_persons';
    }

    public static function isBooking(array $block): bool {
        return \App\Services\OfferBlockEditorRegistry::isContactPlaceholder($block) && self::placeholderSource($block) === 'booking_contact';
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

    public static function childDeletedOrSuppressed(PDO $pdo, int $offerId, string $key, bool $strict = false): bool {
        if ($offerId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances')) { return false; }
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
        } catch (Throwable $error) {
            if ($strict) { throw $error; }
            return false;
        }
    }

    public static function groupSections(array $blocks, array $contactBlock = [], ?OfferStructureLayout $layout = null): array {
        $sections = ['company'=>[], 'persons'=>[], 'booking'=>[], 'acceptance'=>[]];
        foreach (($layout ? $layout->sortBlocks($blocks) : \App\Services\OfferStructureService::sortBlocks($blocks)) as $block) {
            if (($layout ? $layout->area($block) : \App\Services\OfferStructureService::area($block)) === 'contact_container') { continue; }
            $area = $layout ? $layout->area($block) : \App\Services\OfferStructureService::area($block);
            if ($area === 'contact_company') { $sections['company'][] = $block; continue; }
            if ($area === 'contact_persons') { $sections['persons'][] = $block; continue; }
            if ($area === 'contact_booking') { $sections['booking'][] = $block; continue; }
            if ($area === 'contact_acceptance' && (int)($block['is_enabled'] ?? 1) === 1) {
                // Use actual structure ownership, including legacy assignments, for repeated contact groups.
                $sections['acceptance'][] = $block;
            }
        }
        if ($sections['acceptance'] && (int)($contactBlock['id'] ?? 0) > 0) {
            $layout ??= new OfferStructureLayout(OfferStructureService::rules());
            $allowed = [];
            foreach ($layout->units($blocks) as $unit) {
                if ((int)($unit['parent']['id'] ?? 0) !== (int)$contactBlock['id']) { continue; }
                foreach ($unit['children'] as $child) { $allowed[(int)$child['id']] = true; }
            }
            $sections['acceptance'] = array_values(array_filter($sections['acceptance'], static fn(array $child): bool => isset($allowed[(int)$child['id']])));
        }
        return $sections;
    }

    /** Contact PDF sections, including legacy fallbacks, follow global structure order. */
    public static function orderedSectionLabels(?OfferStructureLayout $layout = null): array {
        $labels = ['company'=>'Unternehmen', 'persons'=>'Ansprechpartner', 'booking'=>'Auftragskontakt'];
        $areas = ['company'=>'contact_company', 'persons'=>'contact_persons', 'booking'=>'contact_booking'];
        $order = $layout ? [] : OfferBlockOrderingService::templateStructureOrderMap();
        if ($layout) foreach ($areas as $area) {
            $rule = $layout->rule($area);
            $order[$area] = [(int)($rule['sort_order'] ?? 999999), (int)($rule['id'] ?? 0)];
        }
        uksort($labels, static fn(string $a, string $b): int =>
            ($order[$areas[$a]] ?? 999999) <=> ($order[$areas[$b]] ?? 999999));
        return $labels;
    }

    public static function sectionsForOutput(array $blocks, array $contactBlock = [], ?OfferStructureLayout $layout = null): array {
        $rawSections = self::groupSections($blocks, $contactBlock, $layout);
        $filteredSections = \App\Services\OfferBlockOrderingService::filterSectionsByParentNumber($rawSections, $contactBlock);
        $sections = $filteredSections;
        foreach (['company','persons','booking'] as $sectionKey) {
            if (empty($sections[$sectionKey]) && !empty($rawSections[$sectionKey])) {
                $sections[$sectionKey] = $rawSections[$sectionKey];
            }
        }

        return $sections;
    }

    public static function ensureChildren(PDO $pdo, int $offerId, ?int $actorId): void {
        try {
            if ($offerId <= 0) { return; }
            OfferContactCatalogService::ensureContactGroup($pdo);
            OfferContactCatalogService::ensureBookingPlaceholder($pdo);
            $groupStmt=$pdo->prepare('SELECT id,data_json FROM offer_block_instances WHERE offer_id=:offer_id AND block_code="wenzel.contact_group" AND is_enabled=1 ORDER BY id DESC LIMIT 1');
            $groupStmt->execute([':offer_id'=>$offerId]); $group=$groupStmt->fetch();
            if (!$group) { return; }
            $groupId=(int)$group['id'];
            $codes=['wenzel.contact_placeholder','wenzel.contact_persons_placeholder','wenzel.booking_contact_placeholder'];
            $data=json_decode((string)($group['data_json']??''),true); if(!is_array($data)){$data=[];}
            $suppressedSources=array_map('strval', (array)($data['contact_child_suppressed_sources'] ?? []));
            $childIds=[];
            foreach($codes as $code){
                $source=\App\Services\OfferBlockEditorRegistry::contactPlaceholderDefaultSource(['code'=>$code, 'block_code'=>$code]);
                if ($source !== '' && in_array($source, $suppressedSources, true)) { continue; }
                $st=$pdo->prepare('SELECT id FROM offer_block_instances WHERE offer_id=:offer_id AND block_code=:code AND is_enabled=1 ORDER BY id ASC LIMIT 1');
                $st->execute([':offer_id'=>$offerId, ':code'=>$code]); $iid=(int)$st->fetchColumn();
                if(!$iid){
                    // Wenn ein Child-Baustein bereits deaktiviert ist, wurde er im Angebot
                    // bewusst entfernt. Die PDF-/Struktur-Sicherung darf ihn nicht wieder
                    // automatisch anlegen.
                    $disabled=$pdo->prepare('SELECT id FROM offer_block_instances WHERE offer_id=:offer_id AND block_code=:code AND COALESCE(is_enabled,1)=0 ORDER BY updated_at DESC, id DESC LIMIT 1');
                    $disabled->execute([':offer_id'=>$offerId, ':code'=>$code]);
                    if ((int)$disabled->fetchColumn() > 0) { continue; }

                    $b=$pdo->prepare('SELECT * FROM offer_blocks WHERE code=:code AND is_active=1 LIMIT 1'); $b->execute([':code'=>$code]); $block=$b->fetch();
                    if($block){ $mx=$pdo->prepare('SELECT COALESCE(MAX(sort_order),0)+10 FROM offer_block_instances WHERE offer_id=:offer_id'); $mx->execute([':offer_id'=>$offerId]); \App\Services\OfferBlockInstanceService::create($pdo,$block,$offerId,(int)$mx->fetchColumn(),$actorId,null); $st->execute([':offer_id'=>$offerId, ':code'=>$code]); $iid=(int)$st->fetchColumn(); }
                }
                if($iid){ $childIds[]=$iid; }
            }
            $data['editor']='contact_group'; $data['loaded_from_block']=true; $data['contact_child_ids']=array_values(array_unique($childIds)); $data['contact_child_ids_touched']=true; $data['contact_child_suppressed_sources']=$suppressedSources;
            $pdo->prepare('UPDATE offer_block_instances SET data_json=:j, updated_at=NOW() WHERE id=:id')->execute([':j'=>json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), ':id'=>$groupId]);
        } catch (Throwable $e) {}
    }

    public static function applyTemplateSelection(PDO $pdo, int $offerId, array $templateBlocks): void {
        if ($offerId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances')) { return; }

        $hasContactGroup = false;
        $includedSources = [];
        foreach ($templateBlocks as $block) {
            $code = (string)($block['code'] ?? $block['block_code'] ?? '');
            if ($code === 'wenzel.contact_group') { $hasContactGroup = true; }
            if (in_array($code, ['wenzel.contact_placeholder','wenzel.contact_persons_placeholder','wenzel.booking_contact_placeholder'], true)) {
                $src = \App\Services\OfferBlockEditorRegistry::contactPlaceholderDefaultSource(['code'=>$code, 'block_code'=>$code]);
                if ($src !== '') { $includedSources[$src] = true; }
            }
        }
        if (!$hasContactGroup) { return; }

        $groupStmt = $pdo->prepare('SELECT id,data_json FROM offer_block_instances WHERE offer_id=:offer_id AND block_code="wenzel.contact_group" AND COALESCE(is_enabled,1)=1 ORDER BY id DESC LIMIT 1');
        $groupStmt->execute([':offer_id'=>$offerId]);
        $group = $groupStmt->fetch() ?: [];
        if (!$group) { return; }

        $sourceCodes = [
            'company_contact' => 'wenzel.contact_placeholder',
            'contact_persons' => 'wenzel.contact_persons_placeholder',
            'booking_contact' => 'wenzel.booking_contact_placeholder',
        ];
        $childIds = [];
        foreach ($sourceCodes as $source => $code) {
            if (empty($includedSources[$source])) { continue; }
            $st = $pdo->prepare('SELECT id FROM offer_block_instances WHERE offer_id=:offer_id AND block_code=:code AND COALESCE(is_enabled,1)=1 ORDER BY id ASC LIMIT 1');
            $st->execute([':offer_id'=>$offerId, ':code'=>$code]);
            $childId = (int)$st->fetchColumn();
            if ($childId > 0) { $childIds[] = $childId; }
        }
        $suppressed = [];
        foreach (array_keys($sourceCodes) as $source) {
            if (empty($includedSources[$source])) { $suppressed[] = $source; }
        }

        $data = json_decode((string)($group['data_json'] ?? ''), true);
        if (!is_array($data)) { $data = []; }
        $data['editor'] = 'contact_group';
        $data['loaded_from_block'] = true;
        $data['contact_child_ids'] = array_values(array_unique($childIds));
        $data['contact_child_ids_touched'] = true;
        $data['contact_child_suppressed_sources'] = array_values(array_unique($suppressed));

        $pdo->prepare('UPDATE offer_block_instances SET data_json=:j, updated_at=NOW() WHERE id=:id')
            ->execute([':j'=>json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), ':id'=>(int)$group['id']]);
    }
}
