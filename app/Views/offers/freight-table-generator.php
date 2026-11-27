<?php
/**
 * Frachttabelle erzeugen (Menü Preisanfragen; Nutzerauftrag 25.11.2026, Design freigegeben 25.11.2026).
 * Sections: Vorlage, Grunddaten, Zonen, Zeilen, Notiz (Editor.js, Variablen Benutzer), Vorschau.
 */
use App\Admin\Ui;
use App\Http\Controller\FreightTableGeneratorController as Controller;
use App\Services\FreightTableGeneratorService as Generator;
use App\Services\FreightTableTemplateStore as Templates;

$errors = is_array($errors ?? null) ? $errors : [];
$settings = is_array($settings ?? null) ? $settings : Generator::defaults();
$value = static fn(string $key): string => is_bool($settings[$key] ?? null) ? '' : (string)($settings[$key] ?? '');
$checked = static fn(string $key): string => !empty($settings[$key]) ? ' checked' : '';
$fieldId = static fn(string $key): string => 'ft-'.str_replace(['_', '.'], '-', $key);
$invalid = static fn(string $key): string => isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="'.e('ft-'.str_replace(['_', '.'], '-', $key)).'-error"' : '';
$error = static fn(string $key): string => isset($errors[$key]) ? '<p class="wc-field__error" id="'.e('ft-'.str_replace(['_', '.'], '-', $key)).'-error" role="alert">'.e($errors[$key]).'</p>' : '';
$label = static fn(string $key, string $text): string => '<label class="wc-field__label" for="'.e('ft-'.str_replace('_', '-', $key)).'">'.e($text).'</label>';
$input = static function (string $key, string $text, string $mode = 'numeric', string $suffix = '') use ($value, $fieldId, $invalid, $error, $label): string {
    return '<div class="wc-field">'.$label($key, $text).'<input class="wc-input" form="ft-form" id="'.e($fieldId($key)).'" name="'.e($key).'" value="'.e($value($key)).'" inputmode="'.$mode.'" autocomplete="off"'.$invalid($key).($suffix !== '' ? ' placeholder="'.e($suffix).'"' : '').'>'.$error($key).'</div>';
};
$select = static function (string $key, string $text, array $options, bool $placeholder = false) use ($value, $fieldId, $invalid, $error, $label): string {
    $html = '<div class="wc-field">'.$label($key, $text).'<select class="wc-select" form="ft-form" id="'.e($fieldId($key)).'" name="'.e($key).'"'.$invalid($key).'>';
    if ($placeholder) { $html .= '<option value="">Bitte wählen</option>'; }
    foreach ($options as $optionValue => $optionLabel) { $html .= '<option value="'.e((string)$optionValue).'"'.((string)$optionValue === $value($key) ? ' selected' : '').'>'.e((string)$optionLabel).'</option>'; }
    return $html.'</select>'.$error($key).'</div>';
};
$checkbox = static fn(string $key, string $text, string $attributes = ''): string => '<div class="wc-field wc-form-grid__full"'.$attributes.'>'.Ui::checkbox($key, $text, !empty($settings[$key]), '1', '', ['id' => $fieldId($key), 'form' => 'ft-form'] + (isset($errors[$key]) ? ['aria-invalid' => 'true', 'aria-describedby' => $fieldId($key).'-error'] : [])).$error($key).'</div>';
$section = static fn(string $icon, string $title, string $body, string $attributes = ''): string => '<section class="wc-section"'.$attributes.'><header class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="'.e($icon).'"></span><div class="wc-section__heading"><h2 class="wc-section__title">'.e($title).'</h2></div></header><div class="wc-section__body">'.$body.'</div></section>';
$weightBasis = in_array($value('price_basis'), ['GW', 'PP'], true);
$unitOptions = [];
$unitLabels = [];
foreach ($loadUnits as $unit) { $unitOptions[$unit['code']] = $unit['label']; $unitLabels[$unit['code']] = Generator::unitLabel($unit); }
$currentUnitLabel = $unitLabels[$value('load_unit_code')] ?? 'Lademittel';
// Zeilenliste (Nutzerentscheidung 26.11.2026, Gestaltung freigegeben): Form x/ab/bis, Menge, „je Lademittel“ nur bei „ab“.
$quantityRow = static function (string $index, array $row, string $unitLabel) use ($errors, $error, $invalid): string {
    $key = 'quantity_rows.'.$index;
    $id = 'ft-quantity-rows-'.$index;
    $form = (string)($row['form'] ?? 'exact');
    $options = '';
    foreach (Generator::QUANTITY_FORMS as $optionValue => $optionLabel) { $options .= '<option value="'.e($optionValue).'"'.($optionValue === $form ? ' selected' : '').'>'.e($optionLabel).'</option>'; }
    $number = is_numeric($index) ? (int)$index + 1 : '';
    return '<div class="w-freight-table__row" data-ft-row>'
        .'<span class="w-freight-table__row-no" data-ft-row-no>'.e((string)$number).'</span>'
        .'<div class="wc-field"><label class="wc-field__label w-freight-table__row-label" for="'.e($id).'-form">Form</label><select class="wc-select" form="ft-form" id="'.e($id).'-form" name="quantity_rows['.e($index).'][form]" data-ft-row-form'.$invalid($key.'.form').'>'.$options.'</select>'.$error($key.'.form').'</div>'
        .'<div class="wc-field"><label class="wc-field__label w-freight-table__row-label" for="'.e($id).'-quantity">Menge</label><input class="wc-input" form="ft-form" id="'.e($id).'-quantity" name="quantity_rows['.e($index).'][quantity]" value="'.e((string)($row['quantity'] ?? '')).'" inputmode="numeric" autocomplete="off"'.$invalid($key.'.quantity').'>'.$error($key.'.quantity').'</div>'
        .'<div class="wc-field w-freight-table__per-unit'.($form === 'from' ? '' : ' w-freight-table__per-unit--off').'" data-ft-per-unit'.($form === 'from' ? '' : ' aria-hidden="true"').'>'.Ui::checkbox('quantity_rows['.$index.'][per_unit]', 'je '.$unitLabel, !empty($row['per_unit']), '1', '', ['id' => $id.'-per-unit', 'form' => 'ft-form', 'data-ft-row-per-unit' => '1'] + ($form === 'from' ? [] : ['disabled' => true])).'</div>'
        .Ui::button('', '', 'ghost', 'trash', ['type' => 'button', 'data-ft-row-remove' => '1', 'aria-label' => 'Zeile '.$number.' entfernen', 'title' => 'Zeile entfernen'])
        .'</div>';
};
$quantityRows = array_values(is_array($settings['quantity_rows'] ?? null) ? $settings['quantity_rows'] : []);
$quantityList = '<div class="w-freight-table__rows" data-ft-rows>'
    .'<div class="w-freight-table__rows-head" aria-hidden="true"><span>#</span><span>Form</span><span>Menge</span><span>je Lademittel</span><span></span></div>'
    .'<div data-ft-row-list>';
