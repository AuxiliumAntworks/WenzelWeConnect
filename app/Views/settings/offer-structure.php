<?php page_back_action('/system/settings/offers', 'Zurück zu den Einstellungen'); page_start('Angebotsstruktur','Globale Reihenfolge, Überbausteine und Nummerierung der Angebotsbausteine.');alert_saved();$children=[];$main=[];foreach($rules as $rule){$parent=(string)($rule['parent_key']??'');if($parent==='')$main[]=$rule;else$children[$parent][]=$rule;}$ordered=[];foreach($main as $rule){$ordered[]=$rule;foreach($children[$rule['area_key']]??[] as $child)$ordered[]=$child;}foreach($children as $parent=>$items){if(array_filter($main,static fn($rule)=>$rule['area_key']===$parent))continue;foreach($items as $item)$ordered[]=$item;} ?>
<?php
$blocksByArea = [];
foreach ($structureBlocks as $structureBlock) { $blocksByArea[(string)$structureBlock['insert_area']][] = $structureBlock; }
?>
<?php if ($assignmentError !== ''): ?><div class="uk-alert-danger" role="alert"><?= e($assignmentError) ?></div><?php endif; ?>
<?php if ($canAssignBlocks): ?>
<form method="post" class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom" id="structureBlockAssignment">
    <?= csrf_field() ?><input type="hidden" name="action" value="assign_structure_block">
    <h2 class="uk-h3">Baustein in die Struktur einfügen</h2>
    <p class="uk-text-meta">Die Zuordnung gilt für künftig eingefügte Bausteine. Bereits vorhandene Angebotsbausteine bleiben unverändert.</p>
    <?php if (!$blockAssignmentReady): ?><div class="uk-alert-warning" role="status">Für die Bausteinzuordnung ist Datenbankupdate 457 erforderlich.</div><?php endif; ?>
    <?php if (!$structureBlocks): ?><p role="status">Keine Bausteine vorhanden.</p><?php endif; ?>
    <fieldset class="uk-fieldset"<?= (!$blockAssignmentReady || !$structureBlocks) ? ' disabled' : '' ?>>
        <div class="wc-form-grid">
            <div class="wc-field">
                <label class="uk-form-label" for="structureBlock">Baustein</label>
                <select class="uk-select" id="structureBlock" name="structure_block" required>
                    <option value="">— Baustein wählen</option>
                    <?php foreach ($structureBlocks as $structureBlock): $optionValue = (int)$structureBlock['id'].':'.$structureBlock['insert_revision']; ?>
                    <option value="<?= e($optionValue) ?>"<?= selected((string)($_POST['structure_block'] ?? ''), $optionValue) ?>><?= e((string)$structureBlock['name'].' · '.$structureBlock['code'].(empty($structureBlock['is_active']) ? ' (inaktiv)' : '')) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="wc-field">
                <label class="uk-form-label" for="structureInsertArea">Strukturbereich</label>
                <select class="uk-select" id="structureInsertArea" name="insert_area">
                    <option value="">— Bisherige Bausteinzuordnung verwenden</option>
                    <?php foreach ($ordered as $areaRule): if (empty($areaRule['is_active'])) { continue; } ?>
                    <option value="<?= e((string)$areaRule['area_key']) ?>"<?= selected((string)($_POST['insert_area'] ?? ''), (string)$areaRule['area_key']) ?>><?= e((string)$areaRule['sort_order'].' · '.$areaRule['label'].' ('.$areaRule['area_key'].')') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <button class="uk-button w-primary uk-margin-top" type="submit">Zuordnung speichern</button>
    </fieldset>
