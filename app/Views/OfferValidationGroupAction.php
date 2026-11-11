<?php
declare(strict_types=1);
namespace App\Views;

use App\Services\OfferCustomsGroupCheck;
use App\Services\OfferServiceGroupPolicy;

/**
 * Prüfpunkt-Aktion „Baustein hinzufügen“ bei aktiven Leistungsgruppen (Nutzerauftrag 10.11.2026).
 * Verwendet denselben Schreibweg wie die Bausteinauswahl (/system/offers/service-groups, action=load_block)
 * einschließlich Angebotsversion und – im Mandantenpfad – signiertem Formularbezug.
 * Zielgruppe: vom Prüfpunkt vorgegeben, sonst eindeutig zulässige Gruppe, sonst Auswahl.
 * Darstellung only; Berechtigung und Zuordnung prüft der Schreibweg.
 */
final class OfferValidationGroupAction
{
    public static function render(array $issue, array $candidates, int $offerId, array $serviceGroupUi, string $serviceGroupFields, string $createGroupUrl): string
    {
        $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $needsGroup = false;
        foreach ($candidates as $candidate) { if (!empty($candidate['requires_service_group']) || !array_key_exists('requires_service_group', $candidate)) { $needsGroup = true; } }
        $groupField = '';
        if ($needsGroup) {
            $targets = self::targets($candidates, (array)($serviceGroupUi['targets'] ?? $serviceGroupUi['groups'] ?? []));
            $fixed = (int)($issue['target_group_id'] ?? 0);
            if ($fixed > 0 && isset($targets[$fixed])) { $targets = [$fixed => $targets[$fixed]]; }
            if (!$targets) {
                return '<a class="uk-button uk-button-default uk-button-small" href="'.$e($createGroupUrl).'">Leistungsgruppe anlegen</a>';
            }
            if (count($targets) === 1) {
                $groupField = '<input type="hidden" name="group_id" value="'.(int)array_key_first($targets).'">';
            } else {
                $groupField = '<select class="uk-select uk-form-small" name="group_id" required aria-label="Leistungsgruppe für '.$e((string)($issue['title'] ?? '')).'"><option value="">Leistungsgruppe wählen</option>';
                foreach ($targets as $id => $title) { $groupField .= '<option value="'.(int)$id.'">'.$e($title).'</option>'; }
                $groupField .= '</select>';
            }
        }
        $html = '<form method="post" action="/system/offers/service-groups" class="w-validation-add-form">'.\csrf_field()
            .'<input type="hidden" name="offer_id" value="'.$offerId.'">'.$serviceGroupFields
            .'<input type="hidden" name="action" value="load_block"><input type="hidden" name="revision" value="'.$e((string)($serviceGroupUi['revision'] ?? '')).'">'.$groupField;
        if (count($candidates) === 1) {
            return $html.'<input type="hidden" name="block_id" value="'.(int)$candidates[0]['id'].'"><button class="uk-button w-primary uk-button-small" type="submit"><span uk-icon="plus"></span> Baustein hinzufügen</button></form>';
        }
        $html .= '<select class="uk-select uk-form-small" name="block_id" aria-label="Baustein für '.$e((string)($issue['title'] ?? '')).'">';
        foreach ($candidates as $candidate) {
            $label = trim(((string)($candidate['default_display_number'] ?? '') !== '' ? (string)$candidate['default_display_number'].' · ' : '').(string)$candidate['name']);
            $html .= '<option value="'.(int)$candidate['id'].'">'.$e($label).'</option>';
        }
        return $html.'</select><button class="uk-button w-primary uk-button-small" type="submit"><span uk-icon="plus"></span> Hinzufügen</button></form>';
    }

    /** @return array<int,string> zulässige Zielgruppen in Dokumentreihenfolge (mindestens ein Kandidat passt). */
    private static function targets(array $candidates, array $groups): array
    {
        $out = [];
        foreach ($groups as $group) {
            if (!is_array($group) || (isset($group['is_enabled']) && (int)$group['is_enabled'] !== 1)) continue;
            $legacy = OfferServiceGroupPolicy::isLegacyGroup($group);
            if (!$legacy && !OfferServiceGroupPolicy::isGroup($group)) continue;
            $kind = (string)($group['service_group_kind'] ?? '');
            foreach ($candidates as $candidate) {
                $kinds = (array)($candidate['service_group_kinds_allowed'] ?? []);
                if ($legacy || !$kinds || in_array($kind, $kinds, true)) { $out[(int)$group['id']] = OfferCustomsGroupCheck::groupTitle($group); break; }
            }
        }
        return $out;
    }
}
