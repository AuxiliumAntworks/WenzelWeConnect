<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

final class OfferValidationService
{
    public static function textIsEmpty(?string $value): bool {
        $value = trim((string)$value);
        if ($value === '') { return true; }
        if (function_exists('editorjs_is_json') && editorjs_is_json($value)) { $value = editorjs_plain_text($value); }
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = str_replace(["\xc2\xa0", '&nbsp;'], ' ', $value);
        $value = preg_replace('/\s+/u', '', $value) ?: '';
        return trim($value) === '';
    }
    
    public static function statusMeta(string $level): array {
        return match ($level) {
            'red' => ['label'=>'Rot','title'=>'Versand blockieren','class'=>'w-validation-red','badge'=>'w-badge-locked','icon'=>'ban'],
            'yellow' => ['label'=>'Gelb','title'=>'Prüfen','class'=>'w-validation-yellow','badge'=>'w-badge-disabled','icon'=>'warning'],
            default => ['label'=>'Grün','title'=>'OK','class'=>'w-validation-green','badge'=>'w-badge-active','icon'=>'check'],
        };
    }
    
    public static function addIssue(array &$result, string $level, string $title, string $message, string $actionUrl = '', string $actionLabel = 'Öffnen', array $meta = []): void {
        $issue = ['level'=>$level,'title'=>$title,'message'=>$message,'action_url'=>$actionUrl,'action_label'=>$actionLabel];
        foreach ($meta as $k=>$v) { $issue[$k]=$v; }
        $result['issues'][] = $issue;
        if ($level === 'red') { $result['red_count']++; }
        elseif ($level === 'yellow') { $result['yellow_count']++; }
        else { $result['green_count']++; }
    }
    
    public static function groupCandidateBlocks(PDO $pdo, string $groupCode, ?callable $authorizeRows = null): array {
        $groupCode = trim($groupCode);
        if ($groupCode === '' || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_blocks')) { return []; }
        try {
            $limit = $authorizeRows === null ? ' LIMIT 50' : '';
            $preferredByGroup = [
                'contact' => 'wenzel.contact_placeholder',
                'contact_persons' => 'wenzel.contact_persons_placeholder',
                'ansprechpartner' => 'wenzel.contact_persons_placeholder',
            ];
            if (isset($preferredByGroup[$groupCode])) {
                $stmt = $pdo->prepare('SELECT id, name, code, block_type, COALESCE(default_title,"") AS default_title, COALESCE(default_display_number,"") AS default_display_number, COALESCE(is_repeatable,0) AS is_repeatable FROM offer_blocks WHERE is_active=1 AND group_code=:code AND code=:placeholder ORDER BY sort_order, name, id'.$limit);
                $stmt->execute([':code'=>$groupCode, ':placeholder'=>$preferredByGroup[$groupCode]]);
                $rows = $stmt->fetchAll() ?: [];
                if ($authorizeRows !== null) { $rows = array_slice($authorizeRows($rows), 0, 50); }
                if ($rows) { return self::withServiceGroupScope($pdo, $rows); }
            }
            $stmt = $pdo->prepare('SELECT id, name, code, block_type, COALESCE(default_title,"") AS default_title, COALESCE(default_display_number,"") AS default_display_number, COALESCE(is_repeatable,0) AS is_repeatable FROM offer_blocks WHERE is_active=1 AND group_code=:code ORDER BY sort_order, name, id'.$limit);
            $stmt->execute([':code'=>$groupCode]);
            $rows = $stmt->fetchAll() ?: [];
            return self::withServiceGroupScope($pdo, $authorizeRows !== null ? array_slice($authorizeRows($rows), 0, 50) : $rows);
        } catch (Throwable $e) { return []; }
    }

    /**
     * Nutzerauftrag 10.11.2026: Prüfpunkt-Aktionen im Leistungsgruppenmodus benötigen je Kandidat,
     * ob eine Leistungsgruppe erforderlich ist und welche Leistungsarten zulässig sind.
     * Eine Abfrage je Kandidatenliste; der Schreibweg prüft die Zuordnung weiterhin selbst.
     */
    private static function withServiceGroupScope(PDO $pdo, array $rows): array {
        $ids = array_values(array_filter(array_map(static fn($r): int => (int)($r['id'] ?? 0), $rows)));
        if (!$ids) { return $rows; }
        try {
            $stmt = $pdo->prepare('SELECT * FROM offer_blocks WHERE id IN ('.implode(',', array_fill(0, count($ids), '?')).')');
            $stmt->execute($ids);
            $library = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) { $library[(int)$row['id']] = $row; }
        } catch (Throwable) { return $rows; }
        foreach ($rows as &$row) {
            $lib = $library[(int)($row['id'] ?? 0)] ?? null;
            if ($lib === null) { continue; }
            try {
                $row['requires_service_group'] = !OfferServiceGroupPolicy::isGeneral($lib);
                $row['service_group_kinds_allowed'] = OfferServiceGroupPolicy::kinds($lib);
            } catch (Throwable) {}
        }
        unset($row);
        return $rows;
    }
    
    public static function defaultBlockForGroup(PDO $pdo, int $offerId, string $groupCode): ?array {
        foreach (self::groupCandidateBlocks($pdo, $groupCode) as $block) {
            if (empty($block['is_repeatable'])) {
                try {
                    $exists=$pdo->prepare('SELECT COUNT(*) FROM offer_block_instances WHERE offer_id=:offer_id AND block_code=:code AND is_enabled=1');
                    $exists->execute([':offer_id'=>$offerId, ':code'=>(string)$block['code']]);
                    if ((int)$exists->fetchColumn() > 0) { continue; }
                } catch (Throwable $e) {}
            }
            return $block;
        }
        return null;
    }
    