</form>
<?php endif; ?>
<form id="structureMove" method="post" hidden><?= csrf_field() ?><input name="move_rule" id="structureMoveValue"></form>
<form method="post" class="uk-card uk-card-default uk-card-body w-card"><?= csrf_field() ?><div class="uk-alert-primary" uk-alert><strong>Automatische Strukturnummern:</strong> Diese Struktur ist die Basis für Vorlagen und Angebote. Hauptbausteine erhalten 10er-Schritte. Die Unterbausteine leiten ihren Nummernblock vom Hauptbaustein ab: <code>20 → 210, 220, 230</code> bzw. <code>50 → 510, 520, 530</code>. Neue Bereiche werden anhand von Parent und Position automatisch valide einsortiert.</div><div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small"><thead><tr><th>Bereich</th><th>Bezeichnung</th><th>Parent</th><th>Strukturnummer</th><th>Verschieben</th><th>Nummer anzeigen</th><th>Überbaustein</th><th>aktiv</th></tr></thead><tbody>
<?php foreach($ordered as $index=>$rule): $area=(string)$rule['area_key']; ?><tr><td><?= ($rule['parent_key']??'')!==''?'↳ ':'' ?><code><?= e($area) ?></code><input type="hidden" name="rule_id[<?= $index ?>]" value="<?= (int)$rule['id'] ?>"></td><td><input class="uk-input uk-form-small" name="label[<?= $index ?>]" value="<?= e((string)$rule['label']) ?>"></td><td><select class="uk-select uk-form-small" name="parent_key[<?= $index ?>]"><option value="">— Hauptgruppe</option><?php foreach($parentOptions as $parent): if($parent['area_key']===$area)continue; ?><option value="<?= e((string)$parent['area_key']) ?>"<?= selected((string)($rule['parent_key']??''),(string)$parent['area_key']) ?>><?= e((string)$parent['label']) ?></option><?php endforeach; ?></select></td><td><input class="uk-input" type="number" name="sort_order[<?= $index ?>]" value="<?= (int)$rule['sort_order'] ?>" readonly title="Wird automatisch aus der Hierarchie berechnet"></td><td><button type="button" onclick="moveRule('<?= (int)$rule['id'] ?>:up')">↑</button><button type="button" onclick="moveRule('<?= (int)$rule['id'] ?>:down')">↓</button></td><?php foreach(['numbering_enabled','is_superblock','is_active'] as $field): ?><td><input class="uk-checkbox" type="checkbox" name="<?= $field ?>[<?= $index ?>]"<?= checked((int)$rule[$field]===1) ?>></td><?php endforeach; ?></tr>
<?php if (!empty($blocksByArea[$area])): $areaBlocks = $blocksByArea[$area]; ?>
<tr><td colspan="8"><span class="uk-text-meta">Bausteine bei künftiger Einfügung</span><?php require __DIR__.'/offer-structure-blocks.php'; ?></td></tr>
<?php unset($blocksByArea[$area]); endif; ?>
<?php endforeach; ?></tbody></table></div>
<?php if ($blocksByArea): ?><h3>Ohne passenden Strukturbereich</h3><?php foreach ($blocksByArea as $areaBlocks) { require __DIR__.'/offer-structure-blocks.php'; } ?><?php endif; ?>
<hr><h3>Neuen Strukturbereich ergänzen</h3><div class="uk-grid-small" uk-grid><div class="uk-width-1-4"><input class="uk-input" name="new_area_key" placeholder="Key"></div><div class="uk-width-1-4"><input class="uk-input" name="new_label" placeholder="Bezeichnung"></div><div class="uk-width-1-4"><select class="uk-select" name="new_parent_key"><option value="">— Hauptbereich</option><?php foreach($parentOptions as $parent): ?><option value="<?= e((string)$parent['area_key']) ?>"><?= e((string)$parent['label']) ?></option><?php endforeach; ?></select></div><div class="uk-width-1-4"><input class="uk-input" type="number" name="new_sort_order" value="500"></div></div><button class="uk-button w-primary uk-margin-top">Speichern</button><button class="uk-button uk-button-default uk-margin-top" name="action" value="reset_defaults" onclick="return confirm('Standardstruktur wiederherstellen?');">Standard wiederherstellen</button></form>
<script>function moveRule(value){document.querySelector('#structureMoveValue').value=value;document.querySelector('#structureMove').submit();}</script>
<?php page_end(); ?>
