<?php
declare(strict_types=1);
/**
 * Angebotsprüfung in der Angebotsansicht.
 * Nutzerauftrag 10.11.2026: gruppierte Liste (blockierende Punkte vor Hinweisen), vollständige Texte,
 * Aktion je Prüfpunkt rechts; viele Hinweise werden ab dem vierten eingeklappt.
 * Erwartet aus show.php: $check, $o, $issueGroupCandidates, $canOfferAction, $tenantOpen, $tenantClosed;
 * optional $serviceGroupUi, $serviceGroupForms (Leistungsgruppenmodus, Nutzerauftrag 10.11.2026).
 */
$validationGroupUi = (isset($serviceGroupUi) && is_array($serviceGroupUi) && !empty($serviceGroupUi['canEdit'])) ? $serviceGroupUi : [];
// Signierter Mandantenbezug wie in der Bausteinauswahl; ohne Mandantenkontext leer.
$validationGroupFields = $validationGroupUi ? \App\Views\OfferServiceGroupForms::fields($serviceGroupForms ?? null, (int)$o['id'], (string)($validationGroupUi['revision'] ?? '')) : '';
$validationGroupCreateUrl = $validationGroupUi ? \App\Views\OfferServiceGroupForms::url($serviceGroupForms ?? null, (int)$o['id']) : '';

$validationStatus = (string)($check['status'] ?? (!empty($check['ready']) ? 'green' : 'red'));
if (!in_array($validationStatus, ['red', 'yellow', 'green'], true)) { $validationStatus = 'red'; }
$validationMeta = \App\Services\OfferValidationService::statusMeta($validationStatus);
$validationIssues = is_array($check['issues'] ?? null) ? $check['issues'] : [];
$validationBlocking = array_values(array_filter($validationIssues, static fn($issue): bool => is_array($issue) && (string)($issue['level'] ?? '') === 'red'));
$validationHints = array_values(array_filter($validationIssues, static fn($issue): bool => is_array($issue) && (string)($issue['level'] ?? '') === 'yellow'));
$validationHasProblems = $validationStatus !== 'green';
$validationBadge = ['red' => 'wc-badge--danger', 'yellow' => 'wc-badge--warning', 'green' => 'wc-badge--success'];
$validationVisibleHints = 3;

$renderValidationAction = static function (array $issue) use ($issueGroupCandidates, $o, $canOfferAction, $tenantOpen, $tenantClosed, $validationGroupUi, $validationGroupFields, $validationGroupCreateUrl): void {
    if (!$canOfferAction('edit')) { return; }
    if (($issue['action_type'] ?? '') === 'load_group' && !empty($issue['group_code'])) {
        $groupCodeIssue = (string)$issue['group_code'];
        $candidates = ($issueGroupCandidates[$groupCodeIssue] ?? []);
        echo '<div class="w-validation-panel__action">';
        if ($candidates && $validationGroupUi) {
            // Leistungsgruppenmodus: derselbe Schreibweg wie die Bausteinauswahl; der alte Ladeweg ändert hier nichts.
            echo \App\Views\OfferValidationGroupAction::render($issue, $candidates, (int)$o['id'], $validationGroupUi, $validationGroupFields, $validationGroupCreateUrl);
        } elseif ($candidates) {
            echo '<form method="post" action="/system/offers/load-block-group/" class="w-validation-add-form">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$o['id'].'"><input type="hidden" name="return_url" value="/system/offers/show/?id='.(int)$o['id'].'&amp;validation_updated=1#validation"><input type="hidden" name="group_code" value="'.e($groupCodeIssue).'">';
            if (count($candidates) === 1) {
                echo '<input type="hidden" name="block_id" value="'.(int)$candidates[0]['id'].'"><button class="uk-button w-primary uk-button-small" type="submit"><span uk-icon="plus"></span> Baustein hinzufügen</button>';
            } else {
                echo '<select class="uk-select uk-form-small" name="block_id" aria-label="Baustein für '.e((string)($issue['title'] ?? '')).'">';
                foreach ($candidates as $candidate) {
                    $label = trim(((string)($candidate['default_display_number'] ?? '') !== '' ? (string)$candidate['default_display_number'].' · ' : '').(string)$candidate['name']);
                    echo '<option value="'.(int)$candidate['id'].'">'.e($label).'</option>';
                }
                echo '</select><button class="uk-button w-primary uk-button-small" type="submit"><span uk-icon="plus"></span> Hinzufügen</button>';
            }
            echo '</form>';
        } else {
            echo $tenantOpen('/system/offers/blocks') ? '<a class="uk-button uk-button-default uk-button-small" href="/system/offers/blocks?group_code='.rawurlencode($groupCodeIssue).'">Baustein anlegen</a>' : '<button class="uk-button uk-button-default uk-button-small" type="button" disabled title="'.$tenantClosed.'"><span uk-icon="lock"></span> Baustein anlegen</button>';
        }
        echo '</div>';
    } elseif (!empty($issue['action_url'])) {
        echo '<div class="w-validation-panel__action"><a class="uk-button uk-button-default uk-button-small" href="'.e((string)$issue['action_url']).'">'.e((string)($issue['action_label'] ?? 'Öffnen')).'</a></div>';
    }
};
// Nutzerauftrag 12.11.2026: Bausteinnummer wie in der Spalte „Nr.“ der Angebotsbausteine vor dem Titel (alle Mandanten).
$validationBlockNumbers = \App\Services\OfferBlockNumberingService::overviewNumbers(is_array($blockInstances ?? null) ? $blockInstances : []);
$renderValidationItem = static function (array $issue) use ($renderValidationAction, $validationBlockNumbers): void {
    $level = (string)($issue['level'] ?? 'yellow');
    $meta = \App\Services\OfferValidationService::statusMeta($level);
    $blockNumber = (string)($validationBlockNumbers[(int)($issue['block_id'] ?? 0)] ?? '');
    echo '<li class="w-validation-panel__item w-validation-panel__item--'.e($level).'">';
    echo '<span class="w-validation-panel__icon" aria-hidden="true"><span uk-icon="icon: '.e((string)($meta['icon'] ?? 'warning')).'; ratio: .8"></span></span>';
    echo '<div class="w-validation-panel__text"><strong class="w-validation-panel__item-title">'.($blockNumber !== '' ? e($blockNumber).' · ' : '').e((string)($issue['title'] ?? '')).'</strong>';
    $message = trim((string)($issue['message'] ?? ''));
    if ($message !== '') { echo '<span class="w-validation-panel__message">'.e($message).'</span>'; }
    echo '</div>';
    $renderValidationAction($issue);
    echo '</li>';
};
$renderValidationGroup = static function (string $key, string $label, array $items, int $visible) use ($renderValidationItem): void {
    if (!$items) { return; }
    echo '<div class="w-validation-panel__group w-validation-panel__group--'.e($key).'"><h3 class="w-validation-panel__group-title" id="validation-group-'.e($key).'">'.e($label).' <span class="w-validation-panel__group-count">'.count($items).'</span></h3>';
    echo '<ul class="w-validation-panel__list" aria-labelledby="validation-group-'.e($key).'">';
    foreach (array_slice($items, 0, $visible) as $issue) { $renderValidationItem($issue); }
    echo '</ul>';
    $hidden = array_slice($items, $visible);
    if ($hidden) {
        echo '<details class="w-validation-panel__more"><summary><span uk-icon="icon: chevron-down; ratio: .8" aria-hidden="true"></span> '.count($hidden).' weitere '.e($label).' anzeigen</summary><ul class="w-validation-panel__list">';
        foreach ($hidden as $issue) { $renderValidationItem($issue); }
        echo '</ul></details>';
    }
    echo '</div>';
};