    public static function requiredGroups(PDO $pdo): array {
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_groups') || !\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_groups','is_required_offer') || !\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_groups','is_required_pdf') || !\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_groups','is_validation_relevant')) { return []; }
        $stmt = $pdo->query('SELECT code,name,COALESCE(is_required_offer,0) AS is_required_offer,COALESCE(is_required_pdf,0) AS is_required_pdf,COALESCE(is_validation_relevant,1) AS is_validation_relevant FROM offer_block_groups WHERE is_active=1 AND code<>"corporate_contact" AND (COALESCE(is_required_offer,0)=1 OR COALESCE(is_required_pdf,0)=1 OR COALESCE(is_validation_relevant,1)=1) ORDER BY sort_order,name');
        return $stmt ? $stmt->fetchAll() : [];
    }
    
    public static function presentGroups(PDO $pdo, int $offerId): array {
        if (!\App\Services\OfferBlockReadinessService::editor($pdo)) { return []; }
        $stmt = $pdo->prepare('SELECT COALESCE(NULLIF(obi.group_code,""),NULLIF(ob.group_code,""),"") AS group_code, COALESCE(NULLIF(obi.block_code,""),NULLIF(ob.code,""),"") AS block_code, COUNT(*) AS cnt FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.offer_id=:id AND obi.is_enabled=1 GROUP BY COALESCE(NULLIF(obi.group_code,""),NULLIF(ob.group_code,""),""), COALESCE(NULLIF(obi.block_code,""),NULLIF(ob.code,""),"")');
        $stmt->execute([':id'=>$offerId]);
        $out=[];
        $add = static function(array &$target, string $key, int $count): void {
            $key = trim($key);
            if ($key === '') { return; }
            $target[$key] = ($target[$key] ?? 0) + $count;
        };
        foreach($stmt->fetchAll() as $row){
            $code=trim((string)($row['group_code']??''));
            $blockCode=trim((string)($row['block_code']??''));
            $count=(int)($row['cnt']??0);
    
            // Kontaktbausteine wurden historisch unter mehreren technischen Gruppencodes gespeichert.
            // Die Validierung muss die fachlich identischen Varianten als vorhanden anerkennen.
            if ($blockCode === 'wenzel.contact_group') {
                $add($out, 'contact_group', $count);
                continue;
            }
            if ($blockCode === 'wenzel.contact_persons_placeholder') {
                $add($out, 'contact_persons', $count);
                $add($out, 'ansprechpartner', $count);
                continue;
            }
            if ($blockCode === 'wenzel.booking_contact_placeholder') {
                $add($out, 'booking_contact', $count);
                $add($out, 'order_contact', $count);
                continue;
            }
            if ($blockCode === 'wenzel.contact_placeholder' || ($code === 'corporate_contact' && $blockCode === 'custom.text.kontaktdaten')) {
                foreach (['contact','company_contact','contact_corporate','corporate_contact','contact_company'] as $alias) {
                    $add($out, $alias, $count);
                }
                continue;
            }
    
            if($code!==''){ $add($out, $code, $count); }
        }
        return $out;
    }
    
    public static function blockHasContent(array $block, array $freightCountsByBlock, ?int $visibleContacts = null): bool {
        if (OfferBlockEditorRegistry::kind($block) === 'acceptance_signature') { return true; }
        // Zwischenblatt: die Überschrift fällt auf den Bausteinnamen zurück; der Freitext ist optional.
        if (OfferBlockEditorRegistry::isInterleaf($block)) { return true; }
        $blockCode = strtolower(trim((string)($block['block_code'] ?? '')));
        $groupCode = strtolower(trim((string)($block['group_code'] ?? '')));
        $type = strtolower(trim((string)($block['block_type'] ?? '')));
        $content = (string)($block['content'] ?? '');
        $data = [];
        $rawData = (string)($block['data_json'] ?? '');
        if ($rawData !== '') { $decoded=json_decode($rawData,true); if(is_array($decoded)){ $data=$decoded; } }
    
        if (\App\Services\OfferBlockEditorRegistry::isContactPlaceholder($block)) {
            $source = \App\Services\OfferContactBlockService::placeholderSource($block, $data);
            if ($source === 'contact_persons') {
                $offerId = (int)($block['offer_id'] ?? 0);
                if ($offerId <= 0) { return false; }
                if ($visibleContacts !== null) { return $visibleContacts > 0; }
                try {
                    $pdo = Database::pdo();
                    $visibleSql = \App\Services\OfferContactAssignmentService::visibleSql($pdo);
                    $stmt = $pdo->prepare('SELECT COUNT(*) FROM offer_contact_assignments WHERE offer_id=:id AND '.$visibleSql.'=1');
                    $stmt->execute([':id'=>$offerId]);
                    return (int)$stmt->fetchColumn() > 0;
                } catch (Throwable) { return false; }
            }
            return true;
        }
    
        if (OfferBlockEditorRegistry::kind($block) === 'ftl_price_list') {
            $list = FtlPriceListService::normalize($data['ftl_price_list'] ?? []);
            return $list['rows'] !== [] && trim($list['loading_place']) !== '';
        }
        if (\App\Services\OfferBlockEditorRegistry::isFreightMatrix($block)) {
            return ((int)($freightCountsByBlock[(int)$block['id']] ?? 0)) > 0;
        }
        if (str_contains($blockCode,'destination') || str_contains($groupCode,'destination') || $type === 'destination') {
            $dest = method_exists(\App\Services\OfferDestinationService::class, 'normalize') ? \App\Services\OfferDestinationService::normalize($data) : ($data['destinations'] ?? []);
            $pickup = $dest['pickup'] ?? []; $delivery = $dest['delivery'] ?? [];
            $pickupFilled = trim((string)($pickup['street']??'').(string)($pickup['zip']??'').(string)($pickup['city']??'').(string)($pickup['name']??'')) !== '';
            $deliveryFilled = trim((string)($delivery['street']??'').(string)($delivery['zip']??'').(string)($delivery['city']??'').(string)($delivery['name']??'')) !== '';
            return $pickupFilled && $deliveryFilled;
        }
        if (!self::textIsEmpty($content)) { return true; }
        if ($data) { $flat=json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?: ''; return !self::textIsEmpty($flat) && $flat !== '[]' && $flat !== '{}'; }
        return false;
    }
    
    public static function fuelSurchargeAvailable(PDO $pdo, int $offerId): bool
    {
        // Maßgeblich ist ausschließlich die Staffel im Treibstoff-Baustein.
        try {
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_blocks')) {
                $stmt = $pdo->query("SELECT default_data_json FROM offer_blocks WHERE code='surcharge.fuel' LIMIT 1");
                $raw = $stmt ? (string)$stmt->fetchColumn() : '';
                $data = $raw !== '' ? json_decode($raw, true) : null;
                if (is_array($data) && !empty($data['scale_rows']) && is_array($data['scale_rows'])) {
                    foreach ($data['scale_rows'] as $row) {
                        if (is_array($row) && trim(implode('', array_map('strval', $row))) !== '') { return true; }
                        if (!is_array($row) && trim((string)$row) !== '') { return true; }
                    }
                }
            }
        } catch (Throwable) {}
    
        // Bereits eingefügte Angebotsinstanzen behalten ihre eigene Staffel.
        try {
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_blocks')) {
                $stmt = $pdo->prepare("SELECT obi.data_json FROM offer_block_instances obi JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.offer_id=:offer_id AND obi.is_enabled=1 AND ob.code='surcharge.fuel' LIMIT 20");
                $stmt->execute([':offer_id'=>$offerId]);
                foreach ($stmt->fetchAll() as $r) {
                    $data = json_decode((string)($r['data_json'] ?? ''), true);
                    if (is_array($data) && !empty($data['scale_rows']) && is_array($data['scale_rows'])) {
                        foreach ($data['scale_rows'] as $row) {
                            if (is_array($row) && trim(implode('', array_map('strval', $row))) !== '') { return true; }
                            if (!is_array($row) && trim((string)$row) !== '') { return true; }
                        }
                    }
                }
            }
        } catch (Throwable) {}
    
        return false;
    }
    
    public static function euCountryCodes(): array {
        // Fallback nur fuer Installationen vor Migration 077.
        return ['AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','HU','IE','IT','LV','LT','LU','MT','NL','PL','PT','RO','SK','SI','ES','SE'];
    }
    
    public static function countryIsEu(string $countryCode, ?PDO $pdo = null): bool {
        $code = strtoupper(trim($countryCode));
        if ($code === '') { return true; }
    
        try {
            $pdo ??= Database::pdo();
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_countries') && \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'freight_countries', 'is_eu')) {
                $stmt = $pdo->prepare('SELECT is_eu FROM freight_countries WHERE country_code=:code LIMIT 1');
                $stmt->execute([':code'=>$code]);
                $value = $stmt->fetchColumn();
                if ($value !== false) {
                    return (int)$value === 1;
                }
            }
        } catch (Throwable) {}
    
        return in_array($code, self::euCountryCodes(), true);
    }
    
    public static function countryCodesFromValue(PDO $pdo, mixed $value, ?array $snapshotCountryMap = null): array {
        $rawValues = is_array($value) ? $value : [$value];
        $tokens = [];
        foreach ($rawValues as $rawValue) {
            if (is_array($rawValue)) {
                foreach (self::countryCodesFromValue($pdo, $rawValue, $snapshotCountryMap) as $nestedCode) { $tokens[$nestedCode] = $nestedCode; }
                continue;
            }
            $raw = trim((string)$rawValue);
            if ($raw === '') { continue; }
            $parts = \App\Services\SpotPriceRequestService::countryTokens($raw);
            foreach ($parts as $part) {
                $part = trim((string)$part);
                if ($part !== '') { $tokens[$part] = $part; }
            }
        }
    
        static $countryMap = null;
        if ($snapshotCountryMap === null && $countryMap === null) {
            $countryMap = [];
            try {
                if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_countries')) {
                    $rows = $pdo->query('SELECT country_code,name FROM freight_countries')->fetchAll();
                    foreach ($rows as $row) {
                        $code = strtoupper(trim((string)($row['country_code'] ?? '')));
                        $name = mb_strtolower(trim((string)($row['name'] ?? '')), 'UTF-8');
                        if ($code !== '') {
                            $countryMap[$code] = $code;
                            if ($name !== '') { $countryMap[$name] = $code; }
                        }
                    }
                }
            } catch (Throwable) {}
        }
    
        $lookupMap = $snapshotCountryMap ?? $countryMap;
        $codes = [];
        foreach ($tokens as $token) {
            $token = trim((string)$token);
            if ($token === '') { continue; }
            $upper = strtoupper($token);
            if (preg_match('/^[A-Z]{2}$/', $upper)) {
                $codes[$upper] = $upper;
                continue;
            }
            if (preg_match('/^([A-Z]{2})(?:\s|\-|$)/', $upper, $match)) {
                $codes[$match[1]] = $match[1];
                continue;
            }
            $lookup = mb_strtolower($token, 'UTF-8');
            if (!empty($lookupMap[$lookup])) {
                $code = (string)$lookupMap[$lookup];
                $codes[$code] = $code;
            }
        }
        return array_values($codes);
    }
    
    public static function destinationCountryCodes(PDO $pdo, int $offerId, ?array $snapshotCountryMap = null): array {
        $codes = [];
        try {
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances')) {
                $stmt = $pdo->prepare('SELECT obi.data_json FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.offer_id=:id AND obi.is_enabled=1 AND (COALESCE(NULLIF(obi.group_code,""),NULLIF(ob.group_code,""),"") IN ("destinationen","destinations","route_destinations") OR COALESCE(NULLIF(obi.block_code,""),NULLIF(ob.code,""),"") LIKE "%destination%")');
                $stmt->execute([':id'=>$offerId]);
                foreach ($stmt->fetchAll() as $row) {
                    $data = json_decode((string)($row['data_json'] ?? ''), true);
                    if (!is_array($data)) { continue; }
                    $dest = method_exists(\App\Services\OfferDestinationService::class, 'normalize') ? \App\Services\OfferDestinationService::normalize($data) : ($data['destinations'] ?? []);
                    foreach (['pickup','delivery'] as $role) {
                        $value = $dest[$role]['country'] ?? $dest[$role]['country_code'] ?? '';
                        foreach (self::countryCodesFromValue($pdo, $value, $snapshotCountryMap) as $code) { $codes[$code] = $code; }
                    }
                }
            }
        } catch (Throwable) {}
        try {
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_locations') && \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_locations','country_code')) {
                $stmt = $pdo->prepare('SELECT DISTINCT country_code FROM offer_locations WHERE offer_id=:id AND COALESCE(country_code,"")<>""');
                $stmt->execute([':id'=>$offerId]);
                foreach ($stmt->fetchAll() as $row) {
                    foreach (self::countryCodesFromValue($pdo, $row['country_code'] ?? '', $snapshotCountryMap) as $code) { $codes[$code] = $code; }
                }
            }
        } catch (Throwable) {}
        return array_values($codes);
    }
    
    public static function dailyPriceCountryCodes(PDO $pdo, int $offerId, array $structureBlocks = [], ?array $snapshotCountryMap = null): array {
        $codes = [];
        if (!$structureBlocks && true) {
            try { $structureBlocks = OfferStructureService::fetchBlocks($pdo, $offerId); } catch (Throwable) { $structureBlocks = []; }
        }
        foreach ($structureBlocks as $block) {
            if (!is_array($block) || !self::isDailyPriceBlock($block)) { continue; }
            foreach (self::spotRows($block, $snapshotCountryMap !== null ? [] : null) as $row) {
                foreach (['sender_country','sender_countries','from_country','recipient_country','recipient_countries','to_country'] as $key) {
                    if (!array_key_exists($key, $row)) { continue; }
                    foreach (self::countryCodesFromValue($pdo, $row[$key], $snapshotCountryMap) as $code) { $codes[$code] = $code; }
                }
            }
        }
        return array_values($codes);
    }
    
    public static function relationCountryCodes(PDO $pdo, int $offerId, array $structureBlocks = [], ?array $snapshotCountryMap = null): array {
        $codes = [];
        foreach (self::destinationCountryCodes($pdo, $offerId, $snapshotCountryMap) as $code) { $codes[$code] = $code; }
        foreach (self::dailyPriceCountryCodes($pdo, $offerId, $structureBlocks, $snapshotCountryMap) as $code) { $codes[$code] = $code; }
        if (!$structureBlocks && $snapshotCountryMap === null) $structureBlocks = OfferStructureService::fetchBlocks($pdo, $offerId);
        foreach ($structureBlocks as $block) {
            if (OfferBlockEditorRegistry::kind($block) !== 'ftl_price_list') continue;
            $raw = json_decode((string)($block['data_json'] ?? '{}'), true, 64, JSON_THROW_ON_ERROR);
            foreach (FtlPriceListService::normalize($raw['ftl_price_list'] ?? [])['rows'] as $row) $codes[$row['country']] = $row['country'];
        }
        return array_values($codes);
    }
    
    public static function nonEuCountryCodes(PDO $pdo, int $offerId, array $structureBlocks = [], ?array $snapshotCountryMap = null): array {
        $nonEu = [];
        foreach (self::relationCountryCodes($pdo, $offerId, $structureBlocks, $snapshotCountryMap) as $code) {
            if (!self::countryIsEu($code, $snapshotCountryMap !== null ? $pdo : null)) { $nonEu[$code] = $code; }
        }
        return array_values($nonEu);
    }
    
    public static function hasNonEuDestination(PDO $pdo, int $offerId, array $structureBlocks = []): bool {
        return self::nonEuCountryCodes($pdo, $offerId, $structureBlocks) !== [];
    }
    
    public static function customsBlockPresent(PDO $pdo, int $offerId): bool {
        try {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.offer_id=:id AND obi.is_enabled=1 AND (COALESCE(NULLIF(obi.group_code,""),NULLIF(ob.group_code,""),"")="customs" OR COALESCE(NULLIF(obi.block_code,""),NULLIF(ob.code,""),"")="customs.services")');
            $stmt->execute([':id'=>$offerId]);
            return (int)$stmt->fetchColumn() > 0;
        } catch (Throwable) { return false; }
    }
    
    public static function baseRuleDefaults(): array {
        return [
            'customer' => [
                'label' => 'Kunde zugeordnet',
                'description' => 'Das Angebot muss einem Kunden zugeordnet sein.',
                'group' => 'Grunddaten',
                'active' => 1,
                'level' => 'red',
            ],
            'customer_contact' => [
                'label' => 'Kunden-Ansprechpartner zugeordnet',
                'description' => 'Ein Ansprechpartner des Kunden muss ausgewählt sein.',
                'group' => 'Grunddaten',
                'active' => 1,
                'level' => 'red',
            ],
            'valid_until' => [
                'label' => 'Gültigkeit gesetzt',
                'description' => 'Ein Gültig-bis-Datum muss vorhanden sein. Abgelaufene Daten bleiben ein Hinweis.',
                'group' => 'Grunddaten',
                'active' => 1,
                'level' => 'red',
            ],
            'internal_contact' => [
                'label' => 'Wenzel-Ansprechpartner sichtbar',
                'description' => 'Mindestens ein interner Ansprechpartner soll im Angebot/PDF sichtbar sein.',
                'group' => 'Grunddaten',
                'active' => 1,
                'level' => 'yellow',
            ],
            'cover_customer' => [
                'label' => 'Deckblatt „Kundendaten“ vorhanden',
                'description' => 'Das Deckblatt ist eine globale Mindestanforderung und bleibt unnummeriert.',
                'group' => 'Mindeststruktur',
                'active' => 1,
                'level' => 'red',
            ],
            'contact_container' => [
                'label' => 'Hauptbaustein „Kontakt“ vorhanden',
                'description' => 'Der Kontakt-Überbaustein muss im Angebot enthalten sein.',
                'group' => 'Mindeststruktur',
                'active' => 1,
                'level' => 'red',
            ],
            'company_contact' => [
                'label' => 'Unterbaustein „Unternehmen“ vorhanden',
                'description' => 'Der Unternehmensbaustein muss dem Kontakt-Überbaustein zugeordnet sein.',
                'group' => 'Mindeststruktur',
                'active' => 1,
                'level' => 'red',
            ],
            'booking_contact' => [
                'label' => 'Unterbaustein „Auftragskontakt“ vorhanden',
                'description' => 'Der Auftragskontakt muss dem Kontakt-Überbaustein zugeordnet sein.',
                'group' => 'Mindeststruktur',
                'active' => 1,
                'level' => 'red',
            ],
            'non_eu_customs' => [
                'label' => 'Zollbaustein bei Nicht-EU-Relation',
                'description' => 'Bei mindestens einem Nicht-EU-Land in Destinationen oder Tagespreispositionen wird ein Zollbaustein verlangt.',
                'group' => 'Bedingte Prüfungen',
                'active' => 1,
                'level' => 'red',
            ],
            'required_block_complete' => [
                'label' => 'Pflichtbausteine als abgeschlossen markiert',
                'description' => 'Aktive Pflichtbausteine sollen den Bearbeitungsstatus „fertig“ besitzen.',
                'group' => 'Inhaltsqualität',
                'active' => 1,
                'level' => 'yellow',
            ],
            'required_block_content' => [
                'label' => 'Pflichtbausteine fachlich befüllt',
                'description' => 'Aktive Pflichtbausteine müssen verwertbare Inhalte oder Preispositionen enthalten.',
                'group' => 'Inhaltsqualität',
                'active' => 1,
                'level' => 'red',
            ],
            'fuel_surcharge' => [
                'label' => 'Treibstoffzuschlags-Baustein bei regulärer Fracht',
                'description' => 'Diese Prüfung wird nur bei regulären Frachtkosten aktiviert, nicht bei reinen Tagespreisangeboten.',
                'group' => 'Bedingte Prüfungen',
                'active' => 1,
                'level' => 'yellow',
            ],
        ];
    }
    
    public static function baseRules(bool $forceRefresh = false): array {
        static $cache = null;
        if ($cache !== null && !$forceRefresh) { return $cache; }
    
        return $cache = self::baseRulesFromJson((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_validation_base_rules_json', ''));
    }

    public static function baseRulesFromJson(string $raw): array {
        $defaults = self::baseRuleDefaults();
        $saved = [];
        $raw = trim($raw);
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) { $saved = $decoded; }
        }
    
        foreach ($defaults as $key => &$rule) {
            $stored = is_array($saved[$key] ?? null) ? $saved[$key] : [];
            if (array_key_exists('active', $stored)) { $rule['active'] = !empty($stored['active']) ? 1 : 0; }
            $level = strtolower(trim((string)($stored['level'] ?? $rule['level'])));
            $rule['level'] = in_array($level, ['red','yellow'], true) ? $level : (string)$rule['level'];
        }
        unset($rule);
        return $defaults;
    }
    
    public static function baseRule(string $key): array {
        return self::baseRules()[$key] ?? ['active'=>0,'level'=>'yellow','label'=>$key,'description'=>'','group'=>'Sonstige'];
    }
    
    public static function ruleActive(string $key): bool {
        return !empty(self::baseRule($key)['active']);
    }
    
    public static function ruleLevel(string $key, string $fallback = 'yellow'): string {
        $level = strtolower(trim((string)(self::baseRule($key)['level'] ?? $fallback)));
        return in_array($level, ['red','yellow'], true) ? $level : $fallback;
    }
    
    public static function blockBlob(array $block): string {
        $blob = true ? OfferStructureService::lowerBlob($block) : '';
        $content = (string)($block['content'] ?? '');
        if ($content !== '') {
            $plain = function_exists('editorjs_is_json') && editorjs_is_json($content) ? editorjs_plain_text($content) : strip_tags($content);
            $blob .= ' '.mb_strtolower((string)$plain, 'UTF-8');
        }
        return trim($blob);
    }
    
    public static function isDailyPriceBlock(array $block): bool {
        $kind = method_exists(\App\Services\OfferBlockEditorRegistry::class, 'kind') ? \App\Services\OfferBlockEditorRegistry::kind($block) : '';
        $code = strtolower(trim((string)($block['block_code'] ?? $block['library_code'] ?? $block['code'] ?? '')));
        $blob = self::blockBlob($block);
        return $kind === 'freight_spot'
            || in_array($code, ['freight.spot','freight_costs.spot'], true)
            || str_contains($code, 'freight.spot')
            || str_contains($blob, 'frachtkosten tagespreis')
            || str_contains($blob, 'frachtkosten spot');
    }
    
    public static function isRegularFreightBlock(array $block): bool {
        return !self::isDailyPriceBlock($block)
            && (OfferBlockEditorRegistry::kind($block) === 'ftl_price_list' || \App\Services\OfferBlockEditorRegistry::isFreightMatrix($block));
    }
    
    public static function isDailyTermsBlock(array $block, ?OfferStructureLayout $layout = null): bool {
        if (OfferBlockEditorRegistry::kind($block) === 'acceptance_signature') { return false; }
        $area = $layout !== null ? $layout->area($block) : OfferStructureService::area($block);
        $blob = self::blockBlob($block);
        $isTerms = $area === 'terms'
            || str_contains($blob, 'übernahmebeding')
            || str_contains($blob, 'uebernahmebeding')
            || str_contains($blob, 'offertbeding')
            || str_contains($blob, 'bedingungen');
        $isDaily = str_contains($blob, 'tagespreis') || str_contains($blob, 'spot');
        return $isTerms && $isDaily;
    }
    
    public static function isCoverCustomerBlock(array $block): bool {
        $code = strtolower(trim((string)($block['block_code'] ?? $block['library_code'] ?? $block['code'] ?? '')));
        $blob = self::blockBlob($block);
        return $code === 'cover.customer'
            || (str_contains($blob, 'deckblatt') && (str_contains($blob, 'kundendaten') || str_contains($blob, 'kunde')));
    }
    
    public static function spotRows(array $block, ?array $countryOptions = null): array {
        $data = $countryOptions !== null ? OfferValidationSnapshot::spotData($block) : (method_exists(\App\Services\OfferBlockDataService::class, 'effectiveInstanceData') ? \App\Services\OfferBlockDataService::effectiveInstanceData($block) : []);
        $rows = is_array($data['spot_rows'] ?? null) ? $data['spot_rows'] : [];
        $rows = \App\Services\OfferFreightSpotService::normalizeRows($rows);
        $rows = \App\Services\OfferFreightSpotService::filterBusinessRows($rows, $countryOptions);
        return array_values(array_filter($rows, 'is_array'));
    }
    
    public static function spotRowType(array $row): string {
        $type = mb_strtolower(trim((string)($row['spot_type'] ?? 'ltl')), 'UTF-8');
        if (in_array($type, ['stueckgut', 'stückgut', 'sg'], true)) { $type = 'piecegut'; }
        return in_array($type, ['ltl', 'piecegut', 'ftl', 'other'], true) ? $type : 'ltl';
    }
    
    public static function spotRowHasRelation(array $row, ?array $countryOptions = null): bool {
        $senderStops = \App\Services\SpotPriceRequestService::relationStops($row, 'sender');
        $recipientStops = \App\Services\SpotPriceRequestService::relationStops($row, 'recipient');
        $senderLabel = \App\Services\SpotPriceRequestService::stopsCompactLabel($senderStops, $countryOptions);
        $recipientLabel = \App\Services\SpotPriceRequestService::stopsCompactLabel($recipientStops, $countryOptions);
        $from = trim($senderLabel) !== '' || trim((string)($row['sender_zip'] ?? '')) !== '';
        $to = trim($recipientLabel) !== '' || trim((string)($row['recipient_zip'] ?? '')) !== '';
        // Länder-Defaultwerte wie AT -> AT gelten allein nicht als erfasste Relation.
        return $from && $to;
    }
    
    public static function spotRowComplete(array $row, ?array $countryOptions = null): bool {
        $type = self::spotRowType($row);
        $priceRaw = trim((string)($row['price'] ?? ''));
        $price = \App\Services\OfferFreightSpotService::priceFloat($priceRaw);
        if ($price <= 0) { return false; }
    
        if ($type === 'other') {
            return trim((string)($row['loading_unit_label'] ?? '')) !== ''
                || trim((string)($row['description'] ?? '')) !== '';
        }
    
        if (!self::spotRowHasRelation($row, $countryOptions)) { return false; }
        if ($type === 'ftl') {
            return trim((string)($row['loading_unit_label'] ?? '')) !== ''
                || trim((string)($row['description'] ?? '')) !== ''
                || trim((string)($row['loading_type'] ?? '')) !== '';
        }
        return trim((string)($row['loading_unit_code'] ?? '')) !== ''
            || trim((string)($row['loading_unit_label'] ?? '')) !== ''
            || trim((string)($row['description'] ?? '')) !== '';
    }
    
    public static function structureContext(array $blocks, ?OfferStructureLayout $layout = null): array {
        $context = [
            'modules' => ['base'=>true,'intermodal'=>false,'regular_freight'=>false,'daily_price'=>false],
            'cover_customer' => false,
            'logistics_container' => false,
            'contact_container' => false,
            'company_contact_nested' => false,
            'booking_contact_nested' => false,
            'daily_price_blocks' => [],
            'daily_price_nested_ids' => [],
            'regular_freight_blocks' => [],
            'regular_freight_nested_ids' => [],
            'daily_terms_blocks' => [],
        ];
    
        foreach ($blocks as $block) {
            if (($layout !== null ? $layout->area($block) : OfferStructureService::area($block)) === 'intermodal_delivery') { $context['modules']['intermodal'] = true; }
            if (self::isCoverCustomerBlock($block)) { $context['cover_customer'] = true; }
            if (self::isDailyPriceBlock($block)) {
                $context['modules']['daily_price'] = true;
                $context['daily_price_blocks'][] = $block;
            } elseif (self::isRegularFreightBlock($block)) {
                $context['modules']['regular_freight'] = true;
                $context['regular_freight_blocks'][] = $block;
            }
            if (self::isDailyTermsBlock($block, $layout)) { $context['daily_terms_blocks'][] = $block; }
        }
    
        $units = $layout !== null ? $layout->units($blocks) : OfferStructureService::units($blocks);
        foreach ($units as $unit) {
            $parent = is_array($unit['parent'] ?? null) ? $unit['parent'] : [];
            $parentArea = true ? ($layout !== null ? $layout->area($parent) : OfferStructureService::area($parent)) : '';
            $children = is_array($unit['children'] ?? null) ? $unit['children'] : [];
            if ($parentArea === 'logistics_container') {
                $context['logistics_container'] = true;
                foreach ($children as $child) {
                    $cid = (int)($child['id'] ?? 0);
                    if (self::isDailyPriceBlock($child) && $cid > 0) { $context['daily_price_nested_ids'][$cid] = true; }
                    if (self::isRegularFreightBlock($child) && $cid > 0) { $context['regular_freight_nested_ids'][$cid] = true; }
                }
            }
            if ($parentArea === 'contact_container') {
                $context['contact_container'] = true;
                foreach ($children as $child) {
                    $childArea = true ? ($layout !== null ? $layout->area($child) : OfferStructureService::area($child)) : '';
                    if ($childArea === 'contact_company' || (method_exists(\App\Services\OfferContactBlockService::class, 'isCompany') && \App\Services\OfferContactBlockService::isCompany($child))) {
                        $context['company_contact_nested'] = true;
                    }
                    if ($childArea === 'contact_booking' || (method_exists(\App\Services\OfferContactBlockService::class, 'isBooking') && \App\Services\OfferContactBlockService::isBooking($child))) {
                        $context['booking_contact_nested'] = true;
                    }
                }
            }
        }
    
        return $context;
    }
    
    public static function moduleLabels(array $modules): array {
        $labels = ['Basis'];
        if (!empty($modules['intermodal'])) { $labels[] = 'Intermodal'; }
        if (!empty($modules['regular_freight'])) { $labels[] = 'Reguläre Fracht'; }
        if (!empty($modules['daily_price'])) { $labels[] = 'Tagespreis'; }
        return $labels;
    }

    public static function companyAssignmentIssue(bool $hasIntermodal, string $companyScope): ?array {
        $companyScope = strtolower(trim($companyScope));
        if ($companyScope === '') {
            return [
                'title'=>'Ausstellendes Unternehmen fehlt',
                'message'=>'Bitte zuerst das anbietende Unternehmen festlegen.',
            ];
        }
        $isWeCombi = $companyScope === 'intermodal';
        if ($hasIntermodal && !$isWeCombi) {
            return [
                'title'=>'Falsches Unternehmen für Intermodal',
                'message'=>'Intermodal-Angebote dürfen ausschließlich von WeCombi ausgestellt werden. Bitte das anbietende Unternehmen korrigieren.',
            ];
        }
        if (!$hasIntermodal && $isWeCombi) {
            return [
                'title'=>'WeCombi ohne Intermodal-Leistung',
                'message'=>'WeCombi ist ausschließlich für Intermodal-Angebote vorgesehen. Bitte das anbietende Unternehmen oder die Angebotsleistungen korrigieren.',
            ];
        }
        return null;
    }
    
    public static function returnUrl(int $offerId, string $suffix = 'saved=1'): string {
        $returnUrl = trim((string)($_POST['return_url'] ?? ''));
        $returnUrl = \App\Http\SystemUrl::canonical($returnUrl);
        if ($returnUrl !== '' && str_starts_with($returnUrl, '/system/offers/show')) {
            return $returnUrl;
        }
        return '/system/offers/show/?id=' . $offerId . ($suffix !== '' ? '&' . $suffix : '') . '#validation';
    }
    
    public static function checklist(int $offerId, ?OfferValidationSnapshot $snapshot = null): array {
        $snapshot?->assertOffer($offerId);
        $layout = $snapshot?->layout;
        $ruleActive = static fn(string $key): bool => $snapshot !== null ? !empty($snapshot->baseRules[$key]['active']) : self::ruleActive($key);
        $ruleLevel = static function(string $key, string $fallback = 'yellow') use ($snapshot): string {
            if ($snapshot === null) { return self::ruleLevel($key, $fallback); }
            $level = strtolower(trim((string)($snapshot->baseRules[$key]['level'] ?? $fallback)));
            return in_array($level, ['red','yellow'], true) ? $level : $fallback;
        };
        $result = ['ready'=>false,'status'=>'red','required'=>[],'warnings'=>[],'issues'=>[],'missing_count'=>0,'red_count'=>0,'yellow_count'=>0,'green_count'=>0,'summary'=>'','modules'=>[],'module_labels'=>[]];
        try { $pdo = $snapshot?->pdo ?? Database::pdo(); $blocksReady = \App\Services\OfferBlockReadinessService::blocks($pdo); }
        catch (Throwable) { $blocksReady = false; }
        if (!$blocksReady) {
            self::addIssue($result,'red','Bausteinsystem fehlt','Die Baustein-Migration ist nicht vollständig installiert.','/system/offers/blocks','Bausteine öffnen');
            $result['summary']='Bausteinsystem nicht bereit.';
            return $result;
        }
    
        OfferCompanyService::ensureSchema($pdo);
        $offerStmt=$pdo->prepare('SELECT o.*, c.name AS customer_name, oc.name AS offer_company_name, oc.service_scope AS offer_company_scope FROM offers o LEFT JOIN customers c ON c.id=o.customer_id LEFT JOIN offer_companies oc ON oc.id=o.offer_company_id WHERE o.id=:id LIMIT 1');
        $offerStmt->execute([':id'=>$offerId]);
        $offer=$offerStmt->fetch() ?: [];
        if(!$offer){
            self::addIssue($result,'red','Angebot nicht gefunden','Die Angebotsprüfung kann ohne gültiges Angebot nicht ausgeführt werden.');
            return $result;
        }
    
        $structureBlocks = \App\Services\OfferBlockReadinessService::editor($pdo) ? OfferStructureService::fetchBlocks($pdo, $offerId) : [];
        foreach ($structureBlocks as &$structureBlock) { $structureBlock['offer_id'] = $offerId; }
        unset($structureBlock);
        $context = self::structureContext($structureBlocks, $layout);
        $result['modules'] = $context['modules'];
        $result['module_labels'] = self::moduleLabels($context['modules']);

        $companyIssue = self::companyAssignmentIssue(!empty($context['modules']['intermodal']), (string)($offer['offer_company_scope'] ?? ''));
        if ($companyIssue) {
            self::addIssue($result,'red',(string)$companyIssue['title'],(string)$companyIssue['message'],'/system/offers/edit?id='.$offerId,'Unternehmen korrigieren',['module'=>'base']);
        } else {
            self::addIssue($result,'green','Ausstellendes Unternehmen korrekt',!empty($context['modules']['intermodal'])?'Das Intermodal-Angebot wird von WeCombi ausgestellt.':'Das Angebot ist einer Standardgesellschaft zugeordnet.','','',['module'=>'base']);
        }
    
        // Administrierbare Grundprüfungen.
        if ($ruleActive('customer')) {
            if ((int)($offer['customer_id'] ?? 0) <= 0) {
                self::addIssue($result,$ruleLevel('customer','red'),'Kunde fehlt','Dem Angebot ist kein Kunde zugeordnet.','/system/offers/edit?id='.$offerId,'Angebot bearbeiten',['module'=>'base']);
            } else {
                self::addIssue($result,'green','Kunde vorhanden','Kunde: '.(string)($offer['customer_name'] ?? ''),'','',['module'=>'base']);
            }
        }
    
        if ($ruleActive('customer_contact')) {
            if ((int)($offer['customer_contact_id'] ?? 0) <= 0) {
                // Nutzerauftrag 10.11.2026: Erlaubt der Mandant Angebote ohne Ansprechpartner (Einstellung
                // „Angebote ohne Ansprechpartner erlauben“), ist der fehlende Kontakt nur ein Hinweis, kein blockierender Punkt.
                $contactOptional = $snapshot !== null ? $snapshot->contactOptional : \App\Tenancy\TenantOfferNumberingSettings::contactOptional($pdo, null);
                if ($contactOptional) {
                    self::addIssue($result,'yellow','Kunden-Ansprechpartner fehlt','Das Angebot ist ohne Ansprechpartner beim Kunden gespeichert.','/system/offers/edit?id='.$offerId,'Ansprechpartner wählen',['module'=>'base']);
                } else {
                    self::addIssue($result,$ruleLevel('customer_contact','red'),'Kunden-Ansprechpartner fehlt','Für ein sendefähiges Angebot muss ein Ansprechpartner beim Kunden ausgewählt sein.','/system/offers/edit?id='.$offerId,'Ansprechpartner wählen',['module'=>'base']);
                }
                $result['warnings'][]=['Ansprechpartner des Kunden fehlt','/system/offers/edit?id='.$offerId];
            } else {
                self::addIssue($result,'green','Kunden-Ansprechpartner vorhanden','Der Kundenkontakt ist zugeordnet.','','',['module'=>'base']);
            }
        }
    
        if ($ruleActive('valid_until')) {
            if (trim((string)($offer['valid_until'] ?? '')) === '') {
                self::addIssue($result,$ruleLevel('valid_until','red'),'Gültigkeit fehlt','Das Angebot hat kein Gültig-bis-Datum.','/system/offers/edit?id='.$offerId,'Datum setzen',['module'=>'base']);
            } elseif (strtotime((string)$offer['valid_until']) < strtotime(date('Y-m-d'))) {
                self::addIssue($result,'yellow','Gültigkeit abgelaufen','Das Gültig-bis-Datum liegt in der Vergangenheit.','/system/offers/edit?id='.$offerId,'Datum prüfen',['module'=>'base']);
            } else {
                self::addIssue($result,'green','Gültigkeit gesetzt','Gültig bis: '.(string)$offer['valid_until'],'','',['module'=>'base']);
            }
        }
    
        if ($ruleActive('internal_contact')) {
            try {
                $visibleContacts = $snapshot?->visibleContacts;
                if ($visibleContacts === null) {
                    $visibleSql = \App\Services\OfferContactAssignmentService::visibleSql($pdo);
                    $contactStmt=$pdo->prepare('SELECT COUNT(*) FROM offer_contact_assignments WHERE offer_id=:id AND '.$visibleSql.'=1');
                    $contactStmt->execute([':id'=>$offerId]);
                    $visibleContacts = (int)$contactStmt->fetchColumn();
                }
                if($visibleContacts===0){
                    self::addIssue($result,$ruleLevel('internal_contact','yellow'),'Wenzel-Ansprechpartner fehlt','Im Angebot ist noch kein sichtbarer Wenzel-Ansprechpartner ausgewählt.','/system/offers/edit?id='.$offerId,'Ansprechpartner wählen',['module'=>'base']);
                    $result['warnings'][]=['Kein Wenzel-Ansprechpartner ausgewählt','/system/offers/edit?id='.$offerId];
                } else {
                    self::addIssue($result,'green','Wenzel-Ansprechpartner vorhanden','Mindestens ein Ansprechpartner wird im Angebot angezeigt.','','',['module'=>'base']);
                }
            } catch(Throwable) {}
        }
    
        if ($ruleActive('cover_customer')) {
            if (empty($context['cover_customer'])) {
                self::addIssue($result,$ruleLevel('cover_customer','red'),'Deckblatt „Kundendaten“ fehlt','Die globale Mindeststruktur verlangt ein unnummeriertes Deckblatt mit Kundendaten.','/system/offers/show/?id='.$offerId.'#offer-blocks','Bausteine öffnen',['module'=>'base']);
            } else {
                self::addIssue($result,'green','Deckblatt vorhanden','Das Deckblatt „Kundendaten“ ist enthalten.','','',['module'=>'base']);
            }
        }
    
        if ($ruleActive('contact_container')) {
            if (empty($context['contact_container'])) {
                self::addIssue($result,$ruleLevel('contact_container','red'),'Kontakt-Überbaustein fehlt','Die globale Mindeststruktur verlangt den Hauptbaustein „Kontakt“.','', 'Baustein hinzufügen', ['action_type'=>'load_group','group_code'=>'contact_group','module'=>'base']);
            } else {
                self::addIssue($result,'green','Kontakt-Überbaustein vorhanden','Der Hauptbaustein „Kontakt“ ist enthalten.','','',['module'=>'base']);
            }
        }
    
        if ($ruleActive('company_contact')) {
            if (empty($context['company_contact_nested'])) {
                self::addIssue($result,$ruleLevel('company_contact','red'),'Unternehmen im Kontakt fehlt','Der Baustein „Unternehmen“ muss dem Kontakt-Überbaustein untergeordnet sein.','', 'Baustein hinzufügen', ['action_type'=>'load_group','group_code'=>'contact','module'=>'base']);
            } else {
                self::addIssue($result,'green','Unternehmen im Kontakt vorhanden','Der Unternehmensbaustein ist korrekt unter „Kontakt“ eingeordnet.','','',['module'=>'base']);
            }
        }
    
        if ($ruleActive('booking_contact')) {
            if (empty($context['booking_contact_nested'])) {
                self::addIssue($result,$ruleLevel('booking_contact','red'),'Auftragskontakt fehlt','Der Baustein „Auftragskontakt“ muss dem Kontakt-Überbaustein untergeordnet sein.','', 'Baustein hinzufügen', ['action_type'=>'load_group','group_code'=>'booking_contact','module'=>'base']);
            } else {
                self::addIssue($result,'green','Auftragskontakt vorhanden','Der Auftragskontakt ist korrekt unter „Kontakt“ eingeordnet.','','',['module'=>'base']);
            }
        }
    
        // Tagespreis-Modul: nur aktiv, wenn tatsächlich ein Tagespreisbaustein verwendet wird.
        if (!empty($context['modules']['daily_price'])) {
            if (empty($context['logistics_container'])) {
                self::addIssue($result,'red','Logistik-Leistungen fehlen','Ein Tagespreisangebot benötigt den Hauptbaustein „Logistik-Leistungen“.','','',['module'=>'daily_price']);
            }
    
            foreach ($context['daily_price_blocks'] as $dailyBlock) {
                $blockId = (int)($dailyBlock['id'] ?? 0);
                $name = trim((string)($dailyBlock['title'] ?? $dailyBlock['library_name'] ?? 'Frachtkosten Tagespreis'));
                if ($blockId <= 0 || empty($context['daily_price_nested_ids'][$blockId])) {
                    self::addIssue($result,'red','Frachtkosten Tagespreis falsch eingeordnet','„'.$name.'“ muss als Unterbaustein unter „Logistik-Leistungen“ liegen.','/system/offers/block-edit/?offer_id='.$offerId.'&id='.$blockId,'Baustein bearbeiten',['block_id'=>$blockId,'module'=>'daily_price']);
                }
                $rows = self::spotRows($dailyBlock, $snapshot?->countryOptions);
                $tourData = $snapshot !== null ? OfferValidationSnapshot::spotData($dailyBlock) : OfferBlockDataService::effectiveInstanceData($dailyBlock);
                $tours = OfferFreightTourService::normalize($tourData['spot_tours'] ?? []);
                if ($tours) {
                    try {
                        OfferFreightTourService::fromPost(['spot_tours_marker'=>1, 'spot_tours'=>$tours], [], ($snapshot !== null ? $snapshot->countryOptions : CountryCatalogService::options(\App\Core\Database::pdo())));
                        self::addIssue($result,'green','Tourangebot vollständig','Start- und Endpunkt, Lade- und Entladestellen sowie Tourtarife sind erfasst.','','',['module'=>'daily_price']);
                    } catch (\InvalidArgumentException $exception) {
                        self::addIssue($result,'red','Tourangebot unvollständig',$exception->getMessage(),'/system/offers/block-edit/?offer_id='.$offerId.'&id='.$blockId,'Tour ergänzen',['block_id'=>$blockId,'module'=>'daily_price']);
                    }
                }
                if (!$rows && !$tours) {
                    self::addIssue($result,'red','Frachtkosten Tagespreis ohne Position','Es wurde weder eine Stückgut-/Teilladung- oder Komplettladung-Relation noch eine Tour mit Angebotswerten erfasst.','/system/offers/block-edit/?offer_id='.$offerId.'&id='.$blockId,'Tagespreis ergänzen',['block_id'=>$blockId,'module'=>'daily_price']);
                } else {
                    $rowsByArea = ['ltl' => [], 'ftl' => [], 'other' => []];
                    foreach ($rows as $row) {
                        if (!is_array($row)) { continue; }
                        $type = self::spotRowType($row);
                        $area = in_array($type, ['ltl', 'piecegut'], true) ? 'ltl' : $type;
                        $rowsByArea[$area][] = $row;
                    }
                    $completeCount = 0;
                    if ($rowsByArea['ltl']) {
                        $completeLtl = array_values(array_filter($rowsByArea['ltl'], $snapshot !== null ? static fn(array $row): bool => self::spotRowComplete($row, $snapshot->countryOptions) : [self::class, 'spotRowComplete']));
                        if (!$completeLtl) {
                            self::addIssue($result,'red','Stückgut-/Teilladung-Angebot unvollständig','Da Stückgut/Teilladung angeboten wird, benötigt mindestens eine Stückgut-/Teilladung-Position eine vollständige Relation, ein Lademittel bzw. eine Leistungsbeschreibung und einen Verkaufspreis größer 0.','/system/offers/block-edit/?offer_id='.$offerId.'&id='.$blockId,'Teilladung-Position vervollständigen',['block_id'=>$blockId,'module'=>'daily_price']);
                        } else {
                            $completeCount += count($completeLtl);
                            self::addIssue($result,'green','Stückgut-/Teilladung-Angebot vollständig','Verwertbare Stückgut-/Teilladung-Positionen: '.count($completeLtl).'.','','',['module'=>'daily_price']);
                        }
                    }
                    if ($rowsByArea['ftl']) {
                        $completeFtl = array_values(array_filter($rowsByArea['ftl'], $snapshot !== null ? static fn(array $row): bool => self::spotRowComplete($row, $snapshot->countryOptions) : [self::class, 'spotRowComplete']));
                        if (!$completeFtl) {
                            self::addIssue($result,'red','Komplettladung-Angebot unvollständig','Da Komplettladung angeboten wird, benötigt mindestens eine Komplettladung-Position eine vollständige Relation, Fahrzeug-/Leistungsangaben und einen Verkaufspreis größer 0.','/system/offers/block-edit/?offer_id='.$offerId.'&id='.$blockId,'Komplettladung-Relation vervollständigen',['block_id'=>$blockId,'module'=>'daily_price']);
                        } else {
                            $completeCount += count($completeFtl);
                            self::addIssue($result,'green','Komplettladung-Angebot vollständig','Verwertbare Komplettladung-Relationen: '.count($completeFtl).'.','','',['module'=>'daily_price']);
                        }
                    }
                    if ($rowsByArea['other']) {
                        $completeOther = array_values(array_filter($rowsByArea['other'], $snapshot !== null ? static fn(array $row): bool => self::spotRowComplete($row, $snapshot->countryOptions) : [self::class, 'spotRowComplete']));
                        if (!$completeOther) {
                            self::addIssue($result,'red','Weitere Tagespreisposition unvollständig','Weitere Tagespreispositionen benötigen eine Leistungsbeschreibung und einen Verkaufspreis größer 0.','/system/offers/block-edit/?offer_id='.$offerId.'&id='.$blockId,'Position vervollständigen',['block_id'=>$blockId,'module'=>'daily_price']);
                        } else {
                            $completeCount += count($completeOther);
                        }
                    }
                    if ($completeCount > 0 && !$rowsByArea['ltl'] && !$rowsByArea['ftl']) {
                        self::addIssue($result,'green','Tagespreisposition vollständig','Verwertbare weitere Tagespreispositionen: '.$completeCount.'.','','',['module'=>'daily_price']);
                    }
                }
            }
    
            if (empty($context['daily_terms_blocks'])) {
                self::addIssue($result,'red','Tagespreisbedingungen fehlen','Bei Verwendung von „Frachtkosten Tagespreis“ ist „Offert- & Übernahmebedingungen für Tagespreise“ verpflichtend.','', 'Baustein hinzufügen', ['action_type'=>'load_group','group_code'=>'terms','module'=>'daily_price']);
            } else {
                $validTerms = false;
                foreach ($context['daily_terms_blocks'] as $termsBlock) {
                    if (self::blockHasContent($termsBlock, [], $snapshot?->visibleContacts)) { $validTerms = true; break; }
                }
                if (!$validTerms) {
                    self::addIssue($result,'red','Tagespreisbedingungen ohne Inhalt','Der Tagespreis-Bedingungsbaustein ist vorhanden, enthält aber keinen verwertbaren Text.','','',['module'=>'daily_price']);
                } else {
                    self::addIssue($result,'green','Tagespreisbedingungen vorhanden','Die speziellen Offert- & Übernahmebedingungen für Tagespreise sind enthalten.','','',['module'=>'daily_price']);
                }
            }
        }
    
        // Reguläre Fracht: bestehende administrierte Pflichtkategorien nur dann prüfen,
        // wenn tatsächlich ein regulärer Frachtmatrix-Baustein enthalten ist.
        $presentGroups=self::presentGroups($pdo,$offerId);
        $validationProfiles = OfferStructureService::detectProfiles($structureBlocks, $layout);
        if (!empty($context['modules']['regular_freight'])) {
            foreach ($context['regular_freight_blocks'] as $freightBlock) {
                $blockId=(int)($freightBlock['id'] ?? 0);
                if ($blockId <= 0 || empty($context['regular_freight_nested_ids'][$blockId])) {
                    self::addIssue($result,'red','Reguläre Frachtkosten falsch eingeordnet','Reguläre Frachtkosten müssen als Unterbaustein unter „Logistik-Leistungen“ liegen.','/system/offers/block-edit/?offer_id='.$offerId.'&id='.$blockId,'Baustein bearbeiten',['block_id'=>$blockId,'module'=>'regular_freight']);
                }
            }
    
            foreach(self::requiredGroups($pdo) as $group){
                $code=trim((string)($group['code']??''));
                if($code==='' || in_array($code,['contact_group','contact','contact_corporate','corporate_contact','company_contact','contact_company','booking_contact','order_contact'],true)){ continue; }
                $name=(string)($group['name']??$code);
                $required=((int)($group['is_required_offer']??0)===1)||((int)($group['is_required_pdf']??0)===1);
                $relevant=(int)($group['is_validation_relevant']??1)===1;
                $ok=isset($presentGroups[$code]) && $presentGroups[$code]>0;
                $optionalByProfile = !$ok && OfferStructureService::groupIsAlternativeOptional($code, $presentGroups, $validationProfiles);
                if ($optionalByProfile) {
                    continue;
                } elseif($required && !$ok){
                    $result['missing_count']++;
                    self::addIssue($result,'red','Pflichtkategorie fehlt: '.$name,'Für das erkannte Modul „Reguläre Fracht“ ist mindestens ein aktiver Baustein dieser Kategorie erforderlich.','', 'Baustein hinzufügen', ['action_type'=>'load_group','group_code'=>$code,'module'=>'regular_freight']);
                } elseif($relevant && !$ok){
                    self::addIssue($result,'yellow','Prüfrelevante Kategorie fehlt: '.$name,'Diese Kategorie ist für reguläre Fracht prüfrelevant, aber aktuell nicht enthalten.','', 'Baustein hinzufügen', ['action_type'=>'load_group','group_code'=>$code,'module'=>'regular_freight']);
                }
                $result['required'][]=['code'=>$code,'name'=>$name,'ok'=>$ok || $optionalByProfile,'module'=>'regular_freight'];
            }
        }
    
        if ($ruleActive('non_eu_customs')) {
            $nonEuCountryCodes = self::nonEuCountryCodes($pdo, $offerId, $structureBlocks, $snapshot?->countryMap);
            $hasNonEuDestination = $nonEuCountryCodes !== [];
            $countryHint = $nonEuCountryCodes ? ' Betroffene Nicht-EU-Länder: '.implode(', ', $nonEuCountryCodes).'.' : '';
            // Nutzerauftrag 10.11.2026: mit Leistungsgruppen benötigt jede Gruppe mit Nicht-EU-Relation einen eigenen Zollbaustein.
            $customsGroups = $hasNonEuDestination ? OfferCustomsGroupCheck::analyze($pdo, $structureBlocks, $nonEuCountryCodes, $snapshot?->countryMap) : ['grouped'=>false];
            if (!empty($customsGroups['grouped'])) {
                $customsMissing = false;
                foreach ($customsGroups['groups'] as $customsGroup) {
                    if ($customsGroup['has_customs'] || !$customsGroup['countries']) { continue; }
                    $customsMissing = true;
                    $result['missing_count']++;
                    self::addIssue($result, $ruleLevel('non_eu_customs','red'), 'Zollbaustein fehlt: '.$customsGroup['title'], 'Die Leistungsgruppe „'.$customsGroup['title'].'“ enthält eine Relation außerhalb der EU. Der Zollbaustein ist für diese Leistungsgruppe verpflichtend. Betroffene Nicht-EU-Länder: '.implode(', ', $customsGroup['countries']).'.', '', 'Zollbaustein hinzufügen', ['action_type'=>'load_group','group_code'=>'customs','module'=>'conditional','target_group_id'=>(int)$customsGroup['id']]);
                }
                if ($customsGroups['ungrouped'] && !$customsGroups['any_customs']) {
                    $customsMissing = true;
                    $result['missing_count']++;
                    self::addIssue($result, $ruleLevel('non_eu_customs','red'), 'Zollbaustein fehlt', 'Mindestens ein Lade- oder Entladeland liegt außerhalb der EU. Der Zollbaustein ist deshalb verpflichtend. Betroffene Nicht-EU-Länder: '.implode(', ', $customsGroups['ungrouped']).'.', '', 'Zollbaustein hinzufügen', ['action_type'=>'load_group','group_code'=>'customs','module'=>'conditional']);
                }
                if (!$customsMissing) {
                    self::addIssue($result, 'green', 'Zollbaustein vorhanden', 'Für die Nicht-EU-Relation ist ein Zollbaustein im Angebot enthalten.'.$countryHint,'','',['module'=>'conditional']);
                }
            } elseif ($hasNonEuDestination && !self::customsBlockPresent($pdo, $offerId)) {
                $result['missing_count']++;
                self::addIssue($result, $ruleLevel('non_eu_customs','red'), 'Zollbaustein fehlt', 'Mindestens ein Lade- oder Entladeland liegt außerhalb der EU. Der Zollbaustein ist deshalb verpflichtend.'.$countryHint, '', 'Zollbaustein hinzufügen', ['action_type'=>'load_group','group_code'=>'customs','module'=>'conditional']);
            } elseif ($hasNonEuDestination) {
                self::addIssue($result, 'green', 'Zollbaustein vorhanden', 'Für die Nicht-EU-Relation ist ein Zollbaustein im Angebot enthalten.'.$countryHint,'','',['module'=>'conditional']);
            }
        }
    
        $freightCountsByBlock=[];
        if(\App\Core\DatabaseSchema::cachedTableExists($pdo,'offer_freight_tariff_lines')){
            $stmt=$pdo->prepare('SELECT COALESCE(block_instance_id,0) AS block_instance_id, COUNT(*) AS cnt FROM offer_freight_tariff_lines WHERE offer_id=:id GROUP BY COALESCE(block_instance_id,0)');
            $stmt->execute([':id'=>$offerId]);
            foreach($stmt->fetchAll() as $row){ $freightCountsByBlock[(int)$row['block_instance_id']]=(int)$row['cnt']; }
        }
    
        if(\App\Services\OfferBlockReadinessService::editor($pdo) && ($ruleActive('required_block_complete') || $ruleActive('required_block_content'))){
            $stmt=$pdo->prepare('SELECT obi.*, ob.name AS library_name, ob.block_type, ob.code AS library_code, ob.code AS block_code, COALESCE(NULLIF(obi.group_code,""),NULLIF(ob.group_code,""),"") AS group_code, g.name AS group_name, COALESCE(g.is_required_offer,0) AS group_required_offer, COALESCE(g.is_required_pdf,0) AS group_required_pdf, COALESCE(g.is_validation_relevant,1) AS group_validation_relevant FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id LEFT JOIN offer_block_groups g ON g.code=COALESCE(NULLIF(obi.group_code,""),NULLIF(ob.group_code,""),"") WHERE obi.offer_id=:id AND obi.is_enabled=1 ORDER BY obi.document_sort_order, obi.sort_order, obi.id');
            $stmt->execute([':id'=>$offerId]);
            foreach($stmt->fetchAll() as $block){
                $name=trim((string)($block['library_name'] ?? $block['block_code'] ?? 'Baustein'));
                $groupName=trim((string)($block['group_name'] ?? $block['group_code'] ?? ''));
                $required=((int)($block['group_required_offer']??0)===1)||((int)($block['group_required_pdf']??0)===1)||!empty($block['is_required']);
                if(!$required){ continue; }
    
                // Tagespreis, Deckblatt und Kontaktstruktur werden bereits präziser durch die Modul-/Basisregeln geprüft.
                if (self::isDailyPriceBlock($block) || self::isDailyTermsBlock($block, $layout) || self::isCoverCustomerBlock($block) || \App\Services\OfferBlockEditorRegistry::isContactPlaceholder($block) || \App\Services\OfferContactBlockService::isGroup($block)) {
                    continue;
                }
    
                $status=trim((string)($block['edit_status']??'open'));
                if($status==='skipped'){
                    self::addIssue($result,$ruleLevel('required_block_content','red'),'Pflichtbaustein übersprungen: '.$name,($groupName!==''?'Kategorie: '.$groupName.'. ':'').'Ein aktiver Pflichtbaustein darf nicht übersprungen sein.','/system/offers/block-edit/?offer_id='.$offerId.'&id='.(int)$block['id'],'Baustein bearbeiten',['block_id'=>(int)$block['id'],'module'=>'quality']);
                    continue;
                }
                if($ruleActive('required_block_complete') && $status!=='complete'){
                    self::addIssue($result,$ruleLevel('required_block_complete','yellow'),'Pflichtbaustein nicht abgeschlossen: '.$name,($groupName!==''?'Kategorie: '.$groupName.'. ':'').'Der Baustein ist noch nicht als fertig markiert.','/system/offers/block-edit/?offer_id='.$offerId.'&id='.(int)$block['id'],'Baustein bearbeiten',['block_id'=>(int)$block['id'],'module'=>'quality']);
                }
                if($ruleActive('required_block_content') && !self::blockHasContent($block,$freightCountsByBlock,$snapshot?->visibleContacts)){
                    self::addIssue($result,$ruleLevel('required_block_content','red'),'Baustein ohne verwertbaren Inhalt: '.$name,'Der Pflichtbaustein enthält keine erkennbaren Angebotsdaten oder keine eingefügten Frachtpositionen.','/system/offers/block-edit/?offer_id='.$offerId.'&id='.(int)$block['id'],'Inhalt ergänzen',['block_id'=>(int)$block['id'],'module'=>'quality']);
                }
            }
        }
    
        if (!empty($context['modules']['regular_freight']) && $ruleActive('fuel_surcharge')) {
            try {
                if (!($snapshot?->fuelSurchargeAvailable ?? self::fuelSurchargeAvailable($pdo, $offerId))) {
                    self::addIssue($result, $ruleLevel('fuel_surcharge','yellow'), 'Treibstoffzuschlags-Staffel fehlt', 'Im Baustein „Treibstoffzuschläge“ ist keine verwertbare Staffel definiert.', '/system/offers/blocks', 'Baustein pflegen', ['module'=>'regular_freight']);
                    $result['warnings'][] = ['Treibstoffzuschlags-Staffel im Baustein nicht definiert', '/system/offers/blocks'];
                }
            } catch (Throwable) {}
        }
    
        $result['ready']=((int)$result['red_count']===0 && (int)$result['yellow_count']===0);
        $result['status']=((int)$result['red_count']>0)?'red':(((int)$result['yellow_count']>0)?'yellow':'green');
        $moduleText = implode(' + ', $result['module_labels']);
        $result['summary']=match($result['status']){
            'red'=>'Aktive Prüfmodule: '.$moduleText.'. Es gibt blockierende Punkte.',
            'yellow'=>'Aktive Prüfmodule: '.$moduleText.'. Das Angebot enthält noch Hinweise.',
            default=>'Aktive Prüfmodule: '.$moduleText.'. Die Mindestanforderungen sind erfüllt.'
        };
        return $result;
    }

}
