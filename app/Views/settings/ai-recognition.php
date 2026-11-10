<?php declare(strict_types=1);
$prefix = 'recognitions['.$id.']';
$activeName = '';
foreach ($versions as $snapshot) { if ($snapshot['id'] === $activeVersion) { $activeName = $snapshot['name']; } }
$showDraft = ($_GET['recognition'] ?? '') === $id && ($_GET['instruction_action'] ?? '') === 'create';
?>
<section class="wc-card uk-margin" data-ai-recognition="<?= e($id) ?>" id="ai-recognition-<?= e($id) ?>" aria-labelledby="ai-heading-<?= e($id) ?>">
    <div class="wc-card__header ai-settings__heading">
        <div><h2 class="wc-card__title" id="ai-heading-<?= e($id) ?>"><?= e($definition['title']) ?></h2>
            <p class="w-small uk-margin-remove">Aktiv: <strong><?= $activeVersion ? 'Version '.(int)$activeVersion : 'Standardanweisung' ?></strong><?= $activeName && !in_array($activeName, ['Version '.$activeVersion, 'Gespeicherte Änderung', 'Bisheriger Stand'], true) ? ' · '.e($activeName) : '' ?></p>
        </div>
        <label><input class="uk-checkbox" type="checkbox" name="<?= e($prefix) ?>[enabled]" value="1"<?= $profile['enabled'] ? ' checked' : '' ?>> <?= e($definition['title']) ?> aktivieren</label>
    </div>
    <div class="wc-card__body">
        <p class="w-small w-muted uk-margin-small-bottom"><?= e($definition['description']) ?></p>
        <label class="uk-form-label" for="ai-instructions-<?= e($id) ?>">Anweisung</label>
        <textarea class="uk-textarea ai-settings__editor" id="ai-instructions-<?= e($id) ?>" aria-label="Anweisung – <?= e($definition['title']) ?>" rows="14" name="<?= e($prefix) ?>[instructions]" maxlength="20000" data-ai-editable-instructions data-editorjs="off" data-plain-text="1" aria-describedby="ai-editor-status-<?= e($id) ?>"><?= e($editableInstructions) ?></textarea>
        <p class="w-small w-muted" id="ai-editor-status-<?= e($id) ?>" data-ai-editor-status role="status">Hier bearbeiten und unten speichern. Änderungen werden direkt aktiv; bisherige Versionen bleiben erhalten.</p>

        <?php if (!empty($definition['text_fields'])): ?>
        <details class="wc-accordion uk-margin" data-ai-service-definitions>
            <summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="file-edit" aria-hidden="true"></span><span class="wc-accordion__title"><?= e($definition['text_fields_title'] ?? 'Leistungsdefinitionen und Rückfragen') ?></span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>
            <div class="wc-accordion__body">
                <p><?= e($definition['text_fields_intro'] ?? 'Hier die betrieblichen Begriffe, Anforderungen und Rückfrageregeln je Leistungsart festlegen. Die Regeln werden bei jeder Mailanalyse berücksichtigt und gemeinsam mit der Anweisung versioniert. Fahrzeugkapazitäten sind keine tatsächlichen Ladungsgewichte. Die vollständige Angebotsvorlage wird anschließend auf der Prüfseite gewählt.') ?></p>
                <?php foreach ($definition['text_fields'] as $field=>$metadata): ?>
                <div class="uk-margin"><label class="uk-form-label" for="ai-<?= e($field) ?>"><?= e($metadata['label']) ?></label>
                <textarea class="uk-textarea" id="ai-<?= e($field) ?>" name="<?= e($prefix) ?>[<?= e($field) ?>]" rows="<?= (int)($metadata['rows'] ?? 5) ?>" maxlength="6000" data-ai-definition data-ai-definition-default="<?= e($metadata['default']) ?>" data-editorjs="off" data-plain-text="1"><?= e($profile[$field] ?? $metadata['default']) ?></textarea></div>
                <?php endforeach ?>
            </div>
        </details>
        <?php endif ?>

        <?php if ($id === 'european_holidays'): ?><?= (new \App\Views\ViewRenderer())->render('settings/ai-holiday-sources', ['profile'=>$profile, 'sourceErrors'=>$sourceErrors ?? []]) ?><?php endif; ?>

        <details class="wc-accordion uk-margin" data-ai-version-history<?= $showDraft || $versionName !== '' ? ' open' : '' ?>>
            <summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="history" aria-hidden="true"></span><span class="wc-accordion__title">Versionen<?= $versions ? ' ('.count($versions).')' : '' ?></span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>
            <div class="wc-accordion__body">
                <?php if ($versions): ?>
                    <?php
                    $selectedVersion = (($_GET['recognition'] ?? '') === $id && is_scalar($_GET['version'] ?? null)) ? (int)$_GET['version'] : (int)$activeVersion;
                    $selectedSnapshot = null;
                    foreach ($versions as $snapshot) { if ($snapshot['id'] === $selectedVersion) { $selectedSnapshot = $snapshot; } }
                    $selectedSnapshot ??= $versions[count($versions)-1];
                    ?>
                    <label class="uk-form-label" for="ai-version-<?= e($id) ?>">Gespeicherte Version</label>
                    <select class="uk-select" id="ai-version-<?= e($id) ?>" name="selected_versions[<?= e($id) ?>]" data-ai-version-select>
                        <?php foreach (array_reverse($versions) as $snapshot): ?>
                            <?php $optionSummary = []; foreach ($definition['options'] as $option=>$metadata) { if (!empty($metadata['versioned'])) { $optionSummary[] = $metadata['label'].': '.(!empty($snapshot['rules'][$option]) ? 'Ja' : 'Nein'); } } ?>
                            <option value="<?= (int)$snapshot['id'] ?>" data-instructions="<?= e($snapshot['instructions']) ?>" data-editable-instructions="<?= e($snapshot['editable_instructions'] ?? $definition['service']::editableInstructions(array_replace($profile, ['instructions'=>''], $snapshot['rules']))) ?>" data-rules="<?= e(json_encode($snapshot['rules'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>" data-options="<?= e(implode(' · ', $optionSummary)) ?>"<?= $snapshot['id'] === $selectedSnapshot['id'] ? ' selected' : '' ?>><?= e('Version '.$snapshot['id'].(!in_array($snapshot['name'], ['Version '.$snapshot['id'], 'Gespeicherte Änderung'], true) ? ' · '.$snapshot['name'] : '').' · '.date('d.m.Y H:i', strtotime($snapshot['created_at'])).($snapshot['id'] === $activeVersion ? ' · aktiv' : '')) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <textarea class="uk-textarea uk-margin-small-top" rows="7" readonly data-ai-version-preview aria-label="Gespeicherte KI-Anweisung – <?= e($definition['title']) ?>" data-editorjs="off" data-plain-text="1"><?= e($selectedSnapshot['instructions']) ?></textarea>
                    <p class="w-small w-muted" data-ai-version-options></p>
                    <div class="ai-settings__actions">
                        <button class="uk-button uk-button-default" type="button" data-ai-version-edit>Als Vorlage bearbeiten</button>
                        <button class="uk-button uk-button-default" type="submit" name="instruction_action" value="activate:<?= e($id) ?>" formnovalidate>Diese Version aktivieren</button>
                    </div>
                    <p class="w-small w-muted">Aktivieren übernimmt diese Fassung sofort. „Als Vorlage bearbeiten“ lädt sie oben zum Ändern.</p>
                    <hr>
                <?php else: ?><p class="w-small">Noch keine Version gespeichert.</p><?php endif; ?>
                <label class="uk-form-label" for="ai-version-name-<?= e($id) ?>">Neue Version vorbereiten</label>
                <div class="ai-settings__actions">
                    <input class="uk-input" id="ai-version-name-<?= e($id) ?>" name="version_names[<?= e($id) ?>]" maxlength="120" value="<?= e($versionName) ?>" placeholder="Name (optional)">
                    <button class="uk-button uk-button-default" type="submit" name="instruction_action" value="create:<?= e($id) ?>" formnovalidate>Als Entwurf speichern</button>
                </div>
                <p class="w-small w-muted">Speichert den oben bearbeiteten Text als neue Version. Die aktive Anweisung bleibt erhalten.</p>
            </div>
        </details>

        <details class="wc-accordion uk-margin" data-ai-options>
            <summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="settings" aria-hidden="true"></span><span class="wc-accordion__title">Weitere Einstellungen<?= trim($profile['additional_instructions']) !== '' ? ' · Zusatzregeln vorhanden' : '' ?></span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>
            <div class="wc-accordion__body">
                <label class="uk-form-label" for="ai-rules-<?= e($id) ?>">Zusätzliche Regeln und Beispiele für <?= e($definition['title']) ?></label>
                <textarea class="uk-textarea" id="ai-rules-<?= e($id) ?>" name="<?= e($prefix) ?>[additional_instructions]" rows="4" maxlength="6000" data-editorjs="off" data-plain-text="1" placeholder="<?= e($definition['example']) ?>"><?= e($profile['additional_instructions']) ?></textarea>
                <p class="w-small w-muted">Werden zusätzlich zur Anweisung berücksichtigt und mit ihr versioniert.</p>
                <?php foreach ($definition['options'] as $option=>$metadata): ?>
                    <div class="uk-margin"><label><input class="uk-checkbox" type="checkbox" name="<?= e($prefix) ?>[<?= e($option) ?>]" value="1"<?= $profile[$option] ? ' checked' : '' ?>> <?= e($metadata['label']) ?></label></div>
                <?php endforeach; ?>
                <p class="w-small w-muted"><?= e($definition['context']) ?></p>
                <label class="uk-form-label" for="ai-model-<?= e($id) ?>">Modell für <?= e($definition['title']) ?></label>
                <input class="uk-input" id="ai-model-<?= e($id) ?>" name="<?= e($prefix) ?>[model]" value="<?= e($profile['model']) ?>" maxlength="150" required>
                <p class="w-small w-muted">Ein leeres Anweisungsfeld verwendet die Standardanweisung. Technische Prüfungen bleiben immer wirksam.</p>
            </div>
        </details>
    </div>
</section>