echo '<section id="validation" class="uk-card uk-card-default w-card w-validation-panel w-validation-panel--'.e($validationStatus).' uk-margin-bottom" aria-labelledby="validation-title">';
echo '<div class="w-validation-panel__head"><div class="w-validation-panel__heading"><h2 class="w-validation-panel__title" id="validation-title">Angebotsprüfung</h2>';
$validationSummary = trim((string)($check['summary'] ?? ''));
if ($validationHasProblems && $validationSummary !== '') { echo '<p class="w-validation-panel__summary">'.e($validationSummary).'</p>'; }
echo '</div><div class="w-validation-panel__meta">';
echo '<span class="wc-badge '.$validationBadge[$validationStatus].' w-validation-panel__status"><span uk-icon="icon: '.e((string)($validationMeta['icon'] ?? 'warning')).'; ratio: .8" aria-hidden="true"></span> '.e((string)($validationMeta['label'] ?? 'Status')).' · '.e((string)($validationMeta['title'] ?? '')).'</span>';
if ($validationHasProblems) {
    $redCount = (int)($check['red_count'] ?? 0);
    $yellowCount = (int)($check['yellow_count'] ?? 0);
    echo '<span class="wc-badge '.($redCount > 0 ? 'wc-badge--danger' : 'wc-badge--neutral').' w-validation-panel__count"><strong>'.$redCount.'</strong> blockierend</span>';
    echo '<span class="wc-badge '.($yellowCount > 0 ? 'wc-badge--warning' : 'wc-badge--neutral').' w-validation-panel__count"><strong>'.$yellowCount.'</strong> Hinweise</span>';
}
echo '</div></div>';
if ($validationHasProblems && ($validationBlocking || $validationHints)) {
    echo '<div class="w-validation-panel__body">';
    $renderValidationGroup('red', 'Blockierende Punkte', $validationBlocking, PHP_INT_MAX);
    $renderValidationGroup('yellow', 'Hinweise', $validationHints, $validationVisibleHints);
    echo '</div>';
}
echo '</section>';
if ($validationGroupUi && $canOfferAction('edit')) {
    // Pflichtfeldfehler der Gruppenauswahl über die gemeinsame Fehlerbehandlung der Bausteinauswahl (Nutzerauftrag 10.11.2026).
    echo '<script src="/assets/admin/offer-block-group-validation.js?v='.hash_file('sha256', dirname(__DIR__,3).'/public/assets/admin/offer-block-group-validation.js').'" defer></script>';
}
