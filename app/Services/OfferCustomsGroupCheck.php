<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use Throwable;

/**
 * Zollpflicht je Leistungsgruppe (Nutzerauftrag 10.11.2026).
 *
 * Enthält eine Leistungsgruppe eine Relation außerhalb der EU (Destinationen, Tagespreiszeilen,
 * Komplettladungs-Preisliste), benötigt diese Gruppe einen eigenen Zollbaustein. Nicht-EU-Länder
 * ohne Gruppenbezug (z. B. Angebotsorte) bleiben angebotsweit geprüft wie bisher.
 * Liest ausschließlich die bereits geladenen Strukturbausteine; keine zusätzliche Abfrage je Baustein.
 */
final class OfferCustomsGroupCheck
{
    /**
     * @param array $structureBlocks Zeilen aus OfferStructureService::fetchBlocks()
     * @param string[] $allNonEuCountries Ergebnis von OfferValidationService::nonEuCountryCodes()
     * @return array{grouped:bool,groups:array<int,array{id:int,title:string,countries:string[],has_customs:bool}>,ungrouped:string[],any_customs:bool}
     */
    public static function analyze(PDO $pdo, array $structureBlocks, array $allNonEuCountries, ?array $snapshotCountryMap = null): array
    {
        $byId = [];
        $grouped = false;
        foreach ($structureBlocks as $block) {
            if (!is_array($block) || (isset($block['is_enabled']) && (int)$block['is_enabled'] !== 1)) continue;
            $byId[(int)($block['id'] ?? 0)] = $block;
            if (OfferServiceGroupPolicy::isGroup($block) || (int)($block['service_group_id'] ?? 0) > 0) $grouped = true;
        }
        $result = ['grouped'=>$grouped, 'groups'=>[], 'ungrouped'=>[], 'any_customs'=>false];
        $groupedCountries = [];
        foreach ($byId as $id => $block) {
            $group = self::groupOf($block, $byId);
            if (self::isCustoms($block)) {
                $result['any_customs'] = true;
                if ($group > 0) { $entry = &self::group($result, $byId[$group]); $entry['has_customs'] = true; unset($entry); }
                continue;
            }
            $countries = self::nonEuCountries($pdo, $block, $snapshotCountryMap);
            if (!$countries) continue;
            if ($group > 0) {
                $entry = &self::group($result, $byId[$group]);
                foreach ($countries as $code) { $entry['countries'][$code] = $code; $groupedCountries[$code] = $code; }
                unset($entry);
            } else {
                foreach ($countries as $code) $result['ungrouped'][$code] = $code;
            }
        }
        foreach ($allNonEuCountries as $code) {
            if (!isset($groupedCountries[$code])) $result['ungrouped'][$code] = $code;
        }
        foreach ($result['groups'] as &$entry) $entry['countries'] = array_values($entry['countries']);
        unset($entry);
        $result['groups'] = array_filter($result['groups'], static fn(array $g): bool => $g['countries'] !== [] || $g['has_customs']);
        $result['ungrouped'] = array_values($result['ungrouped']);
        return $result;
    }

    public static function isCustoms(array $block): bool
    {
        $group = (string)($block['resolved_group_code'] ?? $block['group_code'] ?? '');
        return $group === 'customs' || OfferServiceGroupPolicy::code($block) === 'customs.services';
    }

    public static function groupTitle(array $group): string
    {
        $kind = (string)($group['service_group_kind'] ?? '');
        return trim((string)($group['title'] ?? '')) ?: (OfferServiceGroupPolicy::KINDS[$kind] ?? 'Logistik-Leistungen');
    }

    private static function groupOf(array $block, array $byId): int
    {
        $id = (int)($block['service_group_id'] ?? 0);
        if ($id < 1 || !isset($byId[$id])) return 0;
        $group = $byId[$id];
        return OfferServiceGroupPolicy::isGroup($group) || OfferServiceGroupPolicy::isLegacyGroup($group) ? $id : 0;
    }

    private static function &group(array &$result, array $group): array
    {
        $id = (int)$group['id'];
        if (!isset($result['groups'][$id])) {
            $result['groups'][$id] = ['id'=>$id, 'title'=>self::groupTitle($group), 'countries'=>[], 'has_customs'=>false];
        }
        return $result['groups'][$id];
    }

    /** Dieselben drei Quellen wie OfferValidationService::relationCountryCodes(), je Baustein. */
    private static function nonEuCountries(PDO $pdo, array $block, ?array $snapshotCountryMap): array
    {
        $values = [];
        try {
            $group = (string)($block['resolved_group_code'] ?? $block['group_code'] ?? '');
            $code = OfferServiceGroupPolicy::code($block);
            if (in_array($group, ['destinationen','destinations','route_destinations'], true) || str_contains($code, 'destination')) {
                $data = json_decode((string)($block['data_json'] ?? ''), true);
                if (is_array($data)) {
                    $dest = OfferDestinationService::normalize($data);
                    foreach (['pickup','delivery'] as $role) $values[] = $dest[$role]['country'] ?? $dest[$role]['country_code'] ?? '';
                }
            }
            if (OfferValidationService::isDailyPriceBlock($block)) {
                foreach (OfferValidationService::spotRows($block, $snapshotCountryMap !== null ? [] : null) as $row) {
                    foreach (['sender_country','sender_countries','from_country','recipient_country','recipient_countries','to_country'] as $key) {
                        if (array_key_exists($key, $row)) $values[] = $row[$key];
                    }
                }
            }
            if (OfferBlockEditorRegistry::kind($block) === 'ftl_price_list') {
                $raw = json_decode((string)($block['data_json'] ?? '{}'), true, 64, JSON_THROW_ON_ERROR);
                foreach (FtlPriceListService::normalize($raw['ftl_price_list'] ?? [])['rows'] as $row) $values[] = $row['country'];
            }
        } catch (Throwable) {}
        $codes = [];
        foreach ($values as $value) {
            foreach (OfferValidationService::countryCodesFromValue($pdo, $value, $snapshotCountryMap) as $country) {
                if (!OfferValidationService::countryIsEu($country, $snapshotCountryMap !== null ? $pdo : null)) $codes[$country] = $country;
            }
        }
        return array_values($codes);
    }
}
