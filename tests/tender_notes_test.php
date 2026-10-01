<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$controller = (string)file_get_contents($root.'/app/Http/Controller/TenderController.php');
$schema = (string)file_get_contents($root.'/app/Services/TenderSchemaService.php');
$noteService = (string)file_get_contents($root.'/app/Services/TenderNoteService.php');
$renderer = (string)file_get_contents($root.'/app/Views/TenderRenderer.php');
$module = $schema.$noteService.$renderer.file_get_contents($root.'/app/Views/tenders/detail-notes.php').file_get_contents($root.'/app/Services/TenderPageService.php');
$routes = (string)file_get_contents($root.'/app/Http/routes.php');
$migration = (string)file_get_contents($root.'/_database/migrations/259_tender_notes.sql');
$css = (string)file_get_contents($root.'/public/assets/admin/tender-notes.css');
$editor = (string)file_get_contents($root.'/public/assets/admin/tender-note-editor.js');

$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};

foreach (['CREATE TABLE IF NOT EXISTS tender_notes', 'status_code VARCHAR(30)', 'document_id BIGINT UNSIGNED', 'CREATE TABLE IF NOT EXISTS tender_note_images'] as $needle) {
    if (!str_contains($migration, $needle)) { $fail('tender note migration missing: '.$needle); }
}

foreach ([
    "'/system/tenders/note-create' => 'noteCreate'",
    "'/system/tenders/note-edit' => 'noteEdit'",
    "'/system/tenders/note-update' => 'noteUpdate'",
    "'/system/tenders/note-delete' => 'noteDelete'",
    "'/system/tenders/note-image-upload' => 'noteImageUpload'",
    "'/system/tenders/note-image' => 'noteImage'",
] as $needle) {
    if (!str_contains($routes, $needle)) { $fail('tender note route missing: '.$needle); }
}

foreach ([
    'public function noteCreate(): never',
    'public function noteEdit(): void',
    'public function noteUpdate(): never',
    'public function noteDelete(): never',
    'public function noteImageUpload(): never',
    'public function noteImage(): never',
    'TenderNoteService::noteSanitizeHtml',
    'tender_documents WHERE id=:id AND tender_id=:tender_id',
    'image/jpeg',
    'image/png',
    'image/webp',
    'tender.note_updated',
    'tender.note_deleted',
] as $needle) {
    if (!str_contains($controller, $needle)) { $fail('tender note controller requirement missing: '.$needle); }
}

foreach ([
    'public static function noteStatuses()',
    "'open'=>['Offen','warning']",
    "'progress'=>['In Bearbeitung','info']",
    "'done'=>['Erledigt','success']",
    'Notizverlauf',
    'ORDER BY n.created_at DESC,n.id DESC',
    'Zeitstempel',
    'data-tender-note-image-id',
    'public static function renderNoteEdit',
    'Notiz bearbeiten',
    'data-tender-note-compose-link',
    'Notiz und eingebettete Screenshots endgültig löschen?',
    'document_id',
] as $needle) {
    if (!str_contains($module, $needle)) { $fail('tender note module requirement missing: '.$needle); }
}

foreach (['w-tender-note-layout', 'w-tender-note__meta', 'w-tender-note__document', 'w-tender-note-editor-card', 'w-tender-note-compose-meta'] as $needle) {
    if (!str_contains($css, $needle)) { $fail('tender note styling missing: '.$needle); }
}

foreach (['Jodit.make', 'extraButtons', 'tenderNoteImage', 'Bild oder Screenshot hochladen', 'picker.click()', 'scrollIntoView', 'behavior: \'smooth\'', 'clipboardData', 'clipboard.files', 'text/rtf', '\\\\pngblip', '\\\\jpegblip', 'imageFilesFromRtf', 'DOMParser', 'data:image', 'insertClipboardText', 'fileFromEmbeddedSource', 'stopImmediatePropagation', 'Screenshot aus der Zwischenablage wird hochgeladen', 'dataTransfer', 'pendingUploads', 'form.requestSubmit()'] as $needle) {
    if (!str_contains($editor, $needle)) { $fail('tender note editor requirement missing: '.$needle); }
}

fwrite(STDOUT, "tender notes test passed\n");