foreach ($quantityRows as $index => $row) { $quantityList .= $quantityRow((string)$index, is_array($row) ? $row : [], $currentUnitLabel); }
$quantityList .= '</div><template data-ft-row-template>'.$quantityRow('__i__', ['form' => 'exact', 'quantity' => ''], $currentUnitLabel).'</template>'
    .(isset($errors['quantity_rows']) ? '<p class="wc-field__error" id="ft-quantity-rows-error" role="alert">'.e($errors['quantity_rows']).'</p>' : '')
    .'<div class="w-freight-table__row-actions">'.Ui::button('Zeile hinzufügen', '', 'secondary', 'plus', ['type' => 'button', 'data-ft-row-add' => '1']).'</div></div>';

page_start('Frachttabelle erzeugen', 'Leere Frachttabelle für Frachtführer als Excel-Datei');
$asset = static function (string $path): string { $hash = @hash_file('sha256', dirname(__DIR__, 3).'/public/'.$path); return '/'.$path.'?v='.($hash !== false ? substr($hash, 0, 12) : '1'); };
echo '<link rel="stylesheet" href="'.e($asset('assets/admin/freight-table-generator.css')).'">';
if (isset($_GET['saved'])) { echo Ui::alert('Vorlage gespeichert.', 'success'); }
if (isset($_GET['deleted'])) { echo Ui::alert('Vorlage gelöscht.', 'success'); }
$pageError = (string)($_GET['error'] ?? '');
if ($pageError === 'template') { echo Ui::alert('Die Vorlage wurde nicht gefunden.', 'danger'); }
if ($pageError === 'save') { echo Ui::alert('Die Vorlage konnte nicht gespeichert werden.', 'danger'); }
if ($pageError === 'migration' || empty($templatesReady)) { echo Ui::alert('Vorlagen benötigen die Datenbankmigration 543_freight_table_templates.sql.', 'warning'); }
if ($errors) { echo Ui::alert('Bitte die markierten Angaben prüfen.', 'danger'); }

