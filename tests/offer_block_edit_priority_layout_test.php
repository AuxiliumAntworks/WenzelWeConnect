<?php
declare(strict_types=1);

$viewPath = dirname(__DIR__).'/app/Views/offers/block-edit.php';
$view = file_get_contents($viewPath);
$serviceViews = file_get_contents(dirname(__DIR__).'/app/Views/offers/service-options/transit-form.php')
    .file_get_contents(dirname(__DIR__).'/app/Views/offers/service-options/central-additional-form.php');
if (!is_string($view) || !is_string($serviceViews)) {
    throw new RuntimeException('offer block edit sources unavailable');
}

foreach ([
    'data-block-context-info',
    'data-priority-step="1"',
    'data-priority-step="2"',
    'data-priority-step="4"',
    'data-block-details="text-tools"',
    'Variablen für Textbereiche',
    'data-block-details="advanced-settings"',
    'id="blockEditStatus" name="edit_status"',
] as $invariant) {
    if (!str_contains($view, $invariant)) {
        throw new RuntimeException('priority layout invariant missing: '.$invariant);
    }
}

$position = strpos($view, '>Position im Angebot<');
$pageBreak = strpos($view, 'name="page_break_mode"');
$intro = strpos($view, 'data-priority-step="2"');
$details = strpos($view, "if (\$editorKind === 'scale')");
$outro = strpos($view, 'data-priority-step="4"');
$textTools = strpos($view, 'data-block-details="text-tools"');
$advanced = strpos($view, 'data-block-details="advanced-settings"');
if ($position === false || $pageBreak === false || $intro === false || $details === false || $outro === false || $textTools === false || $advanced === false
    || !($position < $pageBreak && $pageBreak < $intro && $intro < $details && $details < $outro && $outro < $textTools && $textTools < $advanced)) {
    throw new RuntimeException('offer block priority order is incorrect');
}

if (str_contains($view, '>Inhalt</h3>') || str_contains($view, '>Detailinformationen</')) {
    throw new RuntimeException('redundant content headings must remain omitted');
}

if (str_contains($view, '>Automatische Nummerierung<')) {
    throw new RuntimeException('automatic numbering must be replaced by page-break controls in the position section');
}

if (str_contains($view, 'data-block-details="text-tools" open')
    || str_contains($view, 'data-block-details="advanced-settings" open')) {
    throw new RuntimeException('secondary offer block sections must remain collapsed initially');
}

foreach (['Status &amp; Prüfhinweis', 'name="required_hint"', 'Änderungen sicher übernehmen', 'Wählen Sie, wie es nach dem Speichern weitergehen soll.'] as $removedStatusContent) {
    if (str_contains($view, $removedStatusContent)) {
        throw new RuntimeException('obsolete status content remains visible: '.$removedStatusContent);
    }
}

if (!str_contains($serviceViews, 'data-transit-time-info')
    || str_contains($serviceViews, '<div class="uk-alert-primary" uk-alert><strong>Laufzeiten ·')) {
    throw new RuntimeException('transit-time explanation must be available only through the compact info icon');
}
foreach (['data-transit-time-service-editor', 'data-transit-time-service-select', 'data-transit-time-service-preview'] as $previewInvariant) {
    if (!str_contains($serviceViews, $previewInvariant) || !str_contains($view, $previewInvariant)) {
        throw new RuntimeException('reactive transit-time preview missing: '.$previewInvariant);
    }
}

if (!str_contains($serviceViews, 'data-additional-services-info')
    || !str_contains($serviceViews, '<div class="uk-card-footer" data-additional-services-actions>')
    || !str_contains($serviceViews, 'data-additional-services-actions><div class="w-actions">')
    || str_contains($serviceViews, '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Zusatzleistungen</strong>')
    || str_contains($serviceViews, 'Leistungen übernehmen und bearbeiten</button><a class="uk-button uk-button-default uk-button-small"')) {
    throw new RuntimeException('additional-services hint or action formatting is incorrect');
}

foreach (['data-spot-direct-info', 'data-spot-takeover-info'] as $spotInfoInvariant) {
    if (!str_contains($view, $spotInfoInvariant)) {
        throw new RuntimeException('compact daily-price information missing: '.$spotInfoInvariant);
    }
}
if (!str_contains($view, '<section class="wc-section" data-spot-direct-section')
    || !str_contains($view, '<header class="wc-section__header">')
    || !str_contains($view, '<h3 class="wc-section__title">Direkte Eingabe der Tagespreis-Werte</h3>')) {
    throw new RuntimeException('daily-price direct entry must use the global section component');
}
if (str_contains($view, '<strong>Saubere Tagespreis-Logik</strong>')
    || str_contains($view, '<div class="uk-alert-primary" uk-alert><strong>Frachtkosten SPOT</strong>')) {
    throw new RuntimeException('daily-price guidance must not occupy an alert box');
}

echo "offer block edit priority layout test passed\n";
