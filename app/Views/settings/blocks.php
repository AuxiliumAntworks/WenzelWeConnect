<?php declare(strict_types=1);
    page_back_action('/system/settings/offers', 'Zurück zu den Einstellungen');
    page_start('Angebotsbausteine','Zentrale Bausteine für Deckblatt, Einleitung, Frachtkosten, Zuschläge und Bedingungen.'); alert_saved();
    if (($_GET['error'] ?? '') === 'duplicate_code') {
        echo '<div class="uk-alert-danger" uk-alert><strong>Code bereits vorhanden.</strong><br>Der Baustein-Code muss eindeutig sein. Bitte einen anderen Code verwenden.</div>';
    }
    if (($_GET['error'] ?? '') === 'swap_fees') {
        echo '<div class="uk-alert-danger" uk-alert><strong>Tauschgebühren nicht gespeichert.</strong><br>Jede Zeile braucht ein Lademittel und einen Preis mit höchstens drei Nachkommastellen.</div>';
    }
    if (isset($_GET['align_applied'])) {
        echo '<div class="uk-alert-success" uk-alert>Textausrichtung wurde zusätzlich auf '.(int)$_GET['align_applied'].' bestehende Angebotsbausteine angewendet.</div>';
    }
    if (isset($_GET['status_applied'])) {
        echo '<div class="uk-alert-success" uk-alert>Bearbeitungsstatus wurde zusätzlich auf '.(int)$_GET['status_applied'].' bestehende Angebotsbausteine angewendet.</div>';
    }
    if (isset($_GET['deleted'])) {
        echo '<div class="uk-alert-success" uk-alert>Baustein wurde gelöscht/deaktiviert. Bestehende Angebote bleiben unverändert. Verwendete Angebotsbausteine: '.(int)($_GET['used'] ?? 0).'.</div>';
    }
    if (isset($_GET['restored'])) {
        echo '<div class="uk-alert-success" uk-alert>Baustein wurde wiederhergestellt.</div>';
    }
    echo '<style>
    .w-block-hero{background:linear-gradient(135deg,#111429 0%,#1b2142 58%,#82BC21 180%);color:#fff;border-radius:22px;padding:24px;box-shadow:0 18px 40px rgba(17,20,41,.16);overflow:hidden;position:relative}.w-block-hero:after{content:"";position:absolute;right:-70px;top:-70px;width:190px;height:190px;border-radius:50%;background:rgba(130,188,33,.18)}.w-block-hero .w-card-title,.w-block-hero .w-card-subtitle{color:#fff}.w-block-hero .w-actionbar{gap:18px}.w-block-hero .w-actions{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end}.w-block-metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-top:18px}.w-block-metric{background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.18);border-radius:16px;padding:12px}.w-block-metric strong{display:block;font-size:24px;line-height:1}.w-filter-panel{border:1px solid rgba(17,20,41,.08);border-radius:20px;background:#fff;padding:18px;box-shadow:0 10px 30px rgba(17,20,41,.06)}.w-block-code{font-size:11px;background:#f3f4f6;border-radius:999px;padding:3px 8px;display:inline-block;word-break:break-word}.w-block-title{font-weight:800;font-size:15px;line-height:1.25}.w-block-title a{color:#111429;text-decoration:none}.w-block-title a:hover{color:#5d8e14;text-decoration:none}.w-status-dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:6px;background:#82BC21}.w-status-dot.off{background:#a8a8a8}.w-block-chip{display:inline-flex;align-items:center;gap:5px;border-radius:999px;padding:3px 8px;background:#f3f4f6;font-size:12px;white-space:nowrap}.w-block-chip.green{background:#edf7e2;color:#335d10}.w-block-chip.dark{background:#111429;color:#fff}.w-block-library-header{display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:12px}.w-block-category-strip{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0 16px}.w-block-category-pill{display:inline-flex;align-items:center;gap:7px;border:1px solid rgba(17,20,41,.09);background:#fff;border-radius:999px;padding:6px 11px;color:#111429;text-decoration:none;font-size:13px}.w-block-category-pill:hover,.w-block-category-pill.is-active{border-color:#82BC21;background:#edf7e2;color:#335d10;text-decoration:none}.w-block-category-pill .uk-badge{min-width:24px;background:#111429}.w-block-row-description{color:#6b7280;font-size:12px;line-height:1.4;margin-top:5px;max-width:100%;overflow-wrap:anywhere}.w-block-stack{display:flex;flex-wrap:wrap;gap:5px}.w-block-nowrap{white-space:nowrap}.w-block-secondary{font-size:12px;color:#6b7280;overflow-wrap:anywhere}.w-block-list{display:grid;gap:10px}.w-block-list-item{display:grid;grid-template-columns:minmax(220px,1.5fr) minmax(180px,1fr) minmax(160px,.8fr) auto;gap:14px;align-items:center;background:#fff;border:1px solid rgba(17,20,41,.08);border-radius:18px;padding:14px 16px;box-shadow:0 8px 22px rgba(17,20,41,.045)}.w-block-list-item:hover{border-color:rgba(130,188,33,.45);box-shadow:0 12px 30px rgba(17,20,41,.075)}.w-block-main{min-width:0}.w-block-meta{display:flex;flex-direction:column;gap:6px;min-width:0}.w-block-meta-line{display:flex;flex-wrap:wrap;align-items:center;gap:6px}.w-block-actions{display:flex;gap:6px;justify-content:flex-end;align-items:center;flex-wrap:wrap}.w-block-actions form{margin:0}.w-block-sort{font-size:11px;color:#6b7280}.w-block-list-head{display:grid;grid-template-columns:minmax(220px,1.5fr) minmax(180px,1fr) minmax(160px,.8fr) auto;gap:14px;padding:0 16px 6px;color:#6b7280;font-size:11px;text-transform:uppercase;letter-spacing:.045em}.w-block-empty{background:#fff;border:1px dashed rgba(17,20,41,.18);border-radius:18px;padding:22px;text-align:center;color:#6b7280}.w-block-mobile-primary{display:none}@media(max-width:1100px){.w-block-list-head{display:none}.w-block-list-item{grid-template-columns:1fr}.w-block-actions{justify-content:flex-start}.w-block-meta{gap:8px}}@media(max-width:960px){.w-block-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.w-block-hero .w-actions{justify-content:flex-start}.w-block-mobile-primary{display:inline-flex}}@media(max-width:640px){.w-block-metrics{grid-template-columns:1fr}.w-block-hero{padding:18px}.w-block-category-strip{flex-wrap:nowrap;overflow-x:auto;padding-bottom:4px}.w-block-category-pill{flex:0 0 auto}.w-block-list-item{padding:13px}.w-block-actions .uk-button-small{padding:0 9px}}
    </style>';
    echo '<div class="w-block-hero uk-margin-bottom"><div class="w-actionbar uk-margin-remove"><div><h2 class="w-card-title">Baustein-Bibliothek</h2><p class="w-card-subtitle">Standard-Werte, Strukturzuordnung und PDF-Verhalten zentral steuern. Die Reihenfolge in Angeboten wird automatisch aus der Angebotsstruktur berechnet.</p></div><div class="w-actions"><span class="uk-label w-badge-active">Automatische Struktur aktiv</span><a class="uk-button uk-button-default" href="/system/settings/block-groups"><span uk-icon="settings"></span> Kategorien</a><a class="uk-button uk-button-default" href="/system/settings/block-templates"><span uk-icon="copy"></span> Vorlagen</a><a class="uk-button uk-button-default" href="/system/offers/price-adjustments">Preiswartung</a><a class="uk-button uk-button-default" href="/system/settings/sectors"><span uk-icon="thumbnails"></span> Sparten</a><a class="uk-button uk-button-default" href="/system/settings/contacts">Ansprechpartner</a></div></div><div class="w-block-metrics"><div class="w-block-metric"><strong>'.(int)$totalBlocks.'</strong><span>Bausteine gesamt</span></div><div class="w-block-metric"><strong>'.(int)$activeBlocks.'</strong><span>aktiv</span></div><div class="w-block-metric"><strong>'.(int)$requiredBlocks.'</strong><span>Pflichtbausteine</span></div><div class="w-block-metric"><strong>'.(int)$standardBlocks.'</strong><span>mit Standardwerten</span></div></div></div>';
    echo '<form method="get" class="w-filter-panel uk-margin-bottom"><div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-1-4@m"><label>Suche</label><input class="uk-input" name="q" value="'.e($filterQ).'" placeholder="Name, Code, Beschreibung ..."></div><div class="uk-width-1-5@m"><label>Kategorie</label><select class="uk-select" name="group_code"><option value="">Alle Arten</option>';
    foreach($groups as $g) echo '<option value="'.e($g['code']).'"'.selected($filterGroup,$g['code']).'>'.e($g['name']).'</option>';
    echo '</select></div><div class="uk-width-1-6@m"><label>Sparte</label><select class="uk-select" name="sector_code"><option value="">Alle Sparten</option>';
    foreach($sectors as $sector) echo '<option value="'.e($sector['code']).'"'.selected($filterSector,(string)$sector['code']).'>'.e($sector['name']).'</option>';
    echo '</select></div><div class="uk-width-1-6@m"><label>Status</label><select class="uk-select" name="status"><option value="">Alle</option><option value="active"'.selected($filterStatus,'active').'>Aktiv</option><option value="inactive"'.selected($filterStatus,'inactive').'>Inaktiv</option>'.($blocksSupportDeletion && current_user_is_admin()?'<option value="deleted"'.selected($filterStatus,'deleted').'>Gelöscht</option>':'').'<option value="required"'.selected($filterStatus,'required').'>Pflicht</option><option value="repeatable"'.selected($filterStatus,'repeatable').'>Wiederholbar</option></select></div><div class="uk-width-1-6@m"><label>Standard</label><select class="uk-select" name="standard"><option value="">Alle</option><option value="with"'.selected($filterStandard,'with').'>mit Standard</option><option value="without"'.selected($filterStandard,'without').'>ohne Standard</option></select></div><div class="uk-width-auto@m"><button class="uk-button w-primary"><span uk-icon="search"></span> Filtern</button></div><div class="uk-width-auto@m"><a class="uk-button uk-button-default" href="/system/offers/blocks"><span uk-icon="refresh"></span> Zurücksetzen</a></div></div><div class="w-small w-muted uk-margin-small-top">Angezeigt: '.count($blocks).' von '.$totalBlocks.' Bausteinen. Die Reihenfolge folgt Hauptnummer, Nummerierung und Sortierung.</div></form>';
    echo '<form method="post" class="w-form-panel uk-margin-bottom">'.csrf_field().'<input type="hidden" name="action" value="create_block"><div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-1-4@m"><label>Neuer Baustein</label><input class="uk-input" name="new_block_name" placeholder="Name des Bausteins"></div><div class="uk-width-1-4@m"><label>Kategorie</label><select class="uk-select" name="new_block_group_code">';
    foreach($groups as $g) echo '<option value="'.e($g['code']).'">'.e($g['name']).'</option>';
    echo '</select></div><div class="uk-width-1-3@m"><label>Sparten</label><div class="uk-grid-small uk-child-width-1-2@s" uk-grid>';
    foreach($sectors as $sector) echo '<label><input class="uk-checkbox" type="checkbox" name="new_block_sector_codes[]" value="'.e($sector['code']).'"'.checked((string)$sector['code']==='general').'> '.e($sector['name']).'</label>';
    echo '</div></div><div class="uk-width-1-6@m"><label>Typ</label><select class="uk-select" name="new_block_kind"><option value="free_text">Freitext</option><option value="acceptance_signature">Unterschriftenblock</option><option value="scale">Staffel</option><option value="table">Tabelle</option><option value="destination">Destinationen</option><option value="service_options">Laufzeiten / Leistungen</option><option value="interleaf">Zwischenblatt</option></select></div><div class="uk-width-1-4@m"><button class="uk-button w-primary"><span uk-icon="plus"></span> Baustein anlegen</button></div></div><div class="w-small w-muted uk-margin-small-top">Neue Bausteine sind wiederholbar und können mehreren Sparten gleichzeitig zugeordnet werden.</div></form>';

    if ($editBlock) {
        $pdfTemplatePanel ??= [];
        if ($pdfTemplatePanel) require __DIR__.'/block-pdf-tabs-start.php';
        $defaults = \App\Services\OfferBlockDataService::defaultData($editBlock);
        if (\App\Services\OfferServiceGroupPolicy::ready(\App\Core\Database::pdo()) && !\App\Services\OfferServiceGroupPolicy::isGeneral($editBlock) && $editBlock['code']!=='logistics.services') echo '<p><a class="uk-button uk-button-default" href="/system/settings/block-service-group?id='.(int)$editBlock['id'].'">Leistungszuordnung und Bedingungen</a></p>';
        if (current_user_is_admin()) {
            $currentEditorKind = \App\Services\OfferBlockEditorRegistry::kind($editBlock);
            $lockedKindNote = '';
            if (in_array((string)($editBlock['code'] ?? ''), ['surcharge.svs','surcharge.fuel'], true) || \App\Services\OfferBlockEditorRegistry::isFuelSurcharge($editBlock)) {
                $lockedKindNote = ' <strong>Hinweis:</strong> Dieser Baustein wird fachlich als Staffel erkannt.';
            }
            echo '<form method="post" action="/system/settings/blocks" class="w-form-panel uk-margin-bottom">'.csrf_field().'<input type="hidden" name="action" value="change_block_editor_kind"><input type="hidden" name="id" value="'.(int)$editBlock['id'].'">';
            echo '<div class="uk-alert-primary uk-margin-remove" uk-alert><div class="uk-grid-small uk-flex-middle" uk-grid><div class="uk-width-expand@m"><strong>Datentyp des Bausteins</strong><div class="w-small">Aktuell: <code>'.e(\App\Services\OfferBlockEditorRegistry::label($currentEditorKind)).'</code>. Der Wechsel ist eine eigene Admin-Aktion und wird sofort gespeichert.'.$lockedKindNote.'</div></div><div class="uk-width-1-4@m"><select class="uk-select" name="editor_kind">';
            foreach (\App\Services\OfferBlockEditorRegistry::options() as $kindValue => $kindLabel) { echo '<option value="'.e($kindValue).'"'.selected($currentEditorKind, $kindValue).'>'.e($kindLabel).'</option>'; }
            echo '</select></div><div class="uk-width-auto@m"><button class="uk-button uk-button-default" type="submit" onclick="return confirm(&quot;Datentyp dieses Bausteins wirklich ändern? Bestehende Standardwerte bleiben erhalten; fehlende Strukturfelder werden passend ergänzt.&quot;);"><span uk-icon="refresh"></span> Datentyp ändern</button></div></div></div></form>';
        }
        echo '<form method="post" action="/system/settings/blocks" class="w-form-panel uk-margin-bottom">'.csrf_field().'<input type="hidden" name="action" value="save_block"><input type="hidden" name="id" value="'.(int)$editBlock['id'].'">';
        $deleteRestoreButton = '';
        if (true) {
            if (\App\Services\OfferModuleReadinessService::isBlockDeleted($editBlock)) {
                $deleteRestoreButton = '<button class="uk-button uk-button-default" type="submit" name="action" value="restore_block" formnovalidate onclick="return confirm(&quot;Baustein wiederherstellen? Er ist danach wieder in der Bausteinbibliothek auswählbar.&quot;);"><span uk-icon="refresh"></span> Wiederherstellen</button>';
            } else {
                $deleteRestoreButton = '<button class="uk-button uk-button-danger" type="submit" name="action" value="soft_delete_block" formnovalidate onclick="return confirm(&quot;Baustein wirklich löschen/deaktivieren? Bestehende Angebote behalten ihre eingefügten Bausteine und PDF-Struktur. Der Baustein ist danach nicht mehr neu auswählbar.&quot;);"><span uk-icon="trash"></span> Baustein löschen</button>';
            }
        }
        echo '<div class="w-actionbar"><div><h2 class="w-card-title">Baustein bearbeiten</h2><p class="w-card-subtitle">Stammdaten, Struktur und Standard-Werte bearbeiten: '.e($editBlock['name']).' · '.e($editBlock['code']).(\App\Services\OfferModuleReadinessService::isBlockDeleted($editBlock)?' · gelöscht':'').'</p></div><div class="w-actions"><button class="uk-button w-primary" type="submit" name="action" value="save_block"><span uk-icon="check"></span> Änderungen speichern</button>'.$deleteRestoreButton.'<a class="uk-button uk-button-default" href="/system/offers/blocks/">Schließen</a></div></div>';
        if (\App\Services\OfferModuleReadinessService::isBlockDeleted($editBlock)) { echo '<div class="uk-alert-warning" uk-alert><strong>Dieser Baustein ist gelöscht/deaktiviert.</strong><br>Bestehende Angebote bleiben unverändert. Der Baustein kann nicht mehr neu hinzugefügt werden, bis er wiederhergestellt wird.</div>'; }
        echo '<div class="w-form-section"><h3 class="w-section-title">Baustein bearbeiten</h3><div class="uk-grid-small" uk-grid>';
        echo '<div class="uk-width-1-2@m"><label>Bausteinname</label><input class="uk-input" name="block_name" value="'.e($editBlock['name']).'" placeholder="Name des Bausteins"></div>';
        echo '<div class="uk-width-1-2@m"><label>Code</label><input class="uk-input" name="block_code" value="'.e($editBlock['code']).'" placeholder="z.B. surcharge.svs"><div class="w-small w-muted">Der Code wird technisch zur Erkennung im Angebot und PDF verwendet und muss eindeutig sein.</div></div>';
        echo '<div class="uk-width-1-1"><label>Beschreibung</label><textarea class="uk-textarea" rows="3" name="block_description">'.e($editBlock['description']).'</textarea></div>';
        echo '<div class="uk-width-1-4@m"><label>Technische Klasse</label><div class="uk-input uk-flex uk-flex-middle" style="background:#f5f5f5"><strong>'.e($derivedFachtypLabel).'</strong>&nbsp;<span class="w-small w-muted">('.e($derivedFachtyp).')</span></div><div class="w-small w-muted">Wird aus technischer Editor-Konfiguration und Bausteincode abgeleitet. Die Kategorie dient nur als Legacy-Fallback.</div></div>';
        echo '<div class="uk-width-1-4@m"><label>Kategorie</label>';
        if ($requiredGroupForEdit !== '') {
            echo '<input type="hidden" name="group_code" value="'.e($requiredGroupForEdit).'">';
            echo '<div class="uk-input uk-flex uk-flex-middle" style="background:#f5f5f5"><strong>'.e($requiredGroupName).'</strong></div>';
            echo '<div class="w-small w-muted">Für diesen Systembaustein als fachliche Kategorie festgelegt. Die Strukturwirkung kommt ausschließlich aus der Strukturzuordnung.</div>';
        } else {
            echo '<select class="uk-select" name="group_code" data-block-group-select data-original-group="'.e((string)$editBlock['group_code']).'">';
            foreach($groups as $g) echo '<option value="'.e($g['code']).'"'.selected($editBlock['group_code'],$g['code']).'>'.e($g['name']).'</option>';
            echo '</select><div class="w-small w-muted">Die Kategorie dient der fachlichen Gruppierung, Filterung und Prüfung. Hierarchie, Parent-Zuordnung und Nummerierung werden ausschließlich durch die Strukturzuordnung gesteuert.</div>';
        }
        echo '</div>';

        $structureRulesForEdit = \App\Services\OfferStructureService::rules(true);
        $currentStructureAreaKey = trim((string)($editBlock['structure_area_key'] ?? ''));
        $detectedStructureAreaKey = \App\Services\OfferStructureService::area(array_merge($editBlock, ['structure_area_key'=>'']));
        echo '<div class="uk-width-1-2@m"><label>Strukturzuordnung</label><select class="uk-select" name="structure_area_key">';
        echo '<option value="">Automatisch erkennen (Fallback)</option>';
        $structureLayoutForEdit = new \App\Services\OfferStructureLayout($structureRulesForEdit);
        $isInterleafForEdit = \App\Services\OfferBlockEditorRegistry::isInterleaf($editBlock);
        foreach ($structureRulesForEdit as $areaKey=>$rule) {
            if (empty($rule['is_active'])) { continue; }
            // Nutzerentscheidung 10.11.2026: Zwischenblätter nur in Hauptbereichen.
            if ($isInterleafForEdit && !$structureLayoutForEdit->isInterleafArea((string)$areaKey) && $currentStructureAreaKey !== (string)$areaKey) { continue; }
            $parentLabel = '';
            $parentKey = trim((string)($rule['parent_key'] ?? ''));
            if ($parentKey !== '') { $parentLabel = ' · unter '.(string)($structureRulesForEdit[$parentKey]['label'] ?? $parentKey); }
            $typeLabel = !empty($rule['is_superblock']) ? 'Überbaustein' : ($parentKey !== '' ? 'Subbaustein' : 'Hauptbereich');
            $label = (string)$rule['label'].' · '.$typeLabel.$parentLabel.' ['.$areaKey.']';
            echo '<option value="'.e($areaKey).'"'.selected($currentStructureAreaKey,$areaKey).'>'.e($label).'</option>';
        }
        echo '</select><div class="w-small w-muted">Direkte Verbindung zur Angebotsstruktur. Die Parent-Zuordnung und Nummerierung ergeben sich aus <a href="/system/settings/offer-structure">Angebotsstruktur</a>. Ohne Auswahl greift nur die bisherige automatische Erkennung. Aktuell erkannt: <strong>'.e((string)($structureRulesForEdit[$detectedStructureAreaKey]['label'] ?? $detectedStructureAreaKey)).'</strong>.</div></div>';
        $selectedRuleForEdit = $currentStructureAreaKey !== '' ? ($structureRulesForEdit[$currentStructureAreaKey] ?? null) : null;
        if ($selectedRuleForEdit) {
            $parentKey = trim((string)($selectedRuleForEdit['parent_key'] ?? ''));
            $parentText = $parentKey !== '' ? (string)($structureRulesForEdit[$parentKey]['label'] ?? $parentKey) : 'kein übergeordneter Bereich';
            $structureTypeText = !empty($selectedRuleForEdit['is_superblock']) ? 'Überbaustein' : ($parentKey !== '' ? 'Subbaustein' : 'Hauptbaustein');
            echo '<div class="uk-width-1-2@m"><label>Strukturwirkung</label><div class="uk-input uk-flex uk-flex-middle" style="background:#f5f5f5"><strong>'.e($structureTypeText).'</strong>&nbsp;·&nbsp;'.e($parentText).'</div><div class="w-small w-muted">Änderungen werden auf bestehende Angebote dieses Bausteins angewendet und die Nummerierung wird neu berechnet.</div></div>';
        }
        echo '<div class="uk-width-1-2@m"><label>Sparten</label><div class="uk-grid-small uk-child-width-1-3@s" uk-grid>';
        foreach($sectors as $sector) echo '<label><input class="uk-checkbox" type="checkbox" name="sector_codes[]" value="'.e($sector['code']).'"'.checked(in_array((string)$sector['code'], $editSectorCodes, true)).'> '.e($sector['name']).'</label>';
        echo '</div><div class="w-small w-muted">Basis: einmalig für das Angebot, z. B. Deckblatt, Einleitung und Kontakt. Allgemein: leistungsbezogen und in mehreren Sparten verwendbar. Mehrfachauswahl bleibt möglich; Basis kennzeichnet dabei den angebotsweiten Baustein.</div></div>';
        echo '<div class="uk-width-1-4@m"><label>Standard-Nummer</label><input class="uk-input" name="default_display_number" value="'.e($editBlock['default_display_number']).'" placeholder="z.B. 4.7"></div>';
        echo '<div class="uk-width-1-4@m"><label>Sortierung</label><input class="uk-input" type="number" name="sort_order" value="'.e((string)$editBlock['sort_order']).'"></div>';
        echo '<div class="uk-width-1-4@m"><label>Status</label><div class="uk-margin-small-top"><label><input class="uk-checkbox" type="checkbox" name="is_active"'.checked((bool)$editBlock['is_active']).'> aktiv</label> &nbsp; <label><input class="uk-checkbox" type="checkbox" name="is_required"'.checked((bool)$editBlock['is_required']).'> Pflicht</label> &nbsp; <label><input class="uk-checkbox" type="checkbox" name="is_repeatable"'.checked((bool)$editBlock['is_repeatable']).'> wiederholbar</label></div></div>';
        $defaultEditStatusForEdit = \App\Services\OfferBlockEditStatusService::defaultForBlock($editBlock);
        echo '<div class="uk-width-1-4@m"><label>Status beim Laden ins Angebot</label><select class="uk-select" name="default_edit_status">';
        foreach (\App\Services\OfferBlockEditStatusService::options() as $statusKey=>$statusLabel) { echo '<option value="'.e($statusKey).'"'.selected($defaultEditStatusForEdit,$statusKey).'>'.e($statusLabel).'</option>'; }
        echo '</select><div class="w-small w-muted">Vorgabe für den Bearbeitungsstatus, wenn dieser Baustein in ein Angebot geladen wird. Für fertige Systembausteine z. B. Deckblatt, Kontakt, Logistik-Überbaustein oder Bedingungen auf <strong>fertig</strong> setzen.</div></div>';
        echo '<div class="uk-width-1-2@m"><label class="uk-margin-small-top"><input class="uk-checkbox" type="checkbox" name="apply_default_edit_status_existing" value="1"> Diesen Status auch auf bereits vorhandene Angebotsbausteine dieses Stammdaten-Bausteins anwenden</label><div class="w-small w-muted">Nur bewusst verwenden. Bestehende Angebotsbausteine dieses Typs werden auf den hier gewählten Status gesetzt.</div></div>';
        $defaultPageModeForEdit = \App\Services\OfferBlockPageFlowService::normalizeMode($defaults['page_break_mode'] ?? null);
        if (empty($defaults['page_break_mode'])) {
            $defaultBefore = \App\Services\OfferBlockPageFlowService::boolValue($editBlock, 'default_page_break_before', $defaults);
            $defaultAfter = \App\Services\OfferBlockPageFlowService::boolValue($editBlock, 'default_page_break_after', $defaults);
            $defaultPageModeForEdit = $defaultBefore && $defaultAfter ? 'before_after' : ($defaultBefore ? 'before' : ($defaultAfter ? 'after' : 'none'));
        }
        $defaultKeepTogetherForEdit = array_key_exists('keep_together', $defaults) ? (bool)$defaults['keep_together'] : \App\Services\OfferBlockPageFlowService::defaultKeepTogether($editBlock);
        if (\App\Services\OfferPdfDocumentService::isIntroBlock($editBlock)) {
            $introDefaultLayoutMode = $defaultPageModeForEdit === 'none' ? 'none' : 'before';
            echo '<div class="uk-width-1-2@m"><label>Standarddarstellung Deckblatt / Einleitung</label><select class="uk-select" name="default_page_break_mode">';
            echo '<option value="none"'.selected($introDefaultLayoutMode,'none').'>Gemeinsam auf einer Seite (Standard)</option>';
            echo '<option value="before"'.selected($introDefaultLayoutMode,'before').'>Auf getrennten Seiten</option>';
            echo '</select><div class="w-small w-muted">Wird beim Laden dieses Einleitungsbausteins in ein Angebot übernommen.</div></div>';
        } else {
            echo '<div class="uk-width-1-2@m"><label>Standard-Seitenumbruch im PDF</label><select class="uk-select" name="default_page_break_mode">';
            foreach (\App\Services\OfferBlockPageFlowService::options() as $modeKey=>$modeLabel) { echo '<option value="'.e($modeKey).'"'.selected($defaultPageModeForEdit,$modeKey).'>'.e($modeLabel).'</option>'; }
            echo '</select><div class="w-small w-muted">Wird beim Hinzufügen des Bausteins in neue Angebote übernommen. Keine automatische Umbruchlogik.</div></div>';
        }
        echo '</div></div>';
        if ($requiredGroupForEdit === '') {
            echo '<div class="uk-alert-warning" uk-alert><strong>Kategorie ändern</strong><br>Eine Änderung beeinflusst fachliche Filter, Auswahl und Prüfregeln. Struktur, Parent-Zuordnung, Nummerierung und PDF-Gruppierung bleiben davon unberührt.</div>';
            echo '<script>(function(){var el=document.querySelector("[data-block-group-select]");if(!el){return;}var original=el.getAttribute("data-original-group")||"";el.addEventListener("change",function(){if(el.value===original){return;}var ok=window.confirm("Kategorie wirklich ändern?\n\nDie Änderung beeinflusst fachliche Filter, Auswahl und Prüfregeln, nicht jedoch Struktur oder Nummerierung.");if(!ok){el.value=original;}});})();</script>';
        }
        echo '<div class="w-form-section"><h3 class="w-section-title">Text-Standard</h3><div class="uk-grid-small" uk-grid>';
        echo '<div class="uk-width-2-3@m"><label>Standard-Titel</label><input class="uk-input" name="default_title" value="'.e($editBlock['default_title']).'"></div>';
        echo '<div class="uk-width-1-3@m"><label>Standard-Textausrichtung PDF</label><select class="uk-select" name="default_text_align">';
        $defaultAlignForEdit = \App\Services\OfferTextAlignmentService::normalize($editBlock['default_text_align'] ?? ($defaults['text_align'] ?? 'left'));
        foreach (\App\Services\OfferTextAlignmentService::options() as $alignKey=>$alignLabel) { echo '<option value="'.e($alignKey).'"'.selected($defaultAlignForEdit,$alignKey).'>'.e($alignLabel).'</option>'; }
        echo '</select><div class="w-small w-muted">Gilt automatisch für neu eingefügte Angebotsbausteine.</div></div>';
        echo '<div class="uk-width-1-1"><label><input class="uk-checkbox" type="checkbox" name="apply_default_text_align_existing" value="1"> Diese Textausrichtung auch auf bereits vorhandene Angebotsbausteine dieses Stammdaten-Bausteins anwenden</label><div class="w-small w-muted">Bestehende Inhalte bleiben unverändert; aktualisiert wird nur die PDF-Ausrichtung.</div></div>';
        $defaultContentForEdit = (string)($editBlock['default_content'] ?? '');
        if (\App\Services\OfferSwapFeeService::applies($editBlock)) {
            // Nutzerauftrag 11.11.2026: Bausteinstandard der Tauschgebühren als Zeilen pflegbar.
            $swapFeeState = \App\Services\OfferSwapFeeService::editorState($defaultContentForEdit, $defaults);
            $swapFeeCatalog = \App\Services\OfferSwapFeeService::catalog(\App\Core\Database::pdo());
            $defaultContentForEdit = $swapFeeState['text'];
            require dirname(__DIR__).'/offers/swap-fees/form.php';
        }
        echo '<div class="uk-width-1-1"><label>Einleitender Standardtext / Inhalt vor der Struktur</label><textarea class="uk-textarea" rows="7" name="default_content"'.\App\Services\EditorVariableCatalogService::attributes('offer-text').'>'.e($defaultContentForEdit).'</textarea><div class="w-small w-muted">Dieser Text erscheint im Angebotsbaustein vor Matrix, Tabelle, Staffel oder anderen strukturierten Daten. Variablen: <code>{customer.name}</code>, <code>{offer.number}</code>, <code>{offer.valid_until}</code>, <code>{mandant_signatur_innendienst}</code>, <code>{mandant_signatur_aussendienst}</code>, <code>{customer_salutation}</code>, <code>{customer_salutation_formal}</code>, <code>{mandant_signature}</code>. <code>{pdf_pagebreak}</code> erzeugt einen manuellen PDF-Seitenumbruch. Standard ist <code>{xyz}</code>; <code>{{xyz}}</code> bleibt kompatibel.</div></div>';
        if (\App\Services\OfferPdfDocumentService::isIntroBlock($editBlock)) {
            if (!empty($tenantCooperationIntroMode)) {
                echo '<div class="uk-width-1-1" id="cooperation-intro"><label>Textvorschlag Kooperationsvereinbarung</label>';
                if (!empty($tenantCooperationIntroPanel)) {
                    echo '<div class="w-tabs-shell"><nav class="w-tabs-nav wc-tenant-switcher" aria-label="Mandanten für die Kooperationsvereinbarung">';
                    foreach ($tenantCooperationIntroContexts as $context) {
                        $selected=(int)$context['tenant_id']===(int)$tenantCooperationIntroPanel['tenant_id'];
                        echo '<a class="w-tab-button" href="/system/settings/blocks?edit='.(int)$editBlock['id'].'&tenant='.(int)$context['tenant_id'].'#cooperation-intro"'.($selected?' aria-current="page"':'').'>'.e((string)$context['name']).'</a>';
                    }
                    echo '</nav></div>';
                    if (!empty($tenantCooperationIntroError)) echo '<div class="uk-alert-danger" uk-alert>'.e($tenantCooperationIntroError).'</div>';
                    if ($tenantCooperationIntroPanel['source']==='wenzel_pending') echo '<div class="uk-alert-warning" uk-alert>Wenzels bisheriger Text muss vor der Mandantenumschaltung einmalig übernommen werden.</div>';
                    echo '<textarea class="uk-textarea w-mail-editor-textarea js-mail-rich-editor" rows="7" name="tenant_cooperation_intro_template" form="tenant-cooperation-intro-form"'.\App\Services\EditorVariableCatalogService::attributes('cooperation').' data-editorjs="on">'.e($tenantCooperationIntroPanel['template']).'</textarea>';
                    echo '<div class="w-small w-muted">Dieser Text wird im Dialog „Kooperationsvereinbarung erstellen“ als Vorschlag für die Einleitung des gewählten Mandanten geladen. Über „{ } Variablen“ stehen alle Variablen des einleitenden Standardtexts einschließlich eigener aktiver Variablen bereit. Die bisherigen Platzhalter <code>{offer_number}</code>, <code>{customer_name}</code> und <code>{offer_title}</code> bleiben verfügbar. Die vollständige Auflösung erfolgt bei der PDF-Ausgabe. Die Einleitung wird separat von den übrigen Bausteinwerten gespeichert.</div>';
                    echo '<div class="uk-margin-small-top"><button class="uk-button w-primary" type="submit" form="tenant-cooperation-intro-form"'.($tenantCooperationIntroPanel['source']==='wenzel_pending'?' disabled':'').'><span uk-icon="check"></span> Einleitung speichern</button></div>';
                } else {
                    echo '<div class="uk-alert-warning" uk-alert>'.e((string)($tenantCooperationIntroUnavailable ?? 'Mandanteneinleitung nicht verfügbar.')).'</div>';
                }
                echo '</div>';
            } else {
                echo '<div class="uk-width-1-1"><label>Textvorschlag Kooperationsvereinbarung</label><textarea class="uk-textarea w-mail-editor-textarea js-mail-rich-editor" rows="7" name="cooperation_intro_template"'.\App\Services\EditorVariableCatalogService::attributes('cooperation').' data-editorjs="on">'.e($cooperationIntroTemplateForEdit).'</textarea><div class="w-small w-muted">Dieser Text wird im Dialog „Kooperationsvereinbarung erstellen“ als Vorschlag für die Einleitung geladen. Über „{ } Variablen“ stehen alle Variablen des einleitenden Standardtexts einschließlich eigener aktiver Variablen bereit. Die bisherigen Platzhalter <code>{offer_number}</code>, <code>{customer_name}</code> und <code>{offer_title}</code> bleiben verfügbar. Die vollständige Auflösung erfolgt bei der PDF-Ausgabe.</div></div>';
            }
        }
        echo '<div class="uk-width-1-1"><label>Ausleitender Standardtext / Inhalt nach der Struktur</label><textarea class="uk-textarea" rows="5" name="default_post_content"'.\App\Services\EditorVariableCatalogService::attributes('offer-text').'>'.e((string)($defaults['post_content'] ?? '')).'</textarea><div class="w-small w-muted">Dieser Text erscheint im Angebotsbaustein nach Matrix, Tabelle, Staffel oder anderen strukturierten Daten. Damit passt die Bausteinvorlage zur Angebotsmaske mit einleitendem und ausleitendem Text.</div></div>';
        $defaultEditorKind = \App\Services\OfferBlockEditorRegistry::kind($editBlock);
        if ($freightMatrixEditorReady) {
            echo '<div class="uk-width-1-1"><label>Standard-Matrix für Frachtbaustein</label><select class="uk-select" name="default_freight_tariff_set_id"><option value="0">Keine Standardmatrix</option>';
            foreach ($matrixOptions as $matrixOption) {
                $label = \App\Services\FreightMatrixCatalogService::classificationLabel($matrixOption).' · '.$matrixOption['name'];
                echo '<option value="'.(int)$matrixOption['id'].'"'.selected((int)($defaults['freight_tariff_set_id'] ?? 0), (int)$matrixOption['id']).'>'.e($label).'</option>';
            }
            echo '</select><div class="w-small w-muted">Diese Matrix wird beim Einfügen des Frachtbausteins als Vorgabe übernommen und im Angebotsbaustein namentlich angezeigt.</div></div>';
        }
        if ($defaultEditorKind === 'scale') {
            $defaultScaleRowsForEdit = $defaults['scale_rows'] ?? [];
            $defaultScaleHelp = \App\Services\OfferBlockEditorRegistry::isFuelSurcharge($editBlock)
                ? 'Treibstoffzuschläge sind Staffelwerte. Spalten mit <code>|</code> trennen: Dieselpreis-Bereich | Zuschlag | Hinweis/Gültigkeit.'
                : 'Eine Zeile je Staffel. Spalten mit <code>|</code> trennen: Bezeichnung | Wert | Hinweis.';
            $defaultScaleHeadersForEdit = \App\Services\OfferBlockDataService::scaleHeadersForOutput($defaults, $editBlock);
            echo '<div class="uk-width-1-1"><label>Standard-Überschriften der Staffel-Tabelle</label><input class="uk-input" name="default_scale_headers_text" value="'.e(implode(' | ', $defaultScaleHeadersForEdit)).'" placeholder="Staffel | Wert | Hinweis"><div class="w-small w-muted">Diese Überschriften werden beim Hinzufügen des Bausteins in ein Angebot übernommen.</div></div>';
            echo '<div class="uk-width-1-1"><label>Standard-Staffel</label><textarea class="uk-textarea" data-editorjs="off" rows="6" name="default_scale_rows_text" placeholder="z.B. Dieselpreis € 1,50 bis € 1,60 | 12,50 % | gültig ab ...">'.e(\App\Services\OfferBlockTextParser::rowsToText($defaultScaleRowsForEdit)).'</textarea><div class="w-small w-muted">'.$defaultScaleHelp.'</div></div>';
        }
        if ($defaultEditorKind === 'table') {
            echo '<div class="uk-width-1-1"><label>Standard-Tabellenkopf</label><input class="uk-input" name="default_table_headers_text" value="'.e(implode(' | ', $defaults['table_headers'] ?? [])).'" placeholder="Spalte 1 | Spalte 2 | Spalte 3"></div>';
            echo '<div class="uk-width-1-1"><label>Standard-Tabellenzeilen</label><textarea class="uk-textarea" data-editorjs="off" rows="7" name="default_table_rows_text" placeholder="Wert 1 | Wert 2 | Wert 3">'.e(\App\Services\OfferBlockTextParser::rowsToText($defaults['table_rows'] ?? [])).'</textarea><div class="w-small w-muted">Eine Zeile je Tabellenzeile. Spalten mit <code>|</code> trennen.</div></div>';
        }
        if ($defaultEditorKind === 'intermodal_route') {
            // Vorbelegung für neue Relationen des Intermodal-Bausteins (Nutzerauftrag 05.11.2026).
            $intermodalDefaults = is_array($defaults['intermodal_defaults'] ?? null) ? $defaults['intermodal_defaults'] : [];
            echo '<div class="uk-width-1-1"><label for="defaultIntermodalLoadSecuring">Vorbelegung Ladungssicherung (neue Relationen)</label><textarea class="uk-textarea" id="defaultIntermodalLoadSecuring" rows="4" name="default_intermodal_load_securing"'.\App\Services\EditorVariableCatalogService::attributes('offer-text').'>'.e((string)($intermodalDefaults['load_securing'] ?? '')).'</textarea><div class="w-small w-muted">Wird in jede neu angelegte Relation übernommen und bleibt dort änderbar. Bestehende Relationen bleiben unverändert.</div></div>';
            echo '<div class="uk-width-1-1"><label for="defaultIntermodalSpecialNotes">Vorbelegung Besonderheiten (neue Relationen)</label><textarea class="uk-textarea" id="defaultIntermodalSpecialNotes" rows="4" name="default_intermodal_special_notes"'.\App\Services\EditorVariableCatalogService::attributes('offer-text').'>'.e((string)($intermodalDefaults['special_notes'] ?? '')).'</textarea><div class="w-small w-muted">Wird in jede neu angelegte Relation übernommen und bleibt dort änderbar. Bestehende Relationen bleiben unverändert.</div></div>';
        }
        if ($defaultEditorKind === 'destination') {
            $defaultDestinations = \App\Services\OfferDestinationService::normalize($defaults);
            echo '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Standard-Destinationen</strong><br>Diese Werte werden beim Laden des Bausteins in ein Angebot übernommen.</div></div>';
            echo '<div class="uk-width-1-1">'.\App\Views\OfferDestinationRenderer::formHtml('default_pickup', $defaultDestinations['pickup'], 'Standard-Abholadresse', 0, $countryOptions).'</div>';
            echo '<div class="uk-width-1-1">'.\App\Views\OfferDestinationRenderer::formHtml('default_delivery', $defaultDestinations['delivery'], 'Standard-Lieferadresse', 0, $countryOptions).'</div>';
        }
        if ($defaultEditorKind === 'service_options') {
            echo \App\Views\OfferServiceOptionsRenderer::optionsFormHtml($serviceOptionsForm);
        }
        echo '</div></div>';
        echo '<div class="w-form-section"><h3 class="w-section-title">Zusatz-Standardwerte</h3><div class="uk-grid-small" uk-grid>';
        echo '<div class="uk-width-1-4@m"><label>Standard-Betrag</label><input class="uk-input" name="default_amount" value="'.e($defaults['amount']).'" placeholder="z.B. 25,00"></div>';
        echo '<div class="uk-width-1-4@m"><label>Standard-Prozent</label><input class="uk-input" name="default_percent" value="'.e($defaults['percent']).'" placeholder="z.B. 12,5"></div>';
        echo '<div class="uk-width-1-2@m"><label>Standard-Quelle / Link</label><input class="uk-input" name="default_source_url" value="'.e($defaults['source_url']).'" placeholder="https://..."></div>';
        echo '<div class="uk-width-1-1"><label>Standard-Zeitpunkt der Preisanpassung</label><input class="uk-input" name="default_adjustment_timing" value="'.e($defaults['adjustment_timing']).'" placeholder="z.B. monatlich gemäß Treibstofftabelle"></div>';
        echo '<div class="uk-width-1-2@m"><label>Standard-Freifeld 1</label><input class="uk-input" name="default_field_1" value="'.e($defaults['free_fields']['field_1']).'"></div><div class="uk-width-1-2@m"><label>Standard-Freifeld 2</label><input class="uk-input" name="default_field_2" value="'.e($defaults['free_fields']['field_2']).'"></div>';
        echo '</div></div><div class="uk-margin-top"><button class="uk-button w-primary" type="submit" name="action" value="save_block"><span uk-icon="check"></span> Standard-Werte speichern</button></div></form>';
        if (!empty($tenantCooperationIntroMode) && !empty($tenantCooperationIntroPanel) && \App\Services\OfferPdfDocumentService::isIntroBlock($editBlock)) {
            echo '<form id="tenant-cooperation-intro-form" method="post" action="/system/settings/blocks">'.csrf_field().'<input type="hidden" name="action" value="save_tenant_cooperation_intro"><input type="hidden" name="id" value="'.(int)$editBlock['id'].'"><input type="hidden" name="tenant_id" value="'.(int)$tenantCooperationIntroPanel['tenant_id'].'"><input type="hidden" name="tenant_cooperation_intro_version" value="'.e($tenantCooperationIntroPanel['version']).'"></form>';
        }
        if ($pdfTemplatePanel) require __DIR__.'/block-pdf-tabs-end.php';
    }

    echo '<div class="w-block-library-header uk-margin-top"><div><h3 class="w-card-title uk-margin-remove">Bausteine</h3><div class="w-card-subtitle">Reihung und Strukturnummern aus der <a href="/system/settings/offer-structure">Angebotsstruktur</a>. Unterbausteine stehen direkt nach ihrem Hauptbereich.</div></div><div class="w-block-chip dark">'.count($blocks).' Treffer</div></div>';
    echo '<div class="w-block-category-strip"><a class="w-block-category-pill'.($filterCategory===0?' is-active':'').'" href="/system/offers/blocks"><strong>Alle</strong><span class="uk-badge">'.(int)$totalBlocks.'</span></a>';
    foreach($cats as $c) {
        $catCount = 0;
        foreach ($allBlocks as $ab) { if ((int)$ab['category_id'] === (int)$c['id']) { $catCount++; } }
        $catUrl = '/system/offers/blocks/?category_id='.(int)$c['id'];
        $isActiveCat = ((int)$filterCategory === (int)$c['id']);
        echo '<a class="w-block-category-pill'.($isActiveCat?' is-active':'').'" href="'.$catUrl.'"><strong>'.e($c['name']).'</strong><span class="uk-badge">'.$catCount.'</span></a>';
    }
    echo '</div>';
    echo '<div class="w-block-list-head"><div>Baustein</div><div>Status & Standard</div><div>Zuordnung</div><div>Aktion</div></div>';
    echo '<div class="w-block-list">';
    foreach($blocks as $b) {
        $hasStandard = trim((string)($b['default_title'] ?? '')) !== '' || trim((string)($b['default_content'] ?? '')) !== '' || trim((string)($b['default_data_json'] ?? '')) !== '';
        $desc = trim(editorjs_plain_text((string)($b['description'] ?? '')));
        if (mb_strlen($desc) > 160) { $desc = mb_substr($desc, 0, 157) . '...'; }
        $statusDot = \App\Services\OfferModuleReadinessService::isBlockDeleted($b) ? '<span class="w-status-dot off"></span>gelöscht' : (!empty($b['is_active']) ? '<span class="w-status-dot"></span>aktiv' : '<span class="w-status-dot off"></span>inaktiv');
        $number = (string)($blockStructureNumbers[(int)$b['id']] ?? '—');
        $editorKindForRow = \App\Services\OfferBlockEditorRegistry::kind($b);
        $editUrl = '/system/offers/blocks/?edit='.(int)$b['id'];
        $rowDeleteAction = '';
        if (\App\Services\OfferModuleReadinessService::isBlockDeleted($b)) {
            $rowDeleteAction = '<form method="post" action="/system/settings/blocks" class="uk-display-inline">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$b['id'].'"><button class="uk-button uk-button-default uk-button-small" type="submit" name="action" value="restore_block" formnovalidate onclick="return confirm(&quot;Baustein wiederherstellen?&quot;);"><span uk-icon="refresh"></span></button></form>';
        } else {
            $rowDeleteAction = '<form method="post" action="/system/settings/blocks" class="uk-display-inline">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$b['id'].'"><button class="uk-button uk-button-danger uk-button-small" type="submit" name="action" value="soft_delete_block" formnovalidate onclick="return confirm(&quot;Baustein wirklich löschen/deaktivieren? Bestehende Angebote bleiben unverändert.&quot;);"><span uk-icon="trash"></span></button></form>';
        }
        echo '<article class="w-block-list-item">';
        echo '<div class="w-block-main"><div class="w-block-meta-line"><span class="w-block-chip green">'.e($number).'</span><div class="w-block-title"><a href="'.$editUrl.'">'.e($b['name']).'</a></div></div><div class="w-block-code uk-margin-small-top">'.e($b['code']).'</div>'.($desc!==''?'<div class="w-block-row-description">'.e($desc).'</div>':'').'</div>';
        $rowDefaultEditStatus = \App\Services\OfferBlockEditStatusService::defaultForBlock($b);
        echo '<div class="w-block-meta"><div class="w-block-stack"><span class="w-block-chip">'.$statusDot.'</span>'.(!empty($b['is_required'])?'<span class="w-block-chip green">Pflicht</span>':'').(!empty($b['is_repeatable'])?'<span class="w-block-chip">wiederholbar</span>':'').'</div><div>'.($hasStandard ? '<span class="uk-label w-badge-active">Standard vorhanden</span>' : '<span class="uk-label w-badge-disabled">Standard leer</span>').'</div><div>Vorgabe Angebot: '.\App\Views\OfferBlockRenderer::editStatusBadge($rowDefaultEditStatus).'</div><div class="w-block-sort">Reihung im Strukturbereich: '.e((string)$b['sort_order']).'</div></div>';
        $rowAreaKey = trim((string)($b['structure_area_key'] ?? ''));
        $rowDetectedArea = $rowAreaKey !== '' ? $rowAreaKey : \App\Services\OfferStructureService::area(array_merge($b, ['structure_area_key'=>'']));
        $rowStructureRule = \App\Services\OfferStructureService::rule($rowDetectedArea);
        $rowParentKey = trim((string)($rowStructureRule['parent_key'] ?? ''));
        $rowStructureText = (string)($rowStructureRule['label'] ?? $rowDetectedArea);
        if ($rowParentKey !== '') { $rowStructureText .= ' → '.(string)(\App\Services\OfferStructureService::rule($rowParentKey)['label'] ?? $rowParentKey); }
        echo '<div class="w-block-meta"><div><strong>'.e($b['group_name'] ?? $b['group_code']).'</strong></div><div class="w-block-secondary">Struktur: <strong>'.e($rowStructureText).'</strong>'.($rowAreaKey === ''?' <span class="uk-label w-badge-disabled">Fallback</span>':'').'</div><div class="w-block-secondary">'.e($blockSectors[(int)$b['id']]['label']).'</div><div class="w-block-meta-line"><code>'.e(\App\Services\OfferBlockEditorRegistry::label($editorKindForRow)).'</code><span class="w-block-secondary">'.e($blockTypeLabels[(int)$b['id']]).' · automatisch</span></div></div>';
        echo '<div class="w-block-actions"><a class="uk-button w-primary uk-button-small" href="'.$editUrl.'"><span uk-icon="pencil"></span> Bearbeiten</a>'.$rowDeleteAction.'</div>';
        echo '</article>';
    }
    if(!$blocks) echo '<div class="w-block-empty">Keine Bausteine für diese Filter gefunden. Filter zurücksetzen oder Suchbegriff anpassen.</div>';
    echo '</div>';
page_end();