echo '<div class="w-freight-table">';
// Vorlage
$templateOptions = '<option value="">Vorlage wählen</option>';
foreach ($templates as $template) { $templateOptions .= '<option value="'.(int)$template['id'].'"'.((int)$template['id'] === (int)$templateId ? ' selected' : '').'>'.e($template['name']).'</option>'; }
$templateBody = '<div class="wc-form-grid">'
    .'<div class="wc-field"><label class="wc-field__label" for="ft-template">Gespeicherte Vorlage</label><div class="w-freight-table__inline">'
    .'<form method="get" action="'.e(Controller::PATH).'" class="w-freight-table__inline w-freight-table__load"><select class="wc-select" id="ft-template" name="template"'.(empty($templates) ? ' disabled' : '').'>'.$templateOptions.'</select>'
    .Ui::button('Laden', '', 'secondary', 'folder', ['type' => 'submit'] + (empty($templates) ? ['disabled' => 'disabled'] : [])).'</form>';
if (!empty($canEditTemplates) && (int)$templateId > 0) {
    $templateBody .= '<form method="post" action="'.e(Controller::PATH).'/template-delete" data-ft-confirm="Vorlage „'.e($templateName).'“ löschen?">'.csrf_field().'<input type="hidden" name="template_id" value="'.(int)$templateId.'">'
        .Ui::button('', '', 'secondary', 'trash', ['type' => 'submit', 'aria-label' => 'Geladene Vorlage löschen', 'title' => 'Geladene Vorlage löschen']).'</form>';
}
$templateBody .= '</div></div>';
if (!empty($canEditTemplates)) {
    $templateBody .= '<div class="wc-field"><label class="wc-field__label" for="ft-template-name">Name der Vorlage</label><input class="wc-input" form="ft-form" id="ft-template-name" name="template_name" maxlength="'.Templates::MAX_NAME.'" value="'.e((string)$templateName).'" autocomplete="off"'.$invalid('template_name').'>'
        .($error('template_name') ?: '<p class="wc-field__help">Nur zum Speichern nötig. Gleicher Name aktualisiert die Vorlage.</p>').'</div>';
}
$templateBody .= '</div>';
echo '<div class="wc-card">'.$section('bookmark', 'Vorlage', $templateBody).'</div>';

// Formular
echo '<form method="post" action="'.e(Controller::PATH).'/generate" id="ft-form" class="wc-card" data-ft-form data-ft-preview-url="'.e(Controller::PATH).'/preview" data-ft-unit-labels="'.e((string)json_encode($unitLabels, JSON_UNESCAPED_UNICODE)).'" novalidate>'.csrf_field()
    .'<input type="hidden" name="template_id" value="'.(int)$templateId.'">';
