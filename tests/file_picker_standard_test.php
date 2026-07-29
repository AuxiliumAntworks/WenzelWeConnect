<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$ui = (string)file_get_contents($root.'/app/Admin/Ui.php');
$script = (string)file_get_contents($root.'/public/assets/admin/file-picker.js');
$styles = (string)file_get_contents($root.'/public/assets/design-system/wc-design-system.css');
$layout = (string)file_get_contents($root.'/app/Admin/Layout.php');
$catalog = (string)file_get_contents($root.'/app/Views/settings/design-system.php');
$patterns = (string)file_get_contents($root.'/app/Views/settings/design-patterns.php');
$guide = (string)file_get_contents($root.'/_readme/DESIGN_SYSTEM.md');

$assertContains = static function (string $source, string $needle, string $message): void {
    if (!str_contains($source, $needle)) {
        fwrite(STDERR, $message.': '.$needle.PHP_EOL);
        exit(1);
    }
};

$assertContains($ui, 'public static function filePicker(', 'Global file-picker component is missing');
$assertContains($ui, 'data-wc-file-picker', 'Global file-picker marker is missing');
$assertContains($ui, 'Dateien hier ablegen oder auswählen', 'Global multi-file drop instruction is missing');
$assertContains($layout, "assets/admin/file-picker.js", 'Global file-picker script is not loaded by the admin layout');
$assertContains($script, "root.querySelectorAll('input[type=\"file\"]')", 'Native file inputs are not globally enhanced');
$assertContains($script, "picker.addEventListener('drop'", 'Global file picker has no drop handler');
$assertContains($script, 'input.files = droppedFiles', 'Dropped files are not assigned to the native input');
$assertContains($script, 'MutationObserver', 'Dynamically inserted upload fields are not enhanced');
$assertContains($styles, '.wc-file-picker.is-drag-over', 'Drag-over state is not visibly styled');
$assertContains($catalog, "Ui::filePicker('design_system_files[]'", 'UI catalog does not demonstrate the standard file picker');
$assertContains($catalog, 'Verbindlicher Standard', 'UI catalog does not identify file uploads as a binding standard');
$assertContains($patterns, 'Upload-Komponente mit Drag-and-drop', 'Design patterns do not describe drag-and-drop');
$assertContains($guide, '### Datei-Uploads und Drag-and-drop', 'Design-system guide is missing upload rules');
$assertContains($guide, 'Ein optisches oder funktionales Opt-out ist nicht vorgesehen.', 'Design-system guide permits bypassing the global upload standard');

if (str_contains($script, 'wcFilePickerIgnore') || str_contains($catalog.$styles, 'wc-upload-button')) {
    fwrite(STDERR, "An obsolete upload opt-out or alternate upload component remains.\n");
    exit(1);
}

echo "file_picker_standard_test: ok\n";
