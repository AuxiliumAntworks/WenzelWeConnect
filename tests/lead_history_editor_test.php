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
    str_contains($view, 'lead-detail-workspace-v1442.js?v=1450'),
    'Das geänderte Lead-JavaScript benötigt eine neue Cache-Version.'
);
$expect(
    str_contains($layout, 'editorjs-init.js?v=1266'),
    'Die geänderte Editor-Initialisierung benötigt eine neue Cache-Version.'
);

$expect(!str_contains($view, "resultLabel((string)\$entry['result_code'])"), 'Ergebnis-Markierungen dürfen im Verlauf nicht angezeigt werden.');
$expect(!str_contains($view, 'name="entry_result_code"') && !str_contains($view, 'w-lead-result-shortcut'), 'Ergebnisauswahl und Schnellwahl müssen aus Verlaufseinträgen entfernt sein.');
$expect(!str_contains($leadWorkspace, 'entryResult') && !str_contains($leadWorkspace, 'syncEditResult'), 'Verlauf darf keine Ergebnis-Auswahl voraussetzen.');
$expect(!str_contains($view, 'name="entry_follow_up_at"'), 'Wiedervorlage darf bei Anlage und Bearbeitung von Verlaufseinträgen nicht angeboten werden.');
$expect(str_contains($view, 'w-lead-entry-tag followup'), 'Bestehende Wiedervorlagen bleiben im Verlauf sichtbar.');

$expect(!str_contains($view, 'js-lead-followup-appointment'), 'Folgetermin-Button darf im Bearbeitungsverlauf nicht angezeigt werden.');

$masterView = (string)file_get_contents($root.'/app/Admin/lead_master_details.php');
$expect(str_contains($masterView, 'id="leadMasterResult"'), 'Das Ergebnisfeld in den Stammdaten bleibt erhalten.');
$actionStart = strpos($view, 'wc-focus-surface__actions w-lead-action-surface__actions');
$editButton = strpos($view, '> Stammdaten bearbeiten</button>');
$moreMenu = strpos($view, 'w-lead-more-menu');
$expect($actionStart !== false && $editButton > $actionStart && $editButton < $moreMenu, 'Stammdaten bearbeiten muss direkt in der Aktionsfläche stehen.');
$expect(!str_contains($masterView, 'js-lead-master-edit') && !str_contains($view, '> Details bearbeiten</a>'), 'Der verschobene Button darf nicht zusätzlich im Details-Bereich oder Mehr-Menü stehen.');
$expect(str_contains($leadWorkspace, "function openEditor(){showDetailsTab();"), 'Der Aktionsbutton muss den Details-Reiter mit dem Editor öffnen.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures)."\n");
    exit(1);
}

echo "Lead history editor regression checks passed.\n";