echo $section('settings', 'Grunddaten', '<div class="wc-form-grid">'
    .$select('price_basis', 'Preisart', Generator::PRICE_BASES)
    .$select('load_unit_code', 'Lademittel', $unitOptions, true)
    .$input('weight_from', 'Gewicht von kg', 'decimal')
    .$input('weight_to', 'Gewicht bis kg', 'decimal')
    .$input('height_cm', 'Höhe cm', 'decimal')
    .'</div>');
echo $section('location', 'Zonen', '<div class="wc-form-grid">'
    .$input('zones', 'Anzahl Zonen (1–'.Generator::MAX_ZONES.')')
    .$select('zone_kind', 'Zonenangaben', Generator::ZONE_KINDS)
    .'<div data-ft-zone-rows'.($value('zone_kind') === 'none' ? ' hidden' : '').'>'.$input('zone_rows', 'Zeilen Zonenangaben (1–'.Generator::MAX_ZONE_ROWS.')').'</div>'
    .'</div>');
echo $section('list', 'Zeilen', '<div class="wc-form-grid">'
    .$input('row_count', 'Anzahl Zeilen (1–'.Generator::MAX_ROWS.')')
    .'<div class="wc-form-grid__full" data-ft-group="weight"'.($weightBasis ? '' : ' hidden').'><div class="wc-form-grid">'
        .$input('weight_start', 'Erste Gewichtsstufe bis kg', 'decimal')
        .$input('weight_step', 'Schrittweite kg', 'decimal')
        .$checkbox('additional_weight', 'Schlusszeile „je weitere 100 kg“', ' data-ft-only="GW"'.($value('price_basis') === 'GW' ? '' : ' hidden'))
    .'</div></div>'
    .'<div class="wc-form-grid__full" data-ft-group="quantity"'.($weightBasis ? ' hidden' : '').'><div class="wc-form-grid">'
        .$input('quantity_start', 'Startmenge')
        .$input('quantity_step', 'Schrittweite')
        .'<div class="wc-form-grid__full w-freight-table__row-actions">'.Ui::button('Liste neu erzeugen', '', 'secondary', 'refresh', ['type' => 'button', 'data-ft-rows-rebuild' => '1']).'<span class="wc-field__help">Füllt die Zeilen aus Startmenge, Schrittweite und Anzahl; danach je Zeile änderbar.</span></div>'
        .'<div class="wc-form-grid__full">'.$quantityList.'</div>'
    .'</div></div>'
    .$checkbox('hint_column', 'Hinweisspalte')
    .'</div>');
echo $section('file-text', 'Notiz', '<div class="wc-field">'.$label('note', 'Notiz für die Excel-Datei')
    .'<textarea class="uk-textarea" form="ft-form" id="ft-note" name="note" rows="4" data-editorjs="on"'.\App\Services\EditorVariableCatalogService::attributes($noteVariables).$invalid('note').'>'.e((string)$note).'</textarea>'
    .($error('note') ?: '<p class="wc-field__help">Erscheint in der Excel-Datei über der Tabelle (als einfacher Text). Variablen werden beim Erzeugen eingesetzt.</p>').'</div>');
echo $section('table', 'Vorschau', '<p class="wc-field__help" data-ft-preview-status role="status" aria-live="polite">Die Vorschau zeigt den Aufbau der Tabelle.</p><div class="wc-table-wrap w-freight-table__preview" data-ft-preview></div>', ' data-ft-preview-section');
echo '<div class="wc-actions w-freight-table__actions">';
if (!empty($canEditTemplates)) { echo Ui::button('Als Vorlage speichern', '', 'secondary', 'bookmark', ['type' => 'submit', 'formaction' => Controller::PATH.'/template-save', 'data-ft-save' => '1']); }
echo Ui::button('Excel erzeugen', '', 'primary', 'download', ['type' => 'submit']);
echo '</div></form></div>';
echo '<script src="'.e($asset('assets/admin/freight-table-generator.js')).'" defer></script>';
page_end();
