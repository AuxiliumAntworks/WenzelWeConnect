<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$legacy = (string)file_get_contents($root.'/public/index.php');
$controller = (string)file_get_contents($root.'/app/Http/Controller/TenderController.php');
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
    "'/admin/tenders/note-create' => 'noteCreate'",
    "'/admin/tenders/note-edit' => 'noteEdit'",
    "'/admin/tenders/note-update' => 'noteUpdate'",
    "'/admin/tenders/note-delete' => 'noteDelete'",
    "'/admin/tenders/note-image-upload' => 'noteImageUpload'",
    "'/admin/tenders/note-image' => 'noteImage'",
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
    'wenzel_tender_note_sanitize_html',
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
    'function wenzel_tender_note_statuses()',
    "'open'=>['Offen','warning']",
    "'progress'=>['In Bearbeitung','info']",
    "'done'=>['Erledigt','success']",
    'Notizverlauf',
    'ORDER BY n.created_at DESC,n.id DESC',
    'Zeitstempel',
    'data-tender-note-image-id',
    'wenzel_tender_render_note_edit',
    'Notiz bearbeiten',
    'data-tender-note-compose-link',
    'Notiz und eingebettete Screenshots endgültig löschen?',
    'document_id',
] as $needle) {
    if (!str_contains($legacy, $needle)) { $fail('tender note UI requirement missing: '.$needle); }
}

foreach (['w-tender-note-layout', 'w-tender-note__meta', 'w-tender-note__document', 'w-tender-note-editor-card', 'w-tender-note-compose-meta'] as $needle) {
    if (!str_contains($css, $needle)) { $fail('tender note styling missing: '.$needle); }
}

foreach (['Jodit.make', 'extraButtons', 'tenderNoteImage', 'Bild oder Screenshot hochladen', 'picker.click()', 'scrollIntoView', 'behavior: \'smooth\'', 'clipboardData', 'clipboard.files', 'text/rtf', '\\\\pngblip', '\\\\jpegblip', 'imageFilesFromRtf', 'DOMParser', 'data:image', 'insertClipboardText', 'fileFromEmbeddedSource', 'stopImmediatePropagation', 'Screenshot aus der Zwischenablage wird hochgeladen', 'dataTransfer', 'pendingUploads', 'form.requestSubmit()'] as $needle) {
    if (!str_contains($editor, $needle)) { $fail('tender note editor requirement missing: '.$needle); }
}

fwrite(STDOUT, "tender notes test passed\n");
