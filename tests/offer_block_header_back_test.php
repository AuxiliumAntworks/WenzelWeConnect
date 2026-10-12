<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/../app/Helpers/admin.php';

// Existing two-argument callers keep the same shared button and other header actions.
$GLOBALS['wenzel_page_header_aside_html'] = '<span>Existing action</span>';
page_back_action('/system/offers/');
$legacy = $GLOBALS['wenzel_page_header_aside_html'];
if (!str_contains($legacy, 'wc-page-header__back') || !str_contains($legacy, '>Zurück</span>') || !str_ends_with($legacy, '<span>Existing action</span>')) {
    throw new RuntimeException('Existing header actions or default back button changed.');
}
unset($GLOBALS['wenzel_page_header_aside_html']);
foreach (['block', 'block-text', 'block-empty', 'block-spot', 'block-freight'] as $mode) {
    $process = proc_open([PHP_BINARY, __DIR__.'/support/intermodal_fixed_page.php', $mode], [1=>['pipe','w'], 2=>['pipe','w']], $pipes);
    $html = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    if (proc_close($process) !== 0 || $errors !== '') { throw new RuntimeException($mode.': '.$errors); }
    if ($mode === 'block-freight') {
        foreach (['Frachtkosten-Matrix laden', 'Stammmatrix übernehmen', 'name="tariff_set_id"', 'name="matrix_preview"', 'name="matrix_check"'] as $removedControl) {
            if (str_contains($html, $removedControl)) { throw new RuntimeException('Removed matrix loader reappeared: '.$removedControl); }
        }
        foreach (['name="content"', 'name="post_content"', 'id="blockPageBreak"', '> Matrix laden</a>'] as $preservedControl) {
            if (!str_contains($html, $preservedControl)) { throw new RuntimeException('Freight block control missing: '.$preservedControl); }
        }
    }
    $dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    $xpath = new DOMXPath($dom);
    $links = $xpath->query('//a[@data-offer-overview-back]');
    $headerLinks = $xpath->query('//header[contains(@class,"wc-page-header")]//a[@data-offer-overview-back]');
    if ($links->length !== 1 || $headerLinks->length !== 1) { throw new RuntimeException($mode.': overview return must occur exactly once in header.'); }
    $link = $links->item(0);
    if ($link->getAttribute('href') !== '/system/offers/show?id=486' || trim($link->textContent) !== 'Zurück zur Übersicht'
        || $link->getAttribute('title') !== 'Öffnet die Übersicht; nicht gespeicherte Änderungen werden verworfen') {
        throw new RuntimeException($mode.': return target, label or unsaved-changes hint lost.');
    }
    if ($xpath->query('//*[@data-block-action-surface]//a[@data-offer-overview-back]')->length !== 0) { throw new RuntimeException('Duplicate in block actions.'); }
    $nav = $xpath->query('//*[@data-block-action-surface]//nav[@aria-label="Bausteinnavigation"]');
    $steps = $xpath->query('//*[@data-block-action-surface]//nav[@aria-label="Bausteinnavigation"]/a');
    if ($nav->length !== 1 || $steps->length !== 2 || $xpath->query('//*[@data-block-action-surface]//a[contains(text(), "Vorheriger") or contains(text(), "Nächster")]')->length !== 0) {
        throw new RuntimeException($mode.': step navigation must have two icon links in the action surface.');
    }
    foreach (['Vorheriger Baustein', 'Nächster Baustein'] as $index => $label) {
        $step = $steps->item($index);
        if ($step->getAttribute('aria-label') !== $label || $step->getAttribute('title') !== $label
            || trim($step->textContent) !== '' || !$xpath->query('./span[@uk-icon]', $step)->length) {
            throw new RuntimeException($mode.': accessible icon-only step action missing.');
        }
    }
    if ($steps->item(0)->getAttribute('href') !== '/system/offers/block-edit/?offer_id=486&id=7339'
        || $steps->item(1)->getAttribute('href') !== ($mode === 'block-freight'
            ? '/system/offers/freight?offer_id=486&block_instance_id=7340'
            : '/system/offers/block-edit/?offer_id=486&id=7341')) {
        throw new RuntimeException($mode.': step destination changed.');
    }
    $actions = $xpath->query('//*[contains(@class,"w-block-save-dock__actions")]/*');
    $expectedActions = ['Schließen' => null, 'Baustein speichern' => 'save', 'Speichern und zur Übersicht' => 'save_overview', 'Speichern und zurück' => 'save_previous', 'Speichern und weiter' => 'save_next', 'Fertig, Speichern und weiter' => 'finish_save_next'];
    if ($actions->length !== count($expectedActions)) { throw new RuntimeException($mode.': missing action'); }
    foreach (array_keys($expectedActions) as $index => $label) {
        $action = $actions->item($index);
        if (trim($action->textContent) !== $label || !str_contains($action->getAttribute('class'), 'wc-button--icon')
            || $action->getAttribute('title') === '' || $xpath->query('./*[@aria-hidden="true"]', $action)->length !== 1
            || $xpath->query('./span[@class="uk-hidden-visually"]', $action)->length !== 1) {
            throw new RuntimeException($mode.': icon, accessible label or tooltip missing: '.$label);
        }
        $value = $expectedActions[$label];
        if ($value !== null && ($action->getAttribute('type') !== 'submit' || $action->getAttribute('name') !== 'save_action'
            || $action->getAttribute('value') !== $value || !str_contains($action->getAttribute('onclick'), "f.value='".$value."'"))) {
            throw new RuntimeException($mode.': save behavior changed: '.$label);
        }
    }
    if ($xpath->query('//form[@id="offerBlockEditForm"]')->length !== 1
        || $xpath->query('//button[@name="save_action"]')->length !== 5) { throw new RuntimeException($mode.': save form actions changed.'); }
}
echo "offer block header back test passed (legacy helper and five editor variants)\n";
