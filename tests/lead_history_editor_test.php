<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$view = file_get_contents($root.'/app/Admin/lead_detail_view.php');
$controller = file_get_contents($root.'/app/Http/Controller/LeadController.php');
$editorInit = file_get_contents($root.'/public/assets/admin/editorjs-init.js');
$leadWorkspace = file_get_contents($root.'/public/assets/admin/lead-detail-workspace-v1442.js');
$layout = file_get_contents($root.'/app/Admin/Layout.php');

foreach ([
    'Lead-Ansicht' => $view,
    'Lead-Controller' => $controller,
    'Editor-Initialisierung' => $editorInit,
    'Lead-JavaScript' => $leadWorkspace,
    'Admin-Layout' => $layout,
] as $label => $source) {
    if ($source === false) {
        fwrite(STDERR, $label." konnte nicht gelesen werden.\n");
        exit(1);
    }
}

$failures = [];
$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$expect(
    str_contains($view, 'name="entry_text" id="leadEntryText" data-editorjs="on"'),
    'Neue Verlaufseinträge müssen EditorJS aktivieren.'
);
$expect(
    !preg_match('/id="leadEntryText"[^>]*(?:data-editorjs="off"|required)/', $view),
    'Das versteckte EditorJS-Textarea darf weder deaktiviert noch nativ required sein.'
);
$expect(
    str_contains($leadWorkspace, 'function entryHasVisibleText()'),
    'Die Lead-Validierung muss den sichtbaren Editorinhalt prüfen.'
);
$expect(
    str_contains($editorInit, 'if (ev.defaultPrevented) return;'),
    'Die Editor-Synchronisierung muss eine zuvor fehlgeschlagene Formularvalidierung respektieren.'
);
$expect(
    str_contains((string)file_get_contents($root.'/app/Services/LeadHistoryService.php'), '!editorjs_has_visible_content($entryText)') && str_contains($controller, 'LeadHistoryService::create(') && str_contains($controller, 'LeadHistoryService::update('),
    'Anlage und Bearbeitung müssen leere EditorJS-Dokumente serverseitig ablehnen.'
);
$expect(
    str_contains($view, 'lead-detail-workspace-v1442.js?v=1449'),
    'Das geänderte Lead-JavaScript benötigt eine neue Cache-Version.'
);
$expect(
    str_contains($layout, 'editorjs-init.js?v=1266'),
    'Die geänderte Editor-Initialisierung benötigt eine neue Cache-Version.'
);

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures)."\n");
    exit(1);
}

echo "Lead history editor regression checks passed.\n";
