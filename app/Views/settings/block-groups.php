<?php declare(strict_types=1);
    page_start('Kategorien', 'Fachliche Gruppierung für Filter, Auswahl, Pflichtprüfung und Auswertung. Ohne Einfluss auf Hierarchie und Nummerierung.'); alert_saved();
    if (($_GET['merged'] ?? '') === '1') { echo '<div class="uk-alert-primary" uk-alert>Die bisherigen Bausteinarten werden jetzt als fachliche Kategorien geführt.</div>'; }
    echo '<div class="w-actionbar"><div><h2 class="w-card-title">Kategorien</h2><p class="w-card-subtitle">Kategorien dienen der fachlichen Gruppierung, Filterung und Auswertung. Die Angebotsstruktur wird ausschließlich unter <a href="/system/settings/offer-structure">Angebotsstruktur</a> definiert.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/offers/blocks"><span uk-icon="arrow-left"></span> Zurück zu Bausteinen</a></div></div>';

    $form = $editGroup ?: ['id'=>0,'code'=>'','name'=>'','description'=>'','default_number_prefix'=>'','icon'=>'','color'=>'','is_required_offer'=>0,'is_required_pdf'=>0,'is_validation_relevant'=>1,'sort_order'=>100,'is_active'=>1];
    echo '<form method="post" class="w-form-panel uk-margin-bottom">'.csrf_field().'<input type="hidden" name="action" value="save_group"><input type="hidden" name="id" value="'.(int)$form['id'].'">';
    echo '<div class="w-form-section"><h3 class="w-section-title">'.($editGroup ? 'Kategorie bearbeiten' : 'Neue Kategorie anlegen').'</h3><div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-4@m"><label>Name</label><input class="uk-input" name="name" value="'.e($form['name']).'" placeholder="z.B. Mehrkosten"></div>';
    echo '<div class="uk-width-1-4@m"><label>Code</label><input class="uk-input" name="code" value="'.e($form['code']).'" placeholder="z.B. additional_costs"><div class="w-small w-muted">Wird in Bausteinen und Angeboten gespeichert. Bei Änderung werden bestehende Zuordnungen mitgezogen.</div></div>';
    echo '<input type="hidden" name="default_number_prefix" value="'.e($form['default_number_prefix']).'">';
    if ($groupHasIcon) { echo '<div class="uk-width-1-6@m"><label>Icon</label><input class="uk-input" name="icon" value="'.e($form['icon'] ?? '').'" placeholder="z.B. folder"></div>'; }
    if ($groupHasColor) { echo '<div class="uk-width-1-6@m"><label>Farbe</label><input class="uk-input" name="color" value="'.e($form['color'] ?? '').'" placeholder="#82BC21"></div>'; }
    echo '<div class="uk-width-1-6@m"><label>Sortierung</label><input class="uk-input" type="number" name="sort_order" value="'.e((string)$form['sort_order']).'"></div>';
    echo '<div class="uk-width-1-6@m"><label>Status</label><div class="uk-margin-small-top"><label><input class="uk-checkbox" type="checkbox" name="is_active"'.checked((bool)$form['is_active']).'> aktiv</label></div></div>';
    echo '<div class="uk-width-1-1"><label>Beschreibung</label><textarea class="uk-textarea" rows="3" name="description" data-editorjs="off" placeholder="Kurzbeschreibung für Admin und Auswahl">'.e($form['description']).'</textarea></div>';
    echo '<div class="uk-width-1-1"><div class="uk-grid-small uk-child-width-auto" uk-grid>';
    if ($groupHasRequiredOffer) { echo '<label><input class="uk-checkbox" type="checkbox" name="is_required_offer"'.checked(!empty($form['is_required_offer'])).'> Pflicht im Angebot</label>'; }
    if ($groupHasRequiredPdf) { echo '<label><input class="uk-checkbox" type="checkbox" name="is_required_pdf"'.checked(!empty($form['is_required_pdf'])).'> Pflicht im PDF</label>'; }
    if ($groupHasValidation) { echo '<label><input class="uk-checkbox" type="checkbox" name="is_validation_relevant"'.checked((bool)($form['is_validation_relevant'] ?? 1)).'> prüfrelevant</label>'; }
    echo '</div><div class="w-small w-muted">Diese Flags steuern die fachliche Angebotsprüfung. Sie verändern weder Struktur noch Nummerierung eines Bausteins.</div></div>';
    echo '</div></div><div class="uk-margin-top"><button class="uk-button w-primary"><span uk-icon="check"></span> Speichern</button>'.($editGroup ? ' <a class="uk-button uk-button-default" href="/system/settings/block-groups">Neu anlegen</a>' : '').'</div></form>';

    echo '<div class="uk-card uk-card-default w-card w-table-card"><div class="uk-card-header"><h3 class="w-card-title uk-margin-remove">Administrierte Kategorien</h3><div class="w-card-subtitle">Nicht verwendete Kategorien können gelöscht werden. Bereits verwendete Kategorien werden beim Löschen nur deaktiviert.</div></div><table class="uk-table uk-table-divider uk-table-hover uk-table-middle"><thead><tr><th>Sort.</th><th>Name</th><th>Code</th><th>Status</th><th>Verwendung</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
    foreach ($groups as $g) {
        $used = (int)($g['block_count'] ?? 0) + (int)($g['instance_count'] ?? 0);
        echo '<tr><td>'.(int)$g['sort_order'].'</td><td><strong>'.e($g['name']).'</strong><div class="w-small w-muted">'.e($g['description']).'</div></td><td><code>'.e($g['code']).'</code></td><td>'.(!empty($g['is_active']) ? '<span class="uk-label w-badge-active">aktiv</span>' : '<span class="uk-label w-badge-disabled">inaktiv</span>').'</td><td>'.(int)($g['block_count'] ?? 0).' Vorlagen<br><span class="w-small w-muted">'.(int)($g['instance_count'] ?? 0).' Angebotsbausteine</span></td><td class="uk-text-right"><div class="w-table-actions"><a class="uk-button uk-button-default uk-button-small" href="/system/settings/block-groups?edit='.(int)$g['id'].'"><span uk-icon="pencil"></span> Bearbeiten</a><form method="post" style="display:inline" onsubmit="return confirm(&quot;Kategorie löschen? Verwendete Kategorien werden aus Sicherheitsgründen nur deaktiviert.&quot;);">'.csrf_field().'<input type="hidden" name="action" value="delete_group"><input type="hidden" name="id" value="'.(int)$g['id'].'"><button class="uk-button uk-button-default uk-button-small" type="submit"><span uk-icon="trash"></span></button></form></div></td></tr>';
    }
    if (!$groups) { echo '<tr><td colspan="6"><div class="w-empty">Noch keine Kategorien vorhanden.</div></td></tr>'; }
    echo '</tbody></table></div>';
    page_end();

