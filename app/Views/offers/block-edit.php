<?php declare(strict_types=1);
    page_start('Baustein bearbeiten', 'Kategorie beschreibt die fachliche Zuordnung. Struktur und Nummerierung werden aus der Angebotsstruktur berechnet.'); alert_saved();
    if ($automaticIntroTemplateApplied > 0) { echo '<div class="uk-alert-success" uk-alert>Die Textvorlage <strong>'.e($automaticIntroTemplateTitle).'</strong> wurde passend zur Angebotsart automatisch übernommen.</div>'; }
    if (isset($_GET['spot_request_sent'])) { echo '<div class="uk-alert-success" uk-alert>Preisanfrage an die Disposition wurde gespeichert und per Mail versendet. <a href="/admin/offers/price-requests/show?id='.(int)$_GET['spot_request_sent'].'">Preisanfrage öffnen</a></div>'; }
    if (isset($_GET['spot_request_error'])) { echo '<div class="uk-alert-danger" uk-alert>Preisanfrage konnte nicht gesendet werden: '.e((string)$_GET['spot_request_error']).'</div>'; }
    if (isset($_GET['template_loaded'])) { echo '<div class="uk-alert-success" uk-alert>Aktuelle Bausteinvorlage wurde geladen. Bitte prüfen Sie den Inhalt und speichern Sie weitere Anpassungen bei Bedarf.</div>'; }
    if (isset($_GET['previous_completed'])) { echo '<div class="uk-alert-success" uk-alert><strong>Vorheriger Baustein abgeschlossen.</strong> Die Änderungen wurden gespeichert und der Bearbeitungsstatus auf „fertig“ gesetzt.</div>'; }

    $blockDisplayTitle = trim((string)($block['title'] ?: $block['library_name']));
    $blockContextHint = trim((string)($block['library_name'] ?: $blockDisplayTitle)).' · '.trim((string)($block['group_name'] ?: $block['group_code']));
    echo '<div class="w-actionbar"><div class="uk-flex uk-flex-middle"><h2 class="w-card-title uk-margin-remove">'.e($blockDisplayTitle).'</h2><span class="uk-margin-small-left" data-block-context-info role="img" tabindex="0" aria-label="Bausteininformation: '.e($blockContextHint).'" title="'.e($blockContextHint).'" uk-icon="info" uk-tooltip></span></div><div class="w-actions">';
    echo '<a class="uk-button uk-button-default uk-button-small w-icon-button" href="/admin/offers/pdf?id='.(int)$offerId.'" target="_blank" rel="noopener" title="Angebots-PDF öffnen" aria-label="Angebots-PDF öffnen" uk-tooltip><span uk-icon="file-pdf"></span></a>';
    echo '<a class="uk-button w-block-toolbar-close" href="/admin/offers/show?id='.(int)$offerId.'" title="Schließt die Bearbeitung; nicht gespeicherte Änderungen werden verworfen"><span uk-icon="close"></span> Schließen</a>';
    if ($prevId) echo '<a class="uk-button uk-button-default" href="/admin/offers/block-edit/?offer_id='.(int)$offerId.'&id='.(int)$prevId.'">← Vorheriger</a>';
    if ($nextId) echo '<a class="uk-button uk-button-default" href="/admin/offers/block-edit/?offer_id='.(int)$offerId.'&id='.(int)$nextId.'">Nächster →</a>';
    if ($isFreightBlock) echo '<a class="uk-button w-primary" href="/admin/offers/freight?offer_id='.(int)$offerId.'&block_instance_id='.(int)$blockInstanceId.'"><span uk-icon="table"></span> Matrix laden</a>';
    if ((int)($block['block_id'] ?? 0) > 0) {
        echo '<form method="post" action="/admin/offers/block-edit/" style="display:inline" onsubmit="return confirm(&quot;Aktuelle Bausteinvorlage laden? Der Inhalt dieses Angebotsbausteins wird durch den aktuellen Vorlagenstand ersetzt. Fortfahren?&quot;);">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="id" value="'.(int)$blockInstanceId.'"><input type="hidden" name="w_save_action" value="load_current_block_template"><button class="uk-button uk-button-default" name="load_current_block_template" value="1"><span uk-icon="refresh"></span> Aktuelle Bausteinvorlage laden</button></form>';
    }
    echo '</div></div>';

    if ($isFreightBlock) {
        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap"><div><h3 class="w-section-title uk-margin-remove">Frachtkosten-Matrix laden</h3><p class="w-card-subtitle uk-margin-small-top">Matrix direkt aus diesem Frachtkosten-Baustein öffnen oder vollständig in den Baustein übernehmen.</p></div><a class="uk-button uk-button-default" href="/admin/offers/freight?offer_id='.(int)$offerId.'&block_instance_id='.(int)$blockInstanceId.'">Frachtkosten-Seite öffnen</a></div>';
        if (!empty($freightMatrixPicker['error'])) {
            echo '<div class="uk-alert-warning uk-margin-top" uk-alert>Tarifmatrix konnte nicht geladen werden: '.e((string)$freightMatrixPicker['error']).'</div>';
        } elseif (empty($freightMatrixPicker['ready'])) {
            echo '<div class="uk-alert-warning uk-margin-top" uk-alert>Keine aktive Tarifmatrix vorhanden. Bitte zuerst eine Tarifmatrix anlegen.</div>';
        } else {
            echo '<form method="get" action="/admin/offers/block-edit/" class="uk-margin-top"><input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="id" value="'.(int)$blockInstanceId.'"><div class="uk-grid-small uk-flex-bottom" uk-grid>';
            echo '<div class="uk-width-1-5@m"><label>Land</label><select class="uk-select" name="country_code" onchange="const t=this.form.querySelector(&quot;[name=tariff_set_id]&quot;); if(t){t.value=&quot;0&quot;;} const z=this.form.querySelector(&quot;[name=zone_model_id]&quot;); if(z){z.value=&quot;&quot;;} this.form.submit();">';
            foreach (($freightMatrixPicker['country_options'] ?? []) as $code=>$label) echo '<option value="'.e((string)$code).'"'.selected($freightMatrixPicker['selected_country'] ?? '', $code).'>'.e((string)$label).'</option>';
            echo '</select><div class="w-small w-muted uk-margin-small-top">Land aus Destinationen.</div></div>';
            echo '<div class="uk-width-1-5@m"><label>Zonenmodell</label><select class="uk-select" name="zone_model_id" onchange="const t=this.form.querySelector(&quot;[name=tariff_set_id]&quot;); if(t){t.value=&quot;0&quot;;} this.form.submit();">';
            foreach (($freightMatrixPicker['zone_model_options'] ?? []) as $id=>$label) echo '<option value="'.e((string)$id).'"'.selected($freightMatrixPicker['selected_zone_model'] ?? '', $id).'>'.e((string)$label).'</option>';
            echo '</select></div>';
            echo '<div class="uk-width-1-5@m"><label>Lademittel</label><select class="uk-select" name="pallet_type_code" onchange="const t=this.form.querySelector(&quot;[name=tariff_set_id]&quot;); if(t){t.value=&quot;0&quot;;} this.form.submit();">';
            foreach (($freightMatrixPicker['pallet_options'] ?? []) as $code=>$label) echo '<option value="'.e((string)$code).'"'.selected($freightMatrixPicker['selected_pallet'] ?? '', $code).'>'.e((string)$label).'</option>';
            echo '</select></div>';
            echo '<div class="uk-width-1-3@m"><label>Gewicht / Matrix</label><select class="uk-select" name="tariff_set_id">';
            foreach (($freightMatrixPicker['weight_options'] ?? []) as $id=>$label) echo '<option value="'.(int)$id.'"'.selected($freightMatrixPicker['selected_set_id'] ?? 0, $id).'>'.e((string)$label).'</option>';
            echo '</select></div>';
            echo '<div class="uk-width-1-1 uk-width-auto@m"><div class="w-matrix-actions"><button class="uk-button uk-button-default" name="matrix_preview" value="1"><span uk-icon="table"></span> Matrixvorschau</button><button class="uk-button w-primary" name="matrix_check" value="1"><span uk-icon="search"></span> Matrix prüfen</button></div></div>';
            echo '</div></form>';

            $matrixPreviewRequested = isset($_GET['matrix_preview']);
            if ($matrixPreviewRequested) {
                $previewSetId = (int)($freightMatrixPicker['selected_set_id'] ?? 0);
                echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap"><div><h3 class="w-section-title uk-margin-remove">Matrixvorschau</h3><p class="w-card-subtitle uk-margin-small-top">Direkte Vorschau der ausgewählten Preis-Matrix. Es wird noch nichts in den Baustein übernommen.</p></div>';
                if ($previewSetId > 0) { echo '<a class="uk-button uk-button-default uk-button-small" href="/admin/settings/tariff-matrix?set_id='.(int)$previewSetId.'">Matrix bearbeiten</a>'; }
                echo '</div>';
                if ($previewSetId <= 0) {
                    echo '<div class="uk-alert-warning uk-margin-top" uk-alert>Keine Matrix für die Vorschau ausgewählt.</div>';
                } else {
                    try {
                        $previewSetStmt = $pdo->prepare('SELECT s.*, zm.name AS zone_model_name, zm.sender_location_label AS zone_model_sender_location FROM freight_tariff_sets s LEFT JOIN freight_zone_models zm ON zm.id=s.zone_model_id WHERE s.id=:id LIMIT 1');
                        $previewSetStmt->execute([':id'=>$previewSetId]);
                        $previewSet = $previewSetStmt->fetch();
                        if (!$previewSet) {
                            echo '<div class="uk-alert-danger uk-margin-top" uk-alert>Die ausgewählte Matrix wurde nicht gefunden.</div>';
                        } else {
                            $previewZonesStmt = $pdo->prepare('SELECT * FROM freight_tariff_zones WHERE tariff_set_id=:set_id ORDER BY sort_order, zone_number');
                            $previewZonesStmt->execute([':set_id'=>$previewSetId]);
                            $previewZones = $previewZonesStmt->fetchAll();
                            $previewRowsStmt = $pdo->prepare('SELECT * FROM freight_tariff_price_rows WHERE tariff_set_id=:set_id ORDER BY sort_order, pallet_count');
                            $previewRowsStmt->execute([':set_id'=>$previewSetId]);
                            $previewRows = $previewRowsStmt->fetchAll();
                            $previewPricesStmt = $pdo->prepare('SELECT price_row_id, zone_id, net_price, currency FROM freight_tariff_prices WHERE tariff_set_id=:set_id');
                            $previewPricesStmt->execute([':set_id'=>$previewSetId]);
                            $previewPriceMap = [];
                            foreach ($previewPricesStmt->fetchAll() as $pp) { $previewPriceMap[(int)$pp['price_row_id']][(int)$pp['zone_id']] = $pp; }
                            $previewCurrency = (string)($previewSet['currency'] ?? 'EUR');
                            $previewZmLabel = \App\Services\FreightMatrixCatalogService::zoneModelLabel($previewSet);
                            echo '<div class="w-soft uk-padding-small uk-margin-top"><strong>'.e((string)($previewSet['name'] ?? 'Matrix')).'</strong><div class="w-small w-muted">Land: '.e((string)($previewSet['country_code'] ?? '—')).' · Zonenmodell: '.e($previewZmLabel ?: '—').' · Lademittel: '.e((string)($previewSet['pallet_type_name'] ?: ($previewSet['pallet_type_code'] ?? '—'))).'</div></div>';
                            if (!$previewZones || !$previewRows) {
                                echo '<div class="uk-alert-warning uk-margin-top" uk-alert>Für diese Matrix fehlen Zonen oder Preiszeilen.</div>';
                            } else {
                                echo '<div class="w-matrix-scroll uk-margin-top"><table class="uk-table uk-table-small uk-table-divider w-matrix-table"><thead><tr><th>Gewicht / Zeile</th>';
                                foreach ($previewZones as $pz) { echo '<th class="uk-text-right">'.e((string)($pz['zone_name'] ?: ('Zone '.(int)$pz['zone_number']))).'</th>'; }
                                echo '</tr></thead><tbody>';
                                foreach ($previewRows as $pr) {
                                    $previewTier = \App\Services\FreightMatrixCatalogService::weightTierLabel(isset($pr['weight_from_kg']) && $pr['weight_from_kg'] !== null ? (float)$pr['weight_from_kg'] : null, isset($pr['weight_to_kg']) && $pr['weight_to_kg'] !== null ? (float)$pr['weight_to_kg'] : null);
                                    echo '<tr><td><strong>'.e((string)($pr['row_label'] ?: ((int)$pr['pallet_count'].' Einheit(en)'))).'</strong>'.($previewTier !== '' ? '<div class="w-small w-muted">'.e($previewTier).'</div>' : '').(!empty($pr['info_text']) ? '<div class="w-small">'.e((string)$pr['info_text']).'</div>' : '').'</td>';
                                    foreach ($previewZones as $pz) {
                                        $cell = $previewPriceMap[(int)$pr['id']][(int)$pz['id']] ?? null;
                                        if ($cell && $cell['net_price'] !== null) {
                                            $cur = (string)($cell['currency'] ?: $previewCurrency);
                                            echo '<td class="uk-text-right">'.number_format((float)$cell['net_price'], 2, ',', '.').' '.e($cur).'</td>';
                                        } else {
                                            echo '<td class="uk-text-right"><span class="w-muted">—</span></td>';
                                        }
                                    }
                                    echo '</tr>';
                                }
                                echo '</tbody></table></div>';
                            }
                        }
                    } catch (Throwable $e) {
                        echo '<div class="uk-alert-danger uk-margin-top" uk-alert>Matrixvorschau konnte technisch nicht geladen werden: '.e($e->getMessage()).'</div>';
                    }
                }
                echo '</div>';
            }

            $matrixCheckRequested = isset($_GET['matrix_check']);
            if ($matrixCheckRequested) {
                $checkSetId = (int)($freightMatrixPicker['selected_set_id'] ?? 0);
                $checkCountry = strtoupper(trim((string)($freightMatrixPicker['selected_country'] ?? '')));
                $checkZoneModel = trim((string)($freightMatrixPicker['selected_zone_model'] ?? ''));
                $checkPallet = trim((string)($freightMatrixPicker['selected_pallet'] ?? ''));
                $checkIssues = [];
                $checkOk = [];
                $checkWarnings = [];
                $checkSet = null;
                $zoneCount = 0;
                $rowCount = 0;
                $priceCount = 0;
                $missingCount = 0;
                $currency = '';
                if ($checkCountry === '') { $checkIssues[] = 'Kein Land ausgewählt.'; }
                if ($checkZoneModel === '') { $checkIssues[] = 'Kein Zonenmodell ausgewählt.'; }
                if ($checkPallet === '') { $checkIssues[] = 'Kein Lademittel ausgewählt.'; }
                if ($checkSetId <= 0) {
                    $checkIssues[] = 'Keine konkrete Gewicht-/Matrixauswahl gefunden.';
                } else {
                    try {
                        $setStmt = $pdo->prepare('SELECT s.*, zm.name AS zone_model_name, zm.sender_location_label AS zone_model_sender_location FROM freight_tariff_sets s LEFT JOIN freight_zone_models zm ON zm.id=s.zone_model_id WHERE s.id=:id LIMIT 1');
                        $setStmt->execute([':id'=>$checkSetId]);
                        $checkSet = $setStmt->fetch();
                        if (!$checkSet) {
                            $checkIssues[] = 'Die ausgewählte Matrix existiert nicht mehr.';
                        } elseif ((int)($checkSet['is_active'] ?? 0) !== 1) {
                            $checkIssues[] = 'Die ausgewählte Matrix ist inaktiv.';
                        } else {
                            $setCountry = strtoupper(trim((string)($checkSet['country_code'] ?? '')));
                            $setZoneModel = (string)($checkSet['zone_model_id'] ?? '');
                            if ($setZoneModel === '') { $setZoneModel = '0'; }
                            $setPallet = \App\Services\FreightMatrixCatalogService::loadingUnitCode($checkSet);
                            if ($setPallet === '') { $setPallet = 'default'; }
                            if ($checkCountry !== '' && $setCountry !== $checkCountry) { $checkIssues[] = 'Die Matrix passt nicht zum gewählten Land.'; }
                            if ($checkZoneModel !== '' && $setZoneModel !== $checkZoneModel) { $checkIssues[] = 'Die Matrix passt nicht zum gewählten Zonenmodell.'; }
                            if ($checkPallet !== '' && $setPallet !== $checkPallet) { $checkIssues[] = 'Die Matrix passt nicht zum gewählten Lademittel.'; }

                            $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM freight_tariff_zones WHERE tariff_set_id=:set_id');
                            $cntStmt->execute([':set_id'=>$checkSetId]);
                            $zoneCount = (int)$cntStmt->fetchColumn();
                            $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM freight_tariff_price_rows WHERE tariff_set_id=:set_id');
                            $cntStmt->execute([':set_id'=>$checkSetId]);
                            $rowCount = (int)$cntStmt->fetchColumn();
                            $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM freight_tariff_prices WHERE tariff_set_id=:set_id AND net_price IS NOT NULL');
                            $cntStmt->execute([':set_id'=>$checkSetId]);
                            $priceCount = (int)$cntStmt->fetchColumn();
                            $curStmt = $pdo->prepare("SELECT currency FROM freight_tariff_prices WHERE tariff_set_id=:set_id AND currency<>'' ORDER BY id LIMIT 1");
                            $curStmt->execute([':set_id'=>$checkSetId]);
                            $currency = (string)($curStmt->fetchColumn() ?: ($checkSet['currency'] ?? ''));

                            if ($zoneCount <= 0) { $checkIssues[] = 'Die Matrix enthält keine Zonen.'; }
                            else { $checkOk[] = $zoneCount.' Zone(n) vorhanden.'; }
                            if ($rowCount <= 0) { $checkIssues[] = 'Die Matrix enthält keine Gewichtsstufen/Preiszeilen.'; }
                            else { $checkOk[] = $rowCount.' Gewichtsstufe(n)/Preiszeile(n) vorhanden.'; }
                            if ($zoneCount > 0 && $rowCount > 0) {
                                $expected = $zoneCount * $rowCount;
                                $missingCount = max(0, $expected - $priceCount);
                                if ($priceCount <= 0) { $checkIssues[] = 'Es sind keine Preise hinterlegt.'; }
                                elseif ($missingCount > 0) { $checkWarnings[] = $missingCount.' von '.$expected.' Preisfeldern fehlen.'; }
                                else { $checkOk[] = 'Alle '.$expected.' Preisfelder sind gefüllt.'; }
                            }
                            if ($currency !== '') { $checkOk[] = 'Währung: '.$currency; }
                        }
                    } catch (Throwable $e) {
                        $checkIssues[] = 'Prüfung konnte technisch nicht abgeschlossen werden: '.$e->getMessage();
                    }
                }
                $boxClass = $checkIssues ? 'uk-alert-danger' : ($checkWarnings ? 'uk-alert-warning' : 'uk-alert-success');
                echo '<div class="'.e($boxClass).' uk-margin-top" uk-alert><strong>Matrixprüfung</strong><br>';
                if ($checkSet) {
                    $setLabel = trim((string)($checkSet['name'] ?? 'Matrix #'.$checkSetId));
                    $zmLabel = \App\Services\FreightMatrixCatalogService::zoneModelLabel($checkSet);
                    echo '<div class="uk-margin-small-top"><strong>Verwendete Matrix:</strong> '.e($setLabel).' <span class="w-small w-muted">#'.(int)$checkSetId.'</span></div>';
                    echo '<div class="w-small w-muted">Land: '.e($checkCountry ?: '—').' · Zonenmodell: '.e($zmLabel ?: $checkZoneModel ?: '—').' · Lademittel: '.e($checkPallet ?: '—').'</div>';
                }
                if ($checkIssues) {
                    echo '<ul class="uk-margin-small-top">'; foreach ($checkIssues as $msg) { echo '<li>✕ '.e($msg).'</li>'; } echo '</ul>';
                }
                if ($checkWarnings) {
                    echo '<ul class="uk-margin-small-top">'; foreach ($checkWarnings as $msg) { echo '<li>⚠ '.e($msg).'</li>'; } echo '</ul>';
                }
                if ($checkOk) {
                    echo '<ul class="uk-margin-small-top">'; foreach ($checkOk as $msg) { echo '<li>✓ '.e($msg).'</li>'; } echo '</ul>';
                }
                if (!$checkIssues && !$checkWarnings) { echo '<div class="uk-margin-small-top"><strong>Die Matrix ist verwendbar.</strong></div>'; }
                echo '</div>';
            }

            if ((int)($freightMatrixPicker['selected_set_id'] ?? 0) > 0) {
                $selectedImportSetId = (int)$freightMatrixPicker['selected_set_id'];
                echo '<div class="uk-alert-primary uk-margin-top" uk-alert><strong>Kundenspezifische Preise:</strong> Der Excel-Import erfolgt jetzt direkt in der Frachtkosten-Matrix auf Kundenebene.</div>';
                echo '<form method="post" action="/admin/offers/freight/?offer_id='.(int)$offerId.'&amp;block_instance_id='.(int)$blockInstanceId.'&amp;tariff_set_id='.(int)$selectedImportSetId.'" class="uk-margin-small-top" onsubmit="return confirm(&quot;Die komplette Matrix wird in diesen Frachtkosten-Baustein eingefügt. Bestehende Matrixpositionen dieses Bausteins werden ersetzt. Fortfahren?&quot;);">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="block_instance_id" value="'.(int)$blockInstanceId.'"><input type="hidden" name="tariff_set_id" value="'.$selectedImportSetId.'"><input type="hidden" name="action" value="insert_matrix"><button class="uk-button uk-button-default"><span uk-icon="table"></span> Stammmatrix übernehmen</button></form>';
            }
        }
        echo '</div>';
    }

    echo '<form method="post" action="/admin/offers/block-edit/" class="w-form-panel">'.csrf_field().'<input type="hidden" name="w_save_action" id="wSaveActionField" value="save"><input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="id" value="'.(int)$blockInstanceId.'"><input type="hidden" id="spotOfferCustomerId" value="'.(int)$offerCustomerIdForBlock.'">'.(wenzel_sent_offer_edit_override()?'<input type="hidden" name="confirm_sent_block_edit" value="1">':'').'';
    $positionParts = [];
    try {
        $areaLabel = '';
        if (!empty($block['structure_area']) && db_table_exists('offer_structure_rules')) {
            $positionStmt = $pdo->prepare('SELECT label FROM offer_structure_rules WHERE area_key COLLATE utf8mb4_unicode_ci = :area COLLATE utf8mb4_unicode_ci LIMIT 1');
            $positionStmt->execute([':area'=>(string)$block['structure_area']]);
            $areaLabel = trim((string)($positionStmt->fetchColumn() ?: ''));
        }
        if (!empty($block['structure_parent_id'])) {
            $parentStmt = $pdo->prepare('SELECT title, display_number FROM offer_block_instances WHERE id=:id AND offer_id=:offer_id LIMIT 1');
            $parentStmt->execute([':id'=>(int)$block['structure_parent_id'], ':offer_id'=>$offerId]);
            $parentRow = $parentStmt->fetch() ?: [];
            $parentTitle = trim((string)($parentRow['title'] ?? ''));
            if ($parentTitle !== '') { $positionParts[] = $parentTitle; }
        }
        if ($areaLabel !== '') { $positionParts[] = $areaLabel; }
    } catch (Throwable) {}
    if (!$positionParts) { $positionParts[] = trim((string)($block['title'] ?: $block['library_name'])); }
    $currentPageBreakMode = offer_block_page_flow_mode($block, $blockData);
    $currentKeepTogether = offer_block_keep_together($block, $blockData);
    $introLayoutMode = $currentPageBreakMode;
    if (offer_is_intro_pdf_block($block)) {
        $introLayoutMode = $currentPageBreakMode === 'none' ? 'none' : 'before';
    }

    echo '<div class="w-form-section" data-priority-step="1"><h3 class="w-section-title">Position im Angebot</h3><div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-2-3@m"><label>Struktur</label><div class="uk-input uk-flex uk-flex-middle w-soft">'.e(implode(' → ', $positionParts)).'</div><div class="w-small w-muted">Wird zentral über die Strukturzuordnung des Bausteins gesteuert.</div></div>';
    echo '<div class="uk-width-1-3@m">';
    if (offer_is_intro_pdf_block($block)) {
        echo '<label>Deckblatt / Einleitung im PDF</label><select class="uk-select" name="page_break_mode"><option value="none"'.selected($introLayoutMode,'none').'>Gemeinsam auf einer Seite (Standard)</option><option value="before"'.selected($introLayoutMode,'before').'>Auf getrennten Seiten</option></select><div class="w-small w-muted">Steuert, ob Deckblatt und Einleitung gemeinsam oder getrennt ausgegeben werden.</div>';
    } else {
        echo '<label>Seitenumbruch im PDF</label><select class="uk-select" name="page_break_mode">';
        foreach (offer_page_break_mode_options() as $modeKey=>$modeLabel) { echo '<option value="'.e($modeKey).'"'.selected($currentPageBreakMode,$modeKey).'>'.e($modeLabel).'</option>'; }
        echo '</select><div class="w-small w-muted">Steuert den Seitenbeginn dieses Bausteins.</div>';
    }
    echo '</div></div></div>';

    echo '<div class="w-form-section"><div class="uk-grid-small" uk-grid>';
    // v198: Seitenhinweis wird nicht mehr aktiv gepflegt. Der vorhandene Wert bleibt technisch erhalten, ist aber kein UI-Feld mehr.
    echo '<input type="hidden" name="page_hint" value="'.e((string)($block['page_hint'] ?? '')).'">';
    $currentAlign = offer_normalize_text_align($blockData['text_align'] ?? ($block['default_text_align'] ?? 'left'));
    $templateTargetHint = '';
    if ($textTemplates) {
        $templateTargetHint = ($editorKind === 'free_text' || $editorKind === 'text')
            ? 'Fügt nur Text in das Inhaltsfeld ein. Die PDF-Ausrichtung oben bleibt unverändert und steuert den gesamten Baustein.'
            : 'Fügt nur Text in den einleitenden Text vor dem strukturierten Inhalt ein. Tabelle/Staffelwerte bleiben unverändert.';
    }
    $systemVariableChips = ['{customer_name}', '{offer_number}', '{offer.valid_until}', '{wenzel_signatur_innendienst}', '{wenzel_signatur_aussendienst}', '{pdf_pagebreak}'];
    if (wenzel_offer_is_offer_terms_block($block)) {
        array_unshift($systemVariableChips, wenzel_offer_customer_payment_terms_variable());
    }
    $isPlainTextEditor = ($editorKind === 'free_text' || $editorKind === 'text');
    $deferStructuredPostContent = false;
    if ($editorKind === 'freight_spot') {
        // Neue Tagespreis-Bausteine starten vollständig leer. Zusätzlich werden
        // künstliche/inhaltslose Alt-Zeilen aus früheren Paketständen beim Laden entfernt.
        $spotRows = \App\Services\OfferFreightSpotService::filterBusinessRows(
            \App\Services\OfferFreightSpotService::normalizeRows($blockData['spot_rows'] ?? [])
        );
        $loadingUnits = offer_loading_unit_labels();
        $spotDispatcherUsers = \App\Services\SpotPriceRequestService::dispatcherUsers($pdo);
        $selectedSpotDispatcherUserId = (int)($blockData['spot_dispatcher_user_id'] ?? 0);
        if ($selectedSpotDispatcherUserId <= 0) {
            $selectedSpotDispatcherUserId = wenzel_offer_spot_dispatcher_user_id($pdo, (int)$offerId);
        }
        $spotDispatcherSource = trim((string)($blockData['spot_dispatcher_source'] ?? ''));
        $spotPriceRequestId = (int)($blockData['spot_price_request_id'] ?? 0);
        $countryOptions = [];
        try { $countryOptions = country_options(true); } catch (Throwable) { $countryOptions = []; }
        if (!$countryOptions) { $countryOptions = ['AT'=>'Österreich','DE'=>'Deutschland','SI'=>'Slowenien','IT'=>'Italien','HU'=>'Ungarn','CZ'=>'Tschechien','SK'=>'Slowakei']; }
        $countrySelectHtml = static function(string $name, string $selected = 'AT') use ($countryOptions): string {
            $selected = strtoupper(trim($selected !== '' ? $selected : 'AT'));
            $html = '<select class="uk-select js-country-select" data-country-select="1" name="'.e($name).'">';
            foreach ($countryOptions as $code=>$label) {
                $code = strtoupper((string)$code);
                $html .= '<option value="'.e($code).'"'.selected($selected, $code).'>'.e((string)$label).'</option>';
            }
            return $html.'</select>';
        };
        $countryOptionsJs = '';
        foreach ($countryOptions as $code=>$label) { $code = strtoupper((string)$code); $countryOptionsJs .= '<option value="'.e($code).'"'.($code === 'AT' ? ' selected' : '').'>'.e((string)$label).'</option>'; }
        $typeSelectHtml = static function(string $selected = 'ltl'): string {
            $selected = strtolower(trim($selected));
            if (in_array($selected, ['stueckgut','stückgut','sg'], true)) { $selected = 'piecegut'; }
            if (!in_array($selected, ['ltl','piecegut','ftl','other'], true)) { $selected = 'ltl'; }
            $html = '<select class="uk-select js-spot-type" name="spot_type[]">';
            foreach (['ltl'=>'LTL', 'piecegut'=>'Stückgut', 'ftl'=>'FTL', 'other'=>'Sonstige'] as $code=>$label) {
                $html .= '<option value="'.e($code).'"'.selected($selected, $code).'>'.e($label).'</option>';
            }
            return $html.'</select>';
        };
        $spotDirectHint = 'Frachtkosten SPOT. Werte werden entweder direkt in der Spot-Matrix erfasst oder aus einer beantworteten Schnell-Preisanfrage übernommen. Neue Preisanfragen werden ausschließlich unter Angebote → Preisanfragen erstellt.';
        if (isset($_GET['spot_takeover_error']) && (string)$_GET['spot_takeover_error'] === 'not_ready') { echo '<div class="uk-width-1-1"><div class="uk-alert-warning" uk-alert>Diese Preisanfrage kann noch nicht übernommen werden, weil keine verwertbaren Transport- oder Positionsdaten vorhanden sind.</div></div>'; }
        if (isset($_GET['spot_takeover_error']) && (string)$_GET['spot_takeover_error'] === 'no_selection') { echo '<div class="uk-width-1-1"><div class="uk-alert-warning" uk-alert>Bitte zuerst eine Preisanfrage auswählen.</div></div>'; }
        if (isset($_GET['spot_takeover_error']) && (string)$_GET['spot_takeover_error'] === 'missing') { echo '<div class="uk-width-1-1"><div class="uk-alert-danger" uk-alert>Die ausgewählte Preisanfrage wurde nicht gefunden oder ist nicht mehr verfügbar.</div></div>'; }
        if (isset($_GET['spot_takeover_error']) && (string)$_GET['spot_takeover_error'] === 'block_missing') { echo '<div class="uk-width-1-1"><div class="uk-alert-danger" uk-alert>Der Ziel-Baustein wurde nicht gefunden. Bitte das Angebot neu öffnen und den Frachtkosten-SPOT-Baustein erneut bearbeiten.</div></div>'; }
        if (isset($_GET['spot_takeover_error']) && (string)$_GET['spot_takeover_error'] === 'invalid_target') { echo '<div class="uk-width-1-1"><div class="uk-alert-danger" uk-alert>Die Übernahme konnte nicht ausgeführt werden, weil Angebot oder Baustein-ID fehlen.</div></div>'; }
        if (isset($_GET['spot_takeover_error']) && (string)$_GET['spot_takeover_error'] === 'failed') { echo '<div class="uk-width-1-1"><div class="uk-alert-danger" uk-alert>Die Preisanfrage konnte technisch nicht übernommen werden. Bitte erneut speichern oder die Preisanfrage öffnen und prüfen.</div></div>'; }
        if (isset($_GET['spot_request_taken'])) { echo '<div class="uk-width-1-1"><div class="uk-alert-success" uk-alert>Preisanfrage #'.(int)$_GET['spot_request_taken'].' wurde in diesen Spot-Baustein übernommen.</div></div>'; }
        echo '<div class="uk-width-1-1"><section class="wc-section" data-spot-direct-section><header class="wc-section__header"><div class="wc-section__heading"><div class="uk-flex uk-flex-middle"><h3 class="wc-section__title">Direkte Eingabe der Tagespreis-Werte</h3><span class="uk-margin-small-left" data-spot-direct-info role="img" tabindex="0" aria-label="Hinweis zur Tagespreis-Direkteingabe" title="'.e($spotDirectHint).'" uk-icon="info" uk-tooltip></span></div><p class="wc-section__subtitle">Für manuell erfasste Tagespreise: Art, Relation und Angebotszeilen direkt pflegen. Für disponierte Tagespreise bitte unten eine beantwortete Preisanfrage übernehmen.</p></div></header><div class="wc-section__body"><div class="uk-grid-small" uk-grid>';
        echo '<div class="uk-width-1-4@m"><label>Leistungsdatum von</label><input class="uk-input" type="date" name="spot_service_date_from" value="'.e((string)($blockData['spot_service_date_from'] ?? '')).'"></div>';
        echo '<div class="uk-width-1-4@m"><label>Leistungsdatum bis</label><input class="uk-input" type="date" name="spot_service_date_to" value="'.e((string)($blockData['spot_service_date_to'] ?? '')).'"></div>';
        echo '<div class="uk-width-1-4@m"><label>Laufzeit</label><input class="uk-input" name="spot_transit_time" value="'.e((string)($blockData['spot_transit_time'] ?? '')).'" placeholder="z.B. 24/48h oder 1–2 Werktage"></div>';
        echo '<div class="uk-width-1-4@m"><label>Beschreibung zum Leistungszeitraum</label><input class="uk-input" name="spot_service_description" value="'.e((string)($blockData['spot_service_description'] ?? '')).'" placeholder="z.B. Gültig für Verladungen im genannten Zeitraum"></div>';
        $spotPdfPriceSettings = \App\Services\OfferFreightSpotService::pdfPriceSettings($blockData);
        $spotPdfTotalSettings = \App\Services\OfferFreightSpotService::pdfTotalSettings($blockData);
        echo '<div class="uk-width-1-1"><input type="hidden" name="spot_pdf_price_settings_present" value="1"><input type="hidden" name="spot_pdf_total_settings_present" value="1"><div class="w-soft" style="padding:16px;border-radius:14px"><div class="uk-margin-small-bottom"><strong>PDF-Preisausgabe</strong><div class="w-small w-muted">Einzelpreise und Gesamtpreise werden für Stückgut/LTL und FTL vollständig getrennt gesteuert.</div></div><div class="uk-grid-small uk-child-width-1-2@m" uk-grid>';
        echo '<div><label class="uk-flex uk-flex-top" style="gap:10px;cursor:pointer"><input class="uk-checkbox uk-margin-small-top" type="checkbox" name="spot_show_ltl_unit_prices_pdf" value="1"'.checked(!empty($spotPdfPriceSettings['ltl'])).'><span><strong>Einzelpreise für Stückgut / LTL</strong><span class="w-small w-muted uk-display-block">Ergänzt je Lademittelposition die Spalte „Einzelpreis“.</span></span></label></div>';
        echo '<div><label class="uk-flex uk-flex-top" style="gap:10px;cursor:pointer"><input class="uk-checkbox uk-margin-small-top" type="checkbox" name="spot_show_ftl_unit_prices_pdf" value="1"'.checked(!empty($spotPdfPriceSettings['ftl'])).'><span><strong>Einzelpreise für FTL</strong><span class="w-small w-muted uk-display-block">Zeigt den erfassten FTL-Positionspreis als Einzelpreis.</span></span></label></div>';
        echo '<div><label class="uk-flex uk-flex-top" style="gap:10px;cursor:pointer"><input class="uk-checkbox uk-margin-small-top" type="checkbox" name="spot_show_ltl_total_price_pdf" value="1"'.checked(!empty($spotPdfTotalSettings['ltl'])).'><span><strong>Gesamtpreis Stückgut / LTL</strong><span class="w-small w-muted uk-display-block">Gibt die Summe aller Stückgut-/LTL-Positionen im PDF aus.</span></span></label></div>';
        echo '<div><label class="uk-flex uk-flex-top" style="gap:10px;cursor:pointer"><input class="uk-checkbox uk-margin-small-top" type="checkbox" name="spot_show_ftl_total_price_pdf" value="1"'.checked(!empty($spotPdfTotalSettings['ftl'])).'><span><strong>Gesamtpreis FTL</strong><span class="w-small w-muted uk-display-block">Gibt die Summe aus FTL-Anzahl × Einzelpreis im PDF aus.</span></span></label></div>';
        echo '</div></div></div>';
        echo '<div class="uk-width-1-1"><label>Einleitender Text vor der Spot-Matrix</label><textarea class="uk-textarea js-offer-block-content" rows="4" name="content">'.e($block['content']).'</textarea></div>';
        echo '</div></div></section></div>';
        echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default w-card"><div class="uk-card-body"><h3 class="w-section-title uk-margin-remove">Spot-Angebotswerte</h3><p class="w-card-subtitle uk-margin-small-top">Die direkte Eingabe folgt derselben Struktur wie die Schnell-Preisanfrage: <strong>LTL-/Stückgut-Relation / Länderbereich</strong> mit mehreren Positionen oder <strong>FTL-Relation</strong>. Beim Speichern werden daraus die PDF-/Angebotszeilen erzeugt.</p></div></div></div>';
        $ltlGroups = \App\Services\OfferFreightSpotService::ltlGroups($spotRows);
        $ftlRows = \App\Services\OfferFreightSpotService::ftlRows($spotRows);
        $otherRows = \App\Services\OfferFreightSpotService::otherRows($spotRows);
        $loadingUnitSelect = static function(string $name, string $selected = '') use ($loadingUnits): string {
            $selected = trim($selected);
            $selectedLabel = $selected !== '' ? (string)($loadingUnits[$selected] ?? $selected) : 'Lademittel wählen';
            return '<select class="uk-select js-spot-lazy-options" data-spot-options="loading-unit" data-selected="'.e($selected).'" name="'.e($name).'">'
                .'<option value="'.e($selected).'" selected>'.e($selectedLabel).'</option></select>';
        };
        echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default uk-card-body w-card w-spot-transport-card"><div class="w-actionbar uk-margin-remove"><div><div class="w-small w-muted">Tagespreis · Transportart</div><h3 class="w-section-title uk-margin-remove">Stückgut / LTL</h3><p class="w-card-subtitle uk-margin-small-top">Relationen mit mehreren Absendern, Empfängern und Lademittelpositionen erfassen.</p></div><button type="button" class="uk-button uk-button-default" id="addSpotLtlRelation"><span uk-icon="plus"></span> Relation hinzufügen</button></div><input type="hidden" name="spot_ltl_relations_marker" value="1"><div id="spotLtlRelations" class="uk-margin-small-top"><div class="w-empty js-spot-ltl-empty"'.($ltlGroups ? ' style="display:none"' : '').'>Noch keine Stückgut-/LTL-Relation vorhanden. Über „Relation hinzufügen“ wird die erste Relation angelegt.</div>';
        echo '<style>#spotLtlRelations .js-ltl-position input[name*="[height_cm]"],#spotLtlRelations .js-ltl-position input[name*="[weight_kg]"]{min-width:135px}</style>';
        foreach ($ltlGroups as $ri => $group) {
            echo '<div class="uk-card uk-card-default uk-card-body uk-margin-small-top js-spot-ltl-relation w-spot-relation-card" data-rel-index="'.(int)$ri.'"><div class="w-spot-relation-head"><div><div class="w-small w-muted">Stückgut / LTL</div><h4 class="uk-margin-remove js-spot-relation-title">Relation '.((int)$ri + 1).'</h4></div><div class="w-actions"><button type="button" class="uk-button uk-button-default uk-button-small js-duplicate-ltl-relation"><span uk-icon="copy"></span> Relation duplizieren</button><button type="button" class="uk-button uk-button-default uk-button-small js-remove-ltl-relation">× Relation entfernen</button></div></div><div class="uk-grid-small uk-margin-small-top" uk-grid>';
            $groupSpotType = \App\Services\SpotPriceRequestService::typeNormalize((string)($group['spot_type'] ?? 'ltl'));
            if ($groupSpotType === 'ftl') { $groupSpotType = 'ltl'; }
            echo '<div class="uk-width-1-5@m"><label>Art</label><select class="uk-select" name="spot_ltl_relations['.(int)$ri.'][spot_type]"><option value="ltl"'.selected($groupSpotType, 'ltl').'>LTL</option><option value="piecegut"'.selected($groupSpotType, 'piecegut').'>Stückgut</option></select></div>';
            echo \App\Services\SpotPriceRequestRenderer::stopsEditorHtml('spot_ltl_relations['.(int)$ri.']', 'sender', \App\Services\SpotPriceRequestService::relationStops($group, 'sender', true), true);
            echo \App\Services\SpotPriceRequestRenderer::stopsEditorHtml('spot_ltl_relations['.(int)$ri.']', 'recipient', \App\Services\SpotPriceRequestService::relationStops($group, 'recipient', true), true);
            echo '<div class="uk-width-1-1"><div class="uk-grid-small uk-child-width-auto uk-flex-middle" uk-grid>';
            foreach ([['adr','ADR'],['b2c','B2C'],['aviso','Aviso'],['tail_lift','Ladebordwand'],['pallet_exchange','Palettentausch']] as $flag) { $checked = \App\Services\OfferFreightSpotService::boolValue($group[$flag[0]] ?? '0') ? ' checked' : ''; echo '<label><input class="uk-checkbox" type="checkbox" name="spot_ltl_relations['.(int)$ri.']['.$flag[0].']" value="1"'.$checked.'> '.e($flag[1]).'</label>'; }
            $relationPriceMode = in_array((string)($group['price_mode'] ?? 'positions'), ['positions','total'], true) ? (string)$group['price_mode'] : 'positions';
            $relationTotalPrice = (string)($group['total_price'] ?? '');
            $relationWeightMode = in_array((string)($group['weight_mode'] ?? 'positions'), ['positions','total'], true) ? (string)$group['weight_mode'] : 'positions';
            $relationTotalWeightKg = (string)($group['total_weight_kg'] ?? '');
            echo '</div></div></div><div class="w-soft uk-margin-small-top js-ltl-price-box" style="padding:14px;border-radius:12px"><div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-1-3@m"><label>Preiseingabe</label><select class="uk-select js-ltl-price-mode" name="spot_ltl_relations['.(int)$ri.'][price_mode]"><option value="positions"'.selected($relationPriceMode, 'positions').'>Preise je Position</option><option value="total"'.selected($relationPriceMode, 'total').'>Gesamtpreis der Relation</option></select></div><div class="uk-width-1-3@m"><label>Gesamtpreis der Relation</label><input class="uk-input uk-text-right js-ltl-total-price" name="spot_ltl_relations['.(int)$ri.'][total_price]" value="'.e($relationTotalPrice).'" placeholder="0,00"></div><div class="uk-width-1-3@m"><div class="w-small w-muted js-ltl-price-summary">Der Gesamtpreis wird nach der Anzahl der Paletten/Lademittel gewichtet.</div></div></div></div><div class="w-soft uk-margin-small-top js-ltl-weight-box" style="padding:14px;border-radius:12px"><div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-1-3@m"><label>Gewichtseingabe</label><select class="uk-select js-ltl-weight-mode" name="spot_ltl_relations['.(int)$ri.'][weight_mode]"><option value="positions"'.selected($relationWeightMode, 'positions').'>Gewicht je Position</option><option value="total"'.selected($relationWeightMode, 'total').'>Gesamtgewicht der Relation</option></select></div><div class="uk-width-1-3@m"><label>Gesamtgewicht der Relation (kg)</label><input class="uk-input uk-text-right js-ltl-total-weight" name="spot_ltl_relations['.(int)$ri.'][total_weight_kg]" value="'.e($relationTotalWeightKg).'" placeholder="0,00"></div><div class="uk-width-1-3@m"><div class="w-small w-muted js-ltl-weight-summary">Das Gesamtgewicht wird proportional nach der Anzahl verteilt.</div></div></div></div><div class="uk-overflow-auto uk-margin-small-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th style="width:90px">Anzahl</th><th style="min-width:240px">Lademittel</th><th style="width:145px">Abmessungen</th><th style="width:120px">Höhe</th><th style="width:120px">Gewicht</th><th style="min-width:220px">Beschreibung</th><th style="width:150px">Preis je Palette</th><th style="width:55px"></th></tr></thead><tbody class="js-ltl-positions">';
            foreach ((array)($group['positions'] ?? []) as $pi => $pos) {
                $price = (string)($pos['price'] ?? '');
                echo '<tr class="js-ltl-position"><td><input class="uk-input" name="spot_ltl_relations['.(int)$ri.'][positions]['.(int)$pi.'][quantity]" value="'.e((string)($pos['quantity'] ?? '1')).'"></td><td>'.$loadingUnitSelect('spot_ltl_relations['.(int)$ri.'][positions]['.(int)$pi.'][loading_unit_code]', (string)($pos['loading_unit_code'] ?? '')).'</td><td><input class="uk-input" name="spot_ltl_relations['.(int)$ri.'][positions]['.(int)$pi.'][dimensions]" value="'.e((string)($pos['dimensions'] ?? '')).'"></td><td><input class="uk-input uk-text-right" type="number" step="0.01" min="0" name="spot_ltl_relations['.(int)$ri.'][positions]['.(int)$pi.'][height_cm]" value="'.e((string)($pos['pallet_height_cm'] ?? '')).'" placeholder="cm"></td><td><input class="uk-input uk-text-right" type="number" step="0.01" min="0" name="spot_ltl_relations['.(int)$ri.'][positions]['.(int)$pi.'][weight_kg]" value="'.e((string)($pos['weight_kg'] ?? '')).'" placeholder="kg"></td><td><input class="uk-input" name="spot_ltl_relations['.(int)$ri.'][positions]['.(int)$pi.'][description]" value="'.e((string)($pos['description'] ?? '')).'" placeholder="Hinweis"></td><td><input class="uk-input uk-text-right js-spot-unit-price" name="spot_ltl_relations['.(int)$ri.'][positions]['.(int)$pi.'][price]" value="'.e($price).'" placeholder="0,00"></td><td><button type="button" class="uk-button uk-button-default uk-button-small js-remove-ltl-position">×</button></td></tr>';
            }
            echo '</tbody></table></div><button type="button" class="uk-button uk-button-default uk-button-small js-add-ltl-position"><span uk-icon="plus"></span> Position hinzufügen</button></div>';
        }
        echo '</div></div></div>';
        echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default uk-card-body w-card w-spot-transport-card"><div class="w-actionbar uk-margin-remove"><div><div class="w-small w-muted">Tagespreis · Transportart</div><h3 class="w-section-title uk-margin-remove">FTL</h3><p class="w-card-subtitle uk-margin-small-top">Relationen mit mehreren Absendern, Empfängern sowie Trailer- und Beladungsdaten erfassen.</p></div><button type="button" class="uk-button uk-button-default" id="addSpotFtlRelation"><span uk-icon="plus"></span> Relation hinzufügen</button></div><input type="hidden" name="spot_ftl_relations_marker" value="1"><div id="spotFtlRelations" class="uk-margin-small-top"><div class="w-empty js-spot-ftl-empty"'.($ftlRows ? ' style="display:none"' : '').'>Noch keine FTL-Relation vorhanden. Über „Relation hinzufügen“ wird die erste Relation angelegt.</div>';
        foreach ($ftlRows as $fi => $row) {
            echo '<div class="uk-card uk-card-default uk-card-body uk-margin-small-top js-spot-ftl-relation w-spot-relation-card" data-rel-index="'.(int)$fi.'"><div class="w-spot-relation-head"><div><div class="w-small w-muted">FTL</div><h4 class="uk-margin-remove js-spot-relation-title">Relation '.((int)$fi + 1).'</h4></div><div class="w-actions"><button type="button" class="uk-button uk-button-default uk-button-small js-duplicate-ftl-relation"><span uk-icon="copy"></span> Relation duplizieren</button><button type="button" class="uk-button uk-button-default uk-button-small js-remove-ftl-relation">× Relation entfernen</button></div></div><div class="uk-grid-small uk-margin-small-top" uk-grid>';
            echo \App\Services\SpotPriceRequestRenderer::stopsEditorHtml('spot_ftl_relations['.(int)$fi.']', 'sender', \App\Services\SpotPriceRequestService::relationStops($row, 'sender', true), true);
            echo \App\Services\SpotPriceRequestRenderer::stopsEditorHtml('spot_ftl_relations['.(int)$fi.']', 'recipient', \App\Services\SpotPriceRequestService::relationStops($row, 'recipient', true), true);
            $ftlLoadingType = wenzel_ftl_loading_type_normalize((string)($row['loading_type'] ?? 'side'));
            echo '<div class="uk-width-1-6@m"><label>Anzahl</label><input class="uk-input" name="spot_ftl_relations['.(int)$fi.'][quantity]" value="'.e((string)($row['quantity'] ?? '1')).'"></div><div class="uk-width-1-3@m"><label>Trailer</label><input class="uk-input" name="spot_ftl_relations['.(int)$fi.'][trailer]" value="'.e((string)($row['loading_unit_label'] ?? 'Standard-Planentrailer')).'"></div><div class="uk-width-1-4@m"><label>Beladung</label><select class="uk-select js-ftl-loading-type" name="spot_ftl_relations['.(int)$fi.'][loading_type]"><option value="define"'.selected($ftlLoadingType, 'define').'>Bitte definieren</option><option value="side"'.selected($ftlLoadingType, 'side').'>seitliche Beladung</option><option value="rear"'.selected($ftlLoadingType, 'rear').'>Heckbeladung</option><option value="side_rear"'.selected($ftlLoadingType, 'side_rear').'>Seiten- und Heckbeladung möglich</option><option value="crane"'.selected($ftlLoadingType, 'crane').'>Kranbeladung</option><option value="other"'.selected($ftlLoadingType, 'other').'>Sonstiges</option></select></div><div class="uk-width-1-4@m"><label>Positionspreis</label><input class="uk-input uk-text-right js-spot-unit-price" name="spot_ftl_relations['.(int)$fi.'][price]" value="'.e((string)($row['price'] ?? '')).'" placeholder="0,00"></div><div class="uk-width-1-1 js-ftl-loading-other"'.($ftlLoadingType === 'other' ? '' : ' hidden').'><label>Beladung – Beschreibung</label><input class="uk-input" name="spot_ftl_relations['.(int)$fi.'][loading_type_other]" value="'.e((string)($row['loading_type_other'] ?? '')).'" placeholder="Beladungsart beschreiben"></div><div class="uk-width-1-1"><label>Beschreibung</label><input class="uk-input" name="spot_ftl_relations['.(int)$fi.'][description]" value="'.e((string)($row['description'] ?? '')).'"></div>';
            echo '<div class="uk-width-1-1"><div class="uk-grid-small uk-child-width-auto uk-flex-middle" uk-grid>'; foreach ([['adr','ADR'],['b2c','B2C'],['aviso','Aviso'],['pallet_exchange','Lademitteltausch']] as $flag) { $checked = \App\Services\OfferFreightSpotService::boolValue($row[$flag[0]] ?? '0') ? ' checked' : ''; echo '<label><input class="uk-checkbox" type="checkbox" name="spot_ftl_relations['.(int)$fi.']['.$flag[0].']" value="1"'.$checked.'> '.e($flag[1]).'</label>'; } echo '</div></div>';
            echo '</div></div>';
        }
        echo '</div></div></div>';
        echo '<div class="uk-width-1-1"><label>Ausleitender Text nach der Spot-Matrix</label><textarea class="uk-textarea" rows="4" name="post_content">'.e((string)($blockData['post_content'] ?? '')).'</textarea></div>';
        $optionsHtml = '<option value="">Lademittel wählen</option>';
        foreach ($loadingUnits as $code=>$label) { $optionsHtml .= '<option value="'.e((string)$code).'">'.e((string)$label).'</option>'; }
        $spotLoadingUnitOptionsJson = json_encode($optionsHtml, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $spotCountryOptionsJson = json_encode($countryOptionsJs, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        echo <<<HTML
<script>(function(){
  const luOpts={$spotLoadingUnitOptionsJson};
  const countryOpts={$spotCountryOptionsJson};
  function hydrateSpotOptions(root){
    root=root||document;
    root.querySelectorAll('select.js-spot-lazy-options').forEach(function(sel){
      if(sel.dataset.spotOptionsHydrated==='1')return;
      var selected=String(sel.dataset.selected||sel.value||'');
      sel.innerHTML=sel.dataset.spotOptions==='country'?countryOpts:luOpts;
      if(selected!==''){sel.value=selected;}
      sel.dataset.spotOptionsHydrated='1';
    });
  }
  hydrateSpotOptions(document);
  const ltlWrap=document.getElementById("spotLtlRelations");
  const ftlWrap=document.getElementById("spotFtlRelations");
  function updateEmptyStates(){
    if(ltlWrap){const empty=ltlWrap.querySelector(".js-spot-ltl-empty"); if(empty)empty.style.display=ltlWrap.querySelector(".js-spot-ltl-relation")?"none":"block";}
    if(ftlWrap){const empty=ftlWrap.querySelector(".js-spot-ftl-empty"); if(empty)empty.style.display=ftlWrap.querySelector(".js-spot-ftl-relation")?"none":"block";}
  }
  function escAttr(value){return String(value||"").replace(/&/g,"&amp;").replace(/"/g,"&quot;").replace(/</g,"&lt;").replace(/>/g,"&gt;");}
  function notifySpot(message,status){
    if(window.UIkit&&window.UIkit.notification){window.UIkit.notification({message:message,status:status||"primary",pos:"top-right"});}
    else { window.alert(message); }
  }
  function selectedCustomerId(){
    const offerCustomer=document.getElementById("spotOfferCustomerId");
    return offerCustomer&&offerCustomer.value?offerCustomer.value:"";
  }
  function closeAddressMenus(){
    document.querySelectorAll(".js-spot-address-choice-menu").forEach(function(el){el.remove();});
  }
  function setStopField(row,key,value){
    const el=row&&row.querySelector('[name$="['+key+']"]');
    if(!el)return;
    if(el.tagName==="SELECT"&&value&&![...el.options].some(function(o){return o.value===value;})){
      const opt=document.createElement("option"); opt.value=value; opt.textContent=value; el.appendChild(opt);
    }
    el.value=value||"";
    el.dispatchEvent(new Event("change",{bubbles:true}));
  }
  function fillStopFromAddress(editor,address){
    const rel=editor&&editor.closest(".js-spot-ltl-relation,.js-spot-ftl-relation");
    const body=editor&&editor.querySelector(".js-spot-stops");
    let row=body&&body.querySelector(".js-spot-stop");
    const tpl=editor&&editor.querySelector(".js-spot-stop-template");
    if(!row&&body&&tpl){
      body.insertAdjacentHTML("beforeend",tpl.innerHTML.replace(/__STOP_INDEX__/g,"0"));
      row=body.querySelector(".js-spot-stop");
    }
    if(!row)return false;
    setStopField(row,"name",address.name||"");
    setStopField(row,"street",address.street||"");
    setStopField(row,"country",address.country||"AT");
    setStopField(row,"zip",address.zip||"");
    setStopField(row,"city",address.city||"");
    renumberStopEditors(rel);
    return true;
  }
  function addressTitle(address){return [address.label||"Kundenadresse",address.type_label||""].filter(Boolean).join(" · ");}
  function addressSubline(address){return address.subline||[address.street||"",[(address.country||""),(address.zip||""),(address.city||"")].filter(Boolean).join(" ")].filter(Boolean).join(", ");}
  function showAddressChoices(btn,editor,addresses){
    closeAddressMenus();
    const menu=document.createElement("div");
    menu.className="js-spot-address-choice-menu";
    menu.style.cssText="position:absolute;z-index:80;min-width:320px;max-width:min(460px,calc(100vw - 32px));background:#fff;border:1px solid #dfe5ed;border-radius:10px;box-shadow:0 18px 42px rgba(17,20,41,.16);padding:6px;";
    const rect=btn.getBoundingClientRect();
    menu.style.left=Math.max(12,Math.min(rect.left,window.innerWidth-480))+"px";
    menu.style.top=(rect.bottom+window.scrollY+6)+"px";
    addresses.forEach(function(address){
      const choice=document.createElement("button");
      choice.type="button";
      choice.className="uk-button uk-button-text";
      choice.style.cssText="display:block;width:100%;text-align:left;padding:9px 10px;border-radius:8px;color:#111429;text-transform:none;line-height:1.3;";
      const strong=document.createElement("strong"); strong.style.display="block"; strong.textContent=addressTitle(address);
      const small=document.createElement("span"); small.style.cssText="display:block;color:#667085;font-size:.82rem;margin-top:2px;"; small.textContent=addressSubline(address);
      choice.appendChild(strong); choice.appendChild(small);
      if(address.address_quality_warning){const warn=document.createElement("span"); warn.style.cssText="display:block;color:#9a5a00;font-size:.82rem;font-weight:800;margin-top:3px;"; warn.textContent=address.address_quality_warning; choice.appendChild(warn);}
      choice.onclick=function(){if(address.address_quality_warning){notifySpot(address.address_quality_warning,"warning");} if(fillStopFromAddress(editor,address)){notifySpot("Adresse aus Kundenstammdaten geladen.","success");} closeAddressMenus();};
      menu.appendChild(choice);
    });
    document.body.appendChild(menu);
  }
  function loadCustomerAddress(btn){
    const cid=selectedCustomerId();
    if(!cid){notifySpot("Für dieses Angebot ist kein Kunde gesetzt.","warning");return;}
    const editor=btn.closest(".w-spot-stop-editor");
    const old=btn.innerHTML;
    btn.disabled=true; btn.innerHTML='<span uk-spinner="ratio: .6"></span> Laden';
    fetch("/admin/offers/price-requests/customer-master-address?"+new URLSearchParams({customer_id:cid}),{credentials:"same-origin",headers:{Accept:"application/json"}})
      .then(function(r){return r.json().catch(function(){return {ok:false,message:"Antwort konnte nicht gelesen werden."};});})
      .then(function(data){
        if(!data.ok){throw new Error(data.message||"Kundenadresse konnte nicht geladen werden.");}
        const addresses=Array.isArray(data.addresses)?data.addresses:[data.address].filter(Boolean);
        if(addresses.length>1){showAddressChoices(btn,editor,addresses);}
        else if(fillStopFromAddress(editor,addresses[0]||{})){notifySpot("Adresse aus Kundenstammdaten geladen.","success");}
      })
      .catch(function(err){notifySpot(err.message||"Kundenadresse konnte nicht geladen werden.","danger");})
      .finally(function(){btn.disabled=false; btn.innerHTML=old;});
  }
  function stopRowHtml(prefix,idx,side,stopIdx,country,zip){
    const base=prefix+"["+idx+"]["+side+"_stops]["+stopIdx+"]";
    const options=countryOpts.replace(/ selected/g,"").replace('value=\"'+escAttr(country||"AT")+'\"','value=\"'+escAttr(country||"AT")+'\" selected');
    return "<div class=\"js-spot-stop uk-card uk-card-default uk-card-body uk-padding-small\" style=\"border-radius:12px\"><div class=\"uk-grid-small uk-flex-bottom\" uk-grid><div class=\"uk-width-1-4@m\"><label>Bezeichnung / Firma</label><input class=\"uk-input\" name=\""+base+"[name]\" placeholder=\"optional\"></div><div class=\"uk-width-1-4@m\"><label>Straße</label><input class=\"uk-input\" name=\""+base+"[street]\" placeholder=\"optional\"></div><div class=\"uk-width-1-6@m\"><label>Land</label><select class=\"uk-select js-country-select\" data-country-select=\"1\" name=\""+base+"[country]\">"+options+"</select></div><div class=\"uk-width-1-6@m\"><label>PLZ</label><input class=\"uk-input\" name=\""+base+"[zip]\" value=\""+escAttr(zip||"")+"\" placeholder=\"PLZ\"></div><div class=\"uk-width-expand@m\"><label>Ort</label><input class=\"uk-input\" name=\""+base+"[city]\" placeholder=\"Ort\"></div><div class=\"uk-width-auto@m\"><button type=\"button\" class=\"uk-button uk-button-default js-spot-stop-remove\">×</button></div></div></div>";
  }
  function stopEditorHtml(prefix,idx,side,country,zip){
    const title=side==="sender"?"Absender / Abholstellen":"Empfänger / Zustellstellen";
    const button=side==="sender"?"Absender hinzufügen":"Empfänger hinzufügen";
    const loadLabel=side==="sender"?"Absender auswählen":"Empfänger auswählen";
    return "<div class=\"uk-width-1-1\"><div class=\"uk-card uk-card-muted uk-card-body uk-padding-small w-spot-stop-editor\" data-stop-side=\""+side+"\"><div class=\"uk-flex uk-flex-between uk-flex-middle uk-flex-wrap\" style=\"gap:8px\"><div><strong>"+title+"</strong><div class=\"w-small w-muted\">Mehrere Adressen innerhalb derselben Relation möglich.</div></div><div class=\"uk-flex uk-flex-wrap\" style=\"gap:6px\"><button type=\"button\" class=\"uk-button uk-button-default uk-button-small js-spot-load-customer-address\" data-stop-side=\""+side+"\"><span uk-icon=\"database\"></span> "+loadLabel+"</button><button type=\"button\" class=\"uk-button uk-button-default uk-button-small js-spot-stop-add\"><span uk-icon=\"plus\"></span> "+button+"</button></div></div><div class=\"js-spot-stops uk-margin-small-top\" style=\"display:grid;gap:8px\">"+stopRowHtml(prefix,idx,side,0,country,zip)+"</div><template class=\"js-spot-stop-template\">"+stopRowHtml(prefix,idx,side,"__STOP_INDEX__","AT","")+"</template></div></div>";
  }
  function renumberStopEditors(rel){
    if(!rel)return;
    rel.querySelectorAll(".w-spot-stop-editor").forEach(function(editor){
      const side=editor.dataset.stopSide==="recipient"?"recipient":"sender";
      editor.querySelectorAll(".js-spot-stop").forEach(function(row,stopIdx){row.querySelectorAll("input,select,textarea").forEach(function(el){if(el.name){el.name=el.name.replace(new RegExp("\\["+side+"_stops\\]\\[[^\\]]+\\]"),"["+side+"_stops]["+stopIdx+"]");}});});
      const tpl=editor.querySelector(".js-spot-stop-template"); if(tpl){tpl.innerHTML=tpl.innerHTML.replace(new RegExp("\\["+side+"_stops\\]\\[[^\\]]+\\]","g"),"["+side+"_stops][__STOP_INDEX__]");}
    });
  }
  function bindStopEditors(rel,prefix,idx){
    if(!rel)return;
    ["sender","recipient"].forEach(function(side){
      if(!rel.querySelector('.w-spot-stop-editor[data-stop-side="'+side+'"]')){
        const country=rel.querySelector('[name="'+prefix+'['+idx+']['+side+'_country]"]');
        const zip=rel.querySelector('[name="'+prefix+'['+idx+']['+side+'_zip]"]');
        const grid=(country||zip)&&((country||zip).closest("[uk-grid]"));
        if(grid){
          const holder=document.createElement("div"); holder.innerHTML=stopEditorHtml(prefix,idx,side,country?country.value:"AT",zip?zip.value:"");
          const node=holder.firstElementChild;
          const senderHolder=grid.querySelector('.w-spot-stop-editor[data-stop-side="sender"]')?.closest('.uk-width-1-1');
          if(side==="recipient"&&senderHolder){senderHolder.insertAdjacentElement("afterend",node);}else{grid.insertBefore(node,grid.firstChild);}
          if(country&&country.parentElement)country.parentElement.remove(); if(zip&&zip.parentElement)zip.parentElement.remove();
        }
      }
    });
    rel.querySelectorAll(".w-spot-stop-editor").forEach(function(editor){
      const load=editor.querySelector(".js-spot-load-customer-address"); if(load)load.onclick=function(){loadCustomerAddress(load);};
      const add=editor.querySelector(".js-spot-stop-add"); if(add)add.onclick=function(){const body=editor.querySelector(".js-spot-stops"),tpl=editor.querySelector(".js-spot-stop-template"); if(body&&tpl){body.insertAdjacentHTML("beforeend",tpl.innerHTML.replace(/__STOP_INDEX__/g,String(body.querySelectorAll(".js-spot-stop").length))); renumberStopEditors(rel); bindStopEditors(rel,prefix,Number(rel.dataset.relIndex||idx)); if(window.UIkit&&window.UIkit.update)window.UIkit.update(body);}};
      editor.querySelectorAll(".js-spot-stop-remove").forEach(function(btn){btn.onclick=function(){const body=editor.querySelector(".js-spot-stops"),row=btn.closest(".js-spot-stop"),rows=body?[...body.querySelectorAll(".js-spot-stop")]:[]; if(rows.length>1&&row){row.remove();}else if(row){row.querySelectorAll("input").forEach(i=>i.value="");row.querySelectorAll("select").forEach(s=>s.value="AT");}renumberStopEditors(rel);};});
    });
    renumberStopEditors(rel);
  }
  function renumberLtlRelation(rel,idx){
    if(!rel)return; rel.dataset.relIndex=String(idx);
    const title=rel.querySelector(".js-spot-relation-title"); if(title)title.textContent="Relation "+(idx+1);
    rel.querySelectorAll("input,select,textarea").forEach(function(el){if(el.name){el.name=el.name.replace(/spot_ltl_relations\[[^\]]+\]/,"spot_ltl_relations["+idx+"]");}});
    rel.querySelectorAll(".js-ltl-position").forEach(function(row,posIdx){row.querySelectorAll("input,select,textarea").forEach(function(el){if(el.name){el.name=el.name.replace(/\[positions\]\[[^\]]+\]/,"[positions]["+posIdx+"]");}});});
    rel.querySelectorAll(".js-spot-stop-template").forEach(function(tpl){tpl.innerHTML=tpl.innerHTML.replace(/spot_ltl_relations\[[^\]]+\]/g,"spot_ltl_relations["+idx+"]");});
    renumberStopEditors(rel);
  }
  function renumberAllLtl(){if(!ltlWrap)return; ltlWrap.querySelectorAll(".js-spot-ltl-relation").forEach(renumberLtlRelation); updateEmptyStates();}
  function renumberFtlRelation(rel,idx){if(!rel)return; rel.dataset.relIndex=String(idx); const title=rel.querySelector(".js-spot-relation-title"); if(title)title.textContent="Relation "+(idx+1); rel.querySelectorAll("input,select,textarea").forEach(function(el){if(el.name){el.name=el.name.replace(/spot_ftl_relations\[[^\]]+\]/,"spot_ftl_relations["+idx+"]");}}); rel.querySelectorAll(".js-spot-stop-template").forEach(function(tpl){tpl.innerHTML=tpl.innerHTML.replace(/spot_ftl_relations\[[^\]]+\]/g,"spot_ftl_relations["+idx+"]");}); renumberStopEditors(rel);}
  function renumberAllFtl(){if(!ftlWrap)return; ftlWrap.querySelectorAll(".js-spot-ftl-relation").forEach(renumberFtlRelation); updateEmptyStates();}
  function cloneRelationCard(rel){
    const copy=rel.cloneNode(true);
    const sourceFields=[...rel.querySelectorAll("input,select,textarea")];
    const copyFields=[...copy.querySelectorAll("input,select,textarea")];
    sourceFields.forEach(function(source,index){const target=copyFields[index];if(!target)return;if(source.type==="checkbox"||source.type==="radio")target.checked=source.checked;else target.value=source.value;});
    copy.querySelectorAll(".w-country-combobox").forEach(function(wrapper){const select=wrapper.querySelector("select");if(!select)return;delete select.dataset.countryEnhanced;select.classList.remove("w-country-original-select");wrapper.replaceWith(select);});
    rel.insertAdjacentElement("afterend",copy);
    hydrateSpotOptions(copy);
    if(window.UIkit&&window.UIkit.update)window.UIkit.update(copy);
    return copy;
  }
  function duplicateLtlRelation(rel){const copy=cloneRelationCard(rel);renumberAllLtl();bindLtl(copy);updateLtlRelationPrice(copy);updateLtlRelationWeight(copy);}
  function duplicateFtlRelation(rel){const copy=cloneRelationCard(rel);renumberAllFtl();bindFtl(copy);updateFtlLoadingOther(copy);}
  function spotNumber(value){const normalized=String(value||"").trim().replace(/\s/g,"").replace(/\.(?=\d{3}(?:\D|$))/g,"").replace(",","."); const number=parseFloat(normalized); return Number.isFinite(number)?number:0;}
  function spotPriceValue(value){if(!Number.isFinite(value))return ""; return value.toFixed(6).replace(/0+$/,"").replace(/\.$/,"").replace(".",",");}
  function ensureLtlPriceBox(rel){
    if(!rel)return;
    const tableWrap=rel.querySelector(".uk-overflow-auto"); if(!tableWrap)return;
    const idx=rel.dataset.relIndex||"0";
    if(!rel.querySelector(".js-ltl-price-box")){
      const box=document.createElement("div"); box.className="w-soft uk-margin-small-top js-ltl-price-box"; box.style.cssText="padding:14px;border-radius:12px";
      box.innerHTML='<div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-1-3@m"><label>Preiseingabe</label><select class="uk-select js-ltl-price-mode" name="spot_ltl_relations['+idx+'][price_mode]"><option value="positions">Preise je Position</option><option value="total">Gesamtpreis der Relation</option></select></div><div class="uk-width-1-3@m"><label>Gesamtpreis der Relation</label><input class="uk-input uk-text-right js-ltl-total-price" name="spot_ltl_relations['+idx+'][total_price]" placeholder="0,00"></div><div class="uk-width-1-3@m"><div class="w-small w-muted js-ltl-price-summary">Der Gesamtpreis wird nach der Anzahl der Paletten/Lademittel gewichtet.</div></div></div>';
      rel.insertBefore(box,tableWrap);
    }
    if(!rel.querySelector(".js-ltl-weight-box")){
      const weightBox=document.createElement("div"); weightBox.className="w-soft uk-margin-small-top js-ltl-weight-box"; weightBox.style.cssText="padding:14px;border-radius:12px";
      weightBox.innerHTML='<div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-1-3@m"><label>Gewichtseingabe</label><select class="uk-select js-ltl-weight-mode" name="spot_ltl_relations['+idx+'][weight_mode]"><option value="positions">Gewicht je Position</option><option value="total">Gesamtgewicht der Relation</option></select></div><div class="uk-width-1-3@m"><label>Gesamtgewicht der Relation (kg)</label><input class="uk-input uk-text-right js-ltl-total-weight" name="spot_ltl_relations['+idx+'][total_weight_kg]" placeholder="0,00"></div><div class="uk-width-1-3@m"><div class="w-small w-muted js-ltl-weight-summary">Das Gesamtgewicht wird proportional nach der Anzahl verteilt.</div></div></div>';
      rel.insertBefore(weightBox,tableWrap);
    }
    const priceHead=rel.querySelector(".js-ltl-positions")?.closest("table")?.querySelector("thead th:nth-last-child(2)"); if(priceHead)priceHead.textContent="Preis je Palette";
    if(window.UIkit&&window.UIkit.update)window.UIkit.update(rel);
  }
  function updateLtlRelationPrice(rel){
    if(!rel)return; const mode=rel.querySelector(".js-ltl-price-mode"); const totalInput=rel.querySelector(".js-ltl-total-price"); const summary=rel.querySelector(".js-ltl-price-summary");
    const rows=[...rel.querySelectorAll(".js-ltl-position")]; let totalQuantity=0; rows.forEach(function(row){const q=row.querySelector('[name*="[quantity]"]'); totalQuantity+=Math.max(spotNumber(q&&q.value),1);});
    const useTotal=mode&&mode.value==="total"; const total=spotNumber(totalInput&&totalInput.value); const unit=totalQuantity>0?total/totalQuantity:0;
    rows.forEach(function(row){const price=row.querySelector(".js-spot-unit-price"); if(!price)return; price.readOnly=!!useTotal; if(useTotal)price.value=total>0?spotPriceValue(unit):"";});
    if(totalInput)totalInput.disabled=!useTotal;
    if(summary){summary.textContent=useTotal?("Gesamtmenge: "+spotPriceValue(totalQuantity)+" · Preis je Palette/Lademittel: "+(total>0?spotPriceValue(unit)+" €":"—")):"Positionspreise werden je Zeile erfasst.";}
  }
  function updateLtlRelationWeight(rel){
    if(!rel)return; const mode=rel.querySelector(".js-ltl-weight-mode"); const totalInput=rel.querySelector(".js-ltl-total-weight"); const summary=rel.querySelector(".js-ltl-weight-summary");
    const rows=[...rel.querySelectorAll(".js-ltl-position")]; let totalQuantity=0; rows.forEach(function(row){const q=row.querySelector('[name*="[quantity]"]'); totalQuantity+=Math.max(spotNumber(q&&q.value),1);});
    const useTotal=mode&&mode.value==="total"; const total=spotNumber(totalInput&&totalInput.value); const perUnit=totalQuantity>0?total/totalQuantity:0;
    rows.forEach(function(row){const weight=row.querySelector('[name*="[weight_kg]"]'); const quantity=row.querySelector('[name*="[quantity]"]'); if(!weight)return; weight.readOnly=!!useTotal; if(useTotal)weight.value=total>0?spotPriceValue(perUnit*Math.max(spotNumber(quantity&&quantity.value),1)):"";});
    if(totalInput)totalInput.disabled=!useTotal;
    if(summary){summary.textContent=useTotal?("Gesamtmenge: "+spotPriceValue(totalQuantity)+" · Gewicht je Palette/Lademittel: "+(total>0?spotPriceValue(perUnit)+" kg":"—")):"Gewichte werden je Position erfasst.";}
  }
  function ensureLtlPalletExchange(rel){
    if(!rel||rel.querySelector('[name$="[pallet_exchange]"]'))return;
    const tailLift=rel.querySelector('[name$="[tail_lift]"]'); const tailLiftLabel=tailLift&&tailLift.closest("label"); if(!tailLiftLabel)return;
    const idx=rel.dataset.relIndex||"0"; const label=document.createElement("label");
    label.innerHTML='<input class="uk-checkbox" type="checkbox" name="spot_ltl_relations['+idx+'][pallet_exchange]" value="1"> Palettentausch';
    tailLiftLabel.insertAdjacentElement("afterend",label);
  }
  function bindPosition(row,rel){const quantity=row.querySelector('[name*="[quantity]"]'); if(quantity)quantity.addEventListener("input",function(){updateLtlRelationPrice(rel);updateLtlRelationWeight(rel);}); const b=row.querySelector(".js-remove-ltl-position"); if(b)b.onclick=function(){const body=rel.querySelector(".js-ltl-positions"); const rows=body?[...body.querySelectorAll(".js-ltl-position")]:[]; if(rows.length>1){row.remove(); renumberLtlRelation(rel, Number(rel.dataset.relIndex||0));} else {row.querySelectorAll("input").forEach(function(i){i.value=i.name.indexOf("quantity")!==-1?"1":"";}); row.querySelectorAll("select").forEach(function(s){s.value=""; s.dispatchEvent(new Event("change",{bubbles:true}));});} updateLtlRelationPrice(rel); updateLtlRelationWeight(rel);};}
  function bindLtl(rel){
    ensureLtlPalletExchange(rel);
    ensureLtlPriceBox(rel);
    bindStopEditors(rel,"spot_ltl_relations",Number(rel.dataset.relIndex||0));
    const priceMode=rel.querySelector(".js-ltl-price-mode"); if(priceMode)priceMode.addEventListener("change",function(){updateLtlRelationPrice(rel);});
    const totalPrice=rel.querySelector(".js-ltl-total-price"); if(totalPrice)totalPrice.addEventListener("input",function(){updateLtlRelationPrice(rel);});
    const weightMode=rel.querySelector(".js-ltl-weight-mode"); if(weightMode)weightMode.addEventListener("change",function(){updateLtlRelationWeight(rel);});
    const totalWeight=rel.querySelector(".js-ltl-total-weight"); if(totalWeight)totalWeight.addEventListener("input",function(){updateLtlRelationWeight(rel);});
    const removeRel=rel.querySelector(".js-remove-ltl-relation");
    if(removeRel)removeRel.onclick=function(){rel.remove(); renumberAllLtl();};
    const duplicateRel=rel.querySelector(".js-duplicate-ltl-relation");
    if(duplicateRel)duplicateRel.onclick=function(){duplicateLtlRelation(rel);};
    const add=rel.querySelector(".js-add-ltl-position");
    if(add)add.onclick=function(){const idx=rel.dataset.relIndex||0; const body=rel.querySelector(".js-ltl-positions"); if(!body)return; const i=body.querySelectorAll(".js-ltl-position").length; const tr=document.createElement("tr"); tr.className="js-ltl-position"; tr.innerHTML="<td><input class=\"uk-input\" name=\"spot_ltl_relations["+idx+"][positions]["+i+"][quantity]\" value=\"1\"></td><td><select class=\"uk-select\" name=\"spot_ltl_relations["+idx+"][positions]["+i+"][loading_unit_code]\">"+luOpts+"</select></td><td><input class=\"uk-input\" name=\"spot_ltl_relations["+idx+"][positions]["+i+"][dimensions]\"></td><td><input class=\"uk-input uk-text-right\" type=\"number\" step=\"0.01\" min=\"0\" name=\"spot_ltl_relations["+idx+"][positions]["+i+"][height_cm]\" placeholder=\"cm\"></td><td><input class=\"uk-input uk-text-right\" type=\"number\" step=\"0.01\" min=\"0\" name=\"spot_ltl_relations["+idx+"][positions]["+i+"][weight_kg]\" placeholder=\"kg\"></td><td><input class=\"uk-input\" name=\"spot_ltl_relations["+idx+"][positions]["+i+"][description]\"></td><td><input class=\"uk-input uk-text-right js-spot-unit-price\" name=\"spot_ltl_relations["+idx+"][positions]["+i+"][price]\" placeholder=\"0,00\"></td><td><button type=\"button\" class=\"uk-button uk-button-default uk-button-small js-remove-ltl-position\">×</button></td>"; body.appendChild(tr); bindPosition(tr,rel); updateLtlRelationPrice(rel); updateLtlRelationWeight(rel);};
    rel.querySelectorAll(".js-ltl-position").forEach(function(row){bindPosition(row,rel);});
    updateLtlRelationPrice(rel);
    updateLtlRelationWeight(rel);
  }
  function ensureFtlLoadingOther(rel){
    if(!rel)return;
    const select=rel.querySelector('.js-ftl-loading-type,[name$="[loading_type]"]'); if(!select)return;
    select.classList.add("js-ftl-loading-type");
    const undefinedOption=select.querySelector('option[value="define"]'); if(undefinedOption)undefinedOption.textContent="nicht definiert";
    if(!select.querySelector('option[value="other"]')){const option=document.createElement("option"); option.value="other"; option.textContent="Sonstiges"; select.appendChild(option);}
    if(!rel.querySelector(".js-ftl-loading-other")){
      const field=document.createElement("div"); field.className="uk-width-1-1 js-ftl-loading-other"; field.innerHTML='<label>Beladung – Beschreibung</label><input class="uk-input" name="'+select.name.replace(/\[loading_type\]$/,"[loading_type_other]")+'" placeholder="Beladungsart beschreiben">';
      const grid=select.closest("[uk-grid]"); if(grid)grid.appendChild(field);
    }
  }
  function updateFtlLoadingOther(rel){if(!rel)return; ensureFtlLoadingOther(rel); const select=rel.querySelector(".js-ftl-loading-type"),field=rel.querySelector(".js-ftl-loading-other"); if(field)field.hidden=!(select&&select.value==="other");}
  function bindFtl(rel){bindStopEditors(rel,"spot_ftl_relations",Number(rel.dataset.relIndex||0)); ensureFtlLoadingOther(rel); const loadingType=rel.querySelector(".js-ftl-loading-type"); if(loadingType)loadingType.addEventListener("change",function(){updateFtlLoadingOther(rel);}); updateFtlLoadingOther(rel); const b=rel.querySelector(".js-remove-ftl-relation"); if(b)b.onclick=function(){rel.remove(); renumberAllFtl();}; const duplicate=rel.querySelector(".js-duplicate-ftl-relation"); if(duplicate)duplicate.onclick=function(){duplicateFtlRelation(rel);};}
  document.querySelectorAll(".js-spot-ltl-relation").forEach(bindLtl);
  document.querySelectorAll(".js-spot-ftl-relation").forEach(bindFtl);
  updateEmptyStates();
  const addRel=document.getElementById("addSpotLtlRelation");
  if(addRel)addRel.onclick=function(){if(!ltlWrap)return; const idx=ltlWrap.querySelectorAll(".js-spot-ltl-relation").length; const div=document.createElement("div"); div.className="uk-card uk-card-default uk-card-body uk-margin-small-top js-spot-ltl-relation w-spot-relation-card"; div.dataset.relIndex=String(idx); div.innerHTML="<div class=\"w-spot-relation-head\"><div><div class=\"w-small w-muted\">Stückgut / LTL</div><h4 class=\"uk-margin-remove js-spot-relation-title\">Relation "+(idx+1)+"</h4></div><div class=\"w-actions\"><button type=\"button\" class=\"uk-button uk-button-default uk-button-small js-duplicate-ltl-relation\"><span uk-icon=\"copy\"></span> Relation duplizieren</button><button type=\"button\" class=\"uk-button uk-button-default uk-button-small js-remove-ltl-relation\">× Relation entfernen</button></div></div><div class=\"uk-grid-small uk-margin-small-top\" uk-grid><div class=\"uk-width-1-5@m\"><label>Art</label><select class=\"uk-select\" name=\"spot_ltl_relations["+idx+"][spot_type]\"><option value=\"ltl\">LTL</option><option value=\"piecegut\">Stückgut</option></select></div><div class=\"uk-width-1-5@m\"><label>Absenderland</label><select class=\"uk-select js-country-select\" data-country-select=\"1\" name=\"spot_ltl_relations["+idx+"][sender_country]\">"+countryOpts+"</select></div><div class=\"uk-width-1-5@m\"><label>Absender PLZ</label><input class=\"uk-input\" name=\"spot_ltl_relations["+idx+"][sender_zip]\" placeholder=\"PLZ\"></div><div class=\"uk-width-1-5@m\"><label>Empfängerland</label><select class=\"uk-select js-country-select\" data-country-select=\"1\" name=\"spot_ltl_relations["+idx+"][recipient_country]\">"+countryOpts+"</select></div><div class=\"uk-width-1-5@m\"><label>Empfänger PLZ</label><input class=\"uk-input\" name=\"spot_ltl_relations["+idx+"][recipient_zip]\" placeholder=\"PLZ\"></div><div class=\"uk-width-1-1\"><div class=\"uk-grid-small uk-child-width-auto uk-flex-middle\" uk-grid><label><input class=\"uk-checkbox\" type=\"checkbox\" name=\"spot_ltl_relations["+idx+"][adr]\" value=\"1\"> ADR</label><label><input class=\"uk-checkbox\" type=\"checkbox\" name=\"spot_ltl_relations["+idx+"][b2c]\" value=\"1\"> B2C</label><label><input class=\"uk-checkbox\" type=\"checkbox\" name=\"spot_ltl_relations["+idx+"][aviso]\" value=\"1\"> Aviso</label><label><input class=\"uk-checkbox\" type=\"checkbox\" name=\"spot_ltl_relations["+idx+"][tail_lift]\" value=\"1\"> Ladebordwand</label></div></div></div><div class=\"uk-overflow-auto uk-margin-small-top\"><table class=\"uk-table uk-table-small uk-table-divider uk-table-middle\"><thead><tr><th>Anzahl</th><th>Lademittel</th><th>Abmessungen</th><th>Höhe</th><th>Gewicht</th><th>Beschreibung</th><th>Positionspreis</th><th></th></tr></thead><tbody class=\"js-ltl-positions\"><tr class=\"js-ltl-position\"><td><input class=\"uk-input\" name=\"spot_ltl_relations["+idx+"][positions][0][quantity]\" value=\"1\"></td><td><select class=\"uk-select\" name=\"spot_ltl_relations["+idx+"][positions][0][loading_unit_code]\">"+luOpts+"</select></td><td><input class=\"uk-input\" name=\"spot_ltl_relations["+idx+"][positions][0][dimensions]\"></td><td><input class=\"uk-input uk-text-right\" type=\"number\" step=\"0.01\" min=\"0\" name=\"spot_ltl_relations["+idx+"][positions][0][height_cm]\"></td><td><input class=\"uk-input uk-text-right\" type=\"number\" step=\"0.01\" min=\"0\" name=\"spot_ltl_relations["+idx+"][positions][0][weight_kg]\"></td><td><input class=\"uk-input\" name=\"spot_ltl_relations["+idx+"][positions][0][description]\"></td><td><input class=\"uk-input uk-text-right js-spot-unit-price\" name=\"spot_ltl_relations["+idx+"][positions][0][price]\"></td><td><button type=\"button\" class=\"uk-button uk-button-default uk-button-small js-remove-ltl-position\">×</button></td></tr></tbody></table></div><button type=\"button\" class=\"uk-button uk-button-default uk-button-small js-add-ltl-position\"><span uk-icon=\"plus\"></span> Position hinzufügen</button>"; ltlWrap.appendChild(div); hydrateSpotOptions(div); if(window.UIkit&&window.UIkit.update){window.UIkit.update(div);} bindLtl(div); renumberAllLtl();};
  const addFtl=document.getElementById("addSpotFtlRelation");
  if(addFtl)addFtl.onclick=function(){if(!ftlWrap)return; const idx=ftlWrap.querySelectorAll(".js-spot-ftl-relation").length; const div=document.createElement("div"); div.className="uk-card uk-card-default uk-card-body uk-margin-small-top js-spot-ftl-relation w-spot-relation-card"; div.dataset.relIndex=String(idx); div.innerHTML="<div class=\"w-spot-relation-head\"><div><div class=\"w-small w-muted\">FTL</div><h4 class=\"uk-margin-remove js-spot-relation-title\">Relation "+(idx+1)+"</h4></div><div class=\"w-actions\"><button type=\"button\" class=\"uk-button uk-button-default uk-button-small js-duplicate-ftl-relation\"><span uk-icon=\"copy\"></span> Relation duplizieren</button><button type=\"button\" class=\"uk-button uk-button-default uk-button-small js-remove-ftl-relation\">× Relation entfernen</button></div></div><div class=\"uk-grid-small uk-margin-small-top\" uk-grid><div class=\"uk-width-1-4@m\"><label>Absenderland</label><select class=\"uk-select js-country-select\" data-country-select=\"1\" name=\"spot_ftl_relations["+idx+"][sender_country]\">"+countryOpts+"</select></div><div class=\"uk-width-1-4@m\"><label>Absender PLZ</label><input class=\"uk-input\" name=\"spot_ftl_relations["+idx+"][sender_zip]\"></div><div class=\"uk-width-1-4@m\"><label>Empfängerland</label><select class=\"uk-select js-country-select\" data-country-select=\"1\" name=\"spot_ftl_relations["+idx+"][recipient_country]\">"+countryOpts+"</select></div><div class=\"uk-width-1-4@m\"><label>Empfänger PLZ</label><input class=\"uk-input\" name=\"spot_ftl_relations["+idx+"][recipient_zip]\"></div><div class=\"uk-width-1-6@m\"><label>Anzahl</label><input class=\"uk-input\" name=\"spot_ftl_relations["+idx+"][quantity]\" value=\"1\"></div><div class=\"uk-width-1-3@m\"><label>Trailer</label><input class=\"uk-input\" name=\"spot_ftl_relations["+idx+"][trailer]\" value=\"Standard-Planentrailer\"></div><div class=\"uk-width-1-4@m\"><label>Beladung</label><select class=\"uk-select\" name=\"spot_ftl_relations["+idx+"][loading_type]\"><option value=\"define\">Bitte definieren</option><option value=\"side\">seitliche Beladung</option><option value=\"rear\">Heckbeladung</option><option value=\"side_rear\">Seiten- und Heckbeladung möglich</option><option value=\"crane\">Kranbeladung</option></select></div><div class=\"uk-width-1-4@m\"><label>Positionspreis</label><input class=\"uk-input uk-text-right js-spot-unit-price\" name=\"spot_ftl_relations["+idx+"][price]\"></div><div class=\"uk-width-1-1\"><label>Beschreibung</label><input class=\"uk-input\" name=\"spot_ftl_relations["+idx+"][description]\"></div><div class=\"uk-width-1-1\"><div class=\"uk-grid-small uk-child-width-auto uk-flex-middle\" uk-grid><label><input class=\"uk-checkbox\" type=\"checkbox\" name=\"spot_ftl_relations["+idx+"][adr]\" value=\"1\"> ADR</label><label><input class=\"uk-checkbox\" type=\"checkbox\" name=\"spot_ftl_relations["+idx+"][b2c]\" value=\"1\"> B2C</label><label><input class=\"uk-checkbox\" type=\"checkbox\" name=\"spot_ftl_relations["+idx+"][aviso]\" value=\"1\"> Aviso</label><label><input class=\"uk-checkbox\" type=\"checkbox\" name=\"spot_ftl_relations["+idx+"][pallet_exchange]\" value=\"1\"> Lademitteltausch</label></div></div></div>"; ftlWrap.appendChild(div); hydrateSpotOptions(div); if(window.UIkit&&window.UIkit.update){window.UIkit.update(div);} bindFtl(div); renumberAllFtl();};
  document.addEventListener("click",function(ev){if(!ev.target.closest(".js-spot-address-choice-menu")&&!ev.target.closest(".js-spot-load-customer-address")){closeAddressMenus();}});
})();</script>
HTML;
        echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default uk-card-body w-card uk-margin-top" style="border-left:4px solid #111429"><div class="w-actionbar uk-margin-remove">';
        $spotTakeoverHint = 'Saubere Tagespreis-Logik. In diesem Baustein gibt es nur Direktwerte und die Übernahme aus beantworteten Schnell-Preisanfragen. Dadurch bleibt der Dispo-Workflow getrennt vom Angebot, während die Ergebniswerte einfach in Frachtkosten SPOT übernommen werden.';
        echo '<div><div class="uk-flex uk-flex-middle"><h3 class="w-section-title uk-margin-remove">Werte aus Schnell-Preisanfrage übernehmen</h3><span class="uk-margin-small-left" data-spot-takeover-info role="img" tabindex="0" aria-label="Hinweis zur Tagespreis-Übernahme" title="'.e($spotTakeoverHint).'" uk-icon="info" uk-tooltip></span></div><p class="w-card-subtitle uk-margin-small-top">Bestehende Schnell-Preisanfragen werden nicht mehr im Baustein gelistet. Öffnen Sie die eigene Suchseite, wählen Sie die passende Anfrage und übernehmen Sie diese mit einem Klick.</p></div>';
        $spotSearchUrl = '/admin/offers/price-requests/search-for-spot?offer_id='.(int)$offerId.'&block_instance_id='.(int)$blockInstanceId.'&popup=1';
        echo '<div class="w-actions"><a class="uk-button w-primary js-spot-search-popup" href="'.$spotSearchUrl.'" target="_blank" rel="noopener"><span uk-icon="search"></span> Schnell-Preisanfrage suchen</a></div>';
        echo '</div><div class="w-soft uk-margin-small-top" style="padding:12px 14px;border-radius:14px"><div class="w-small w-muted">Die Übernahme bringt Transportdaten, Positionen, vorhandene Positionspreise und – falls vorhanden – den Bearbeiter der Preisantwort in diesen Baustein. Bei manueller Preiseingabe kann optional ein zuständiger Disponent hinterlegt werden.</div></div>';
        echo '<div class="uk-grid-small uk-margin-top" uk-grid><div class="uk-width-1-2@m"><label><strong>Disponent suchen</strong></label><input class="uk-input" type="search" id="spotDispatcherSearch" autocomplete="off" placeholder="Name oder E-Mail durchsuchen"></div><div class="uk-width-1-2@m"><label><strong>Zuständiger Disponent (optional)</strong></label><select class="uk-select" id="spotDispatcherSelect" name="spot_dispatcher_user_id"><option value="">Kein Disponent ausgewählt</option>';
        foreach ($spotDispatcherUsers as $dispatcherUser) {
            $dispatcherUserId = (int)($dispatcherUser['id'] ?? 0);
            $dispatcherName = trim((string)($dispatcherUser['name'] ?? ''));
            $dispatcherEmail = trim((string)($dispatcherUser['email'] ?? ''));
            $dispatcherLabel = $dispatcherName !== '' ? $dispatcherName : $dispatcherEmail;
            if ($dispatcherEmail !== '' && strcasecmp($dispatcherEmail, $dispatcherLabel) !== 0) { $dispatcherLabel .= ' · '.$dispatcherEmail; }
            echo '<option value="'.$dispatcherUserId.'"'.selected($selectedSpotDispatcherUserId, $dispatcherUserId).'>'.e($dispatcherLabel).'</option>';
        }
        echo '</select><div class="w-small w-muted">'.($spotDispatcherSource === 'price_request' && $spotPriceRequestId > 0 ? 'Automatisch aus Schnell-Preisanfrage #'.$spotPriceRequestId.' übernommen. Die Auswahl kann entfernt werden.' : 'Die Auswahl ist optional.').'</div></div></div>';
        if (!$spotDispatcherUsers) { echo '<div class="uk-alert-warning uk-margin-small-top" uk-alert>Keine aktiven Benutzer mit der Rolle Disponent gefunden. Bitte zuerst die Benutzerrolle pflegen.</div>'; }
        echo '</div></div>';
        echo '<script>(function(){document.querySelectorAll(".js-spot-search-popup").forEach(function(a){a.addEventListener("click",function(ev){ev.preventDefault();var w=window.open(a.href,"wenzel_spot_request_search","width=1180,height=820,menubar=no,toolbar=no,location=no,status=no,scrollbars=yes,resizable=yes"); if(w){w.focus();}else{window.open(a.href,"_blank");}});});var input=document.getElementById("spotDispatcherSearch"),select=document.getElementById("spotDispatcherSelect");if(input&&select){var options=[].slice.call(select.options,1);function norm(value){return String(value||"").toLocaleLowerCase("de-DE").normalize("NFD").replace(/[\\u0300-\\u036f]/g,"");}input.addEventListener("input",function(){var query=norm(input.value).trim();options.forEach(function(option){option.hidden=!!query&&norm(option.textContent).indexOf(query)===-1&&!option.selected;});});}})();</script>';
        if (isset($_GET['spot_request_disabled'])) {
            echo '<div class="uk-width-1-1"><div class="uk-alert-warning uk-margin-top" uk-alert>Preisanfragen werden nicht direkt aus dem Angebotsbaustein gesendet. Bitte unter Angebote → Preisanfragen anlegen und hier nach der Dispo-Antwort übernehmen.</div></div>';
        }
    } elseif ($editorKind === 'logistics_group') {
        echo '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Logistik-Leistungen</strong><br>Dieser Überbaustein fasst vorhandene Bausteine dieses Angebots zusammen. Die Inhalte bleiben in den Originalbausteinen bearbeitbar; hier wird nur die Zuordnung für die gemeinsame PDF-Ausgabe gesteuert.</div></div>';
        $selectedFreightType = offer_logistics_freight_type_from_parent(
            $block,
            offer_blocks_for_context((int)$offerId)
        );
        echo '<div class="uk-width-1-1"><label>Frachtart / Leistungstyp</label><select class="uk-select" name="freight_type">';
        foreach (offer_logistics_freight_type_options(true) as $freightTypeCode => $freightTypeLabel) {
            echo '<option value="'.e($freightTypeCode).'"'.selected($selectedFreightType, $freightTypeCode).'>'.e($freightTypeLabel).'</option>';
        }
        echo '</select><div class="w-small w-muted">Steuert die zentral angebotenen Laufzeiten und Zusatzleistungen. „Allgemeine Logistik“ zeigt alle Kategorien; „Lager“ eignet sich für einen eigenen Baustein Logistik-Leistungen.</div></div>';
        $selectedChildIds = [];
        foreach ((array)($blockData['logistics_child_ids'] ?? []) as $cid) { $cid=(int)$cid; if ($cid>0) { $selectedChildIds[$cid]=true; } }
        $eligibleLogisticsBlocks = [];
        try {
            $eligibleStmt = $pdo->prepare('SELECT obi.*, ob.name AS library_name, ob.code AS library_code, ob.structure_area_key AS library_structure_area_key, ob.block_type, ob.config_json, ob.default_title AS library_default_title, ob.default_data_json, ob.default_text_align FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.offer_id=:offer_id AND obi.is_enabled=1 AND obi.id<>:id ORDER BY COALESCE(obi.document_sort_order, obi.sort_order), obi.sort_order, obi.id');
            $eligibleStmt->execute([':offer_id'=>$offerId, ':id'=>$blockInstanceId]);
            foreach ($eligibleStmt->fetchAll() as $candidate) {
                $candidateId = (int)($candidate['id'] ?? 0);
                if ($candidateId <= 0) { continue; }
                $candidateArea = \App\Services\OfferStructureService::area($candidate);
                $candidateParentArea = \App\Services\OfferStructureService::parentAreaForChild($candidateArea);
                if ($candidateParentArea === 'logistics_container') {
                    $eligibleLogisticsBlocks[] = $candidate;
                }
            }
        } catch (Throwable $e) { $eligibleLogisticsBlocks = []; }
        echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default w-card"><div class="uk-card-body"><h3 class="w-section-title uk-margin-remove">Zugeordnete bestehende Bausteine</h3><p class="w-card-subtitle uk-margin-small-top">Wähle die bestehenden Subbausteine aus. Angezeigt werden automatisch alle Bausteine, deren Strukturzuordnung laut Angebotsstruktur dem Logistik-Überbaustein untergeordnet ist. Dazu gehört auch die Lagerlogistik; kundenspezifische Zahlungsbedingungen werden direkt in die Offert- und Übernahmebedingungen eingebettet.</p>';
        if (!$eligibleLogisticsBlocks) {
            echo '<div class="w-empty">Noch keine zuordenbaren Bausteine vorhanden. Bitte zuerst einen Baustein anlegen, dessen Strukturzuordnung unter dem Logistik-Überbaustein liegt, z. B. Destinationen, Frachtkosten, Laufzeiten, Zusatzleistungen oder Lagerlogistik.</div>';
        } else {
            echo '<div class="uk-grid-small" uk-grid>';
            foreach ($eligibleLogisticsBlocks as $candidate) {
                $cid = (int)$candidate['id'];
                $label = trim((string)($candidate['library_name'] ?? $candidate['block_code'] ?? 'Baustein'));
                $title = trim((string)($candidate['title'] ?? ''));
                $number = trim((string)($candidate['display_number'] ?? ''));
                $type = offer_logistics_child_type_label($candidate);
                $explicitParentId = (int)($candidate['structure_parent_id'] ?? 0);
                $hasExplicitSelection = !empty($blockData['logistics_child_ids_touched']);
                $isDefaultPaymentTerms = wenzel_offer_is_payment_terms_block($candidate);
                if ($explicitParentId > 0) {
                    $checked = $explicitParentId === (int)$blockInstanceId;
                } else {
                    $checked = $hasExplicitSelection ? !empty($selectedChildIds[$cid]) : $isDefaultPaymentTerms;
                }
                $assignmentHint = '';
                if ($explicitParentId > 0 && $explicitParentId !== (int)$blockInstanceId) {
                    $assignmentHint = '<br><span class="uk-text-warning">Derzeit einem anderen Logistik-Baustein zugeordnet – Auswahl verschiebt den Baustein hierher.</span>';
                }
                echo '<div class="uk-width-1-2@m"><label class="uk-card uk-card-default uk-card-body" style="display:block;padding:12px 14px;cursor:pointer;border-left:4px solid #82BC21;"><input class="uk-checkbox" type="checkbox" name="logistics_child_ids[]" value="'.$cid.'"'.($checked?' checked':'').'> <strong>'.e($type).'</strong><div class="w-small w-muted">'.e(($number!==''?$number.' · ':'').$label).($title!==''?'<br>'.e($title):'').$assignmentHint.'</div></label></div>';
            }
            echo '</div><div class="w-small w-muted uk-margin-small-top">Hinweis: Alle zuordenbaren Subbausteine bleiben sichtbar. Wird ein bereits anderswo zugeordneter Baustein hier ausgewählt, wird er beim Speichern verbindlich zu diesem Logistik-Baustein verschoben.</div>';
        }
        echo '</div></div></div>';
        echo '<input type="hidden" name="logistics_child_ids_marker" value="1">';
        echo '<input type="hidden" name="content" value="'.e((string)($block['content'] ?? '')).'">';
        echo '<input type="hidden" name="post_content" value="'.e((string)($blockData['post_content'] ?? '')).'">';
    } elseif ($editorKind === 'contact_group') {
        echo '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Kontakt</strong><br>Dieser Gesamtbaustein fasst vorhandene Kontaktbausteine dieses Angebots zusammen. Die Inhalte bleiben in Unternehmen, Ansprechpartner und Auftragskontakt administrierbar; hier steuerst du die gemeinsame PDF-Ausgabe mit x.1, x.2, x.3.</div></div>';
        $selectedChildIds = [];
        foreach ((array)($blockData['contact_child_ids'] ?? []) as $cid) { $cid=(int)$cid; if ($cid>0) { $selectedChildIds[$cid]=true; } }
        $eligibleContactBlocks = [];
        $assignedElsewhere = offer_contact_group_child_ids_assigned_elsewhere($pdo, (int)$offerId, (int)$blockInstanceId);
        try {
            $eligibleStmt = $pdo->prepare('SELECT obi.*, ob.name AS library_name, ob.code AS library_code, ob.structure_area_key AS library_structure_area_key, ob.block_type, ob.config_json, ob.default_title AS library_default_title, ob.default_data_json, ob.default_text_align FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.offer_id=:offer_id AND obi.is_enabled=1 AND obi.id<>:id ORDER BY COALESCE(obi.document_sort_order, obi.sort_order), obi.sort_order, obi.id');
            $eligibleStmt->execute([':offer_id'=>$offerId, ':id'=>$blockInstanceId]);
            foreach ($eligibleStmt->fetchAll() as $candidate) {
                $candidateId = (int)($candidate['id'] ?? 0);
                if ($candidateId <= 0 || isset($assignedElsewhere[$candidateId])) { continue; }
                if (offer_is_company_contact_pdf_block($candidate) || offer_is_contact_persons_pdf_block($candidate) || offer_is_booking_contact_pdf_block($candidate)) {
                    $eligibleContactBlocks[] = $candidate;
                }
            }
        } catch (Throwable $e) { $eligibleContactBlocks = []; }
        echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default w-card"><div class="uk-card-body"><h3 class="w-section-title uk-margin-remove">Zugeordnete bestehende Kontaktbausteine</h3><p class="w-card-subtitle uk-margin-small-top">Wähle die bereits im Angebot vorhandenen Kontaktbausteine aus, die im PDF unter <strong>Kontakt</strong> erscheinen sollen.</p>';
        if (!$eligibleContactBlocks) {
            echo '<div class="w-empty">Noch keine zuordenbaren Kontaktbausteine vorhanden. Bitte zuerst Unternehmen, Ansprechpartner oder Auftragskontakt zum Angebot hinzufügen.</div>';
        } else {
            echo '<div class="uk-grid-small" uk-grid>';
            foreach ($eligibleContactBlocks as $candidate) {
                $cid = (int)$candidate['id'];
                $label = trim((string)($candidate['library_name'] ?? $candidate['block_code'] ?? 'Baustein'));
                $title = trim((string)($candidate['title'] ?? ''));
                $number = trim((string)($candidate['display_number'] ?? ''));
                $type = offer_is_company_contact_pdf_block($candidate) ? 'Unternehmen' : (offer_is_contact_persons_pdf_block($candidate) ? 'Ansprechpartner' : 'Auftragskontakt');
                $hasExplicitSelection = !empty($blockData['contact_child_ids_touched']);
                $checked = $hasExplicitSelection ? !empty($selectedChildIds[$cid]) : true;
                echo '<div class="uk-width-1-2@m"><label class="uk-card uk-card-default uk-card-body" style="display:block;padding:12px 14px;cursor:pointer;border-left:4px solid #82BC21;"><input class="uk-checkbox" type="checkbox" name="contact_child_ids[]" value="'.$cid.'"'.($checked?' checked':'').'> <strong>'.e($type).'</strong><div class="w-small w-muted">'.e(($number!==''?$number.' · ':'').$label).($title!==''?'<br>'.e($title):'').'</div></label></div>';
            }
            echo '</div><div class="w-small w-muted uk-margin-small-top">Hinweis: Bereits in einem anderen Kontakt-Gesamtbaustein zugeordnete Subbausteine werden hier nicht mehr angezeigt. Vor der ersten Speicherung sind alle noch freien passenden Bausteine vorausgewählt.</div>';
        }
        echo '</div></div></div>';
        echo '<input type="hidden" name="contact_child_ids_marker" value="1">';
        echo '<input type="hidden" name="content" value="'.e((string)($block['content'] ?? '')).'">';
        echo '<input type="hidden" name="post_content" value="'.e((string)($blockData['post_content'] ?? '')).'">';
    } elseif ($editorKind === 'contact_placeholder') {
        $placeholderSource = offer_contact_placeholder_source($block, $blockData);
        $placeholderTitle = $placeholderSource === 'contact_persons' ? 'Ansprechpartner-Platzhalter' : ($placeholderSource === 'booking_contact' ? 'Auftragskontakt / Editorial Operations' : 'Kontakt-Platzhalter');
        $placeholderText = $placeholderSource === 'contact_persons'
            ? 'Die Ansprechpartner werden in den Grunddaten des Angebots gewählt. Dieser Baustein regelt ausschließlich, welche Rollen im PDF ausgegeben werden.'
            : ($placeholderSource === 'booking_contact'
                ? 'Kontaktdaten kommen zentral aus den Einstellungen. Headline, Hinweistext und Zusatzhinweis sind hier im Baustein wartbar.'
                : 'Dieser Baustein ist bewusst gesperrt. Der Inhalt wird aus zentral administrierten Kontaktdaten erzeugt.');
        echo '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>'.e($placeholderTitle).'</strong><br>'.e($placeholderText).'</div></div>';
        if ($placeholderSource === 'contact_persons') {
            $contactOutputRoles = offer_contact_output_roles($blockData);
            echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default w-card"><div class="uk-card-body">';
            echo '<div class="w-actionbar uk-margin-remove"><div><h3 class="w-section-title uk-margin-remove">Ausgabe im PDF</h3><p class="w-card-subtitle uk-margin-small-top">Die Zuordnung der Personen bleibt in den Angebotsgrunddaten. Nicht besetzte Rollen werden automatisch ausgelassen.</p></div><div class="w-actions"><a class="uk-button uk-button-default uk-button-small" href="/admin/offers/edit?id='.(int)$offerId.'"><span uk-icon="users"></span> Grunddaten</a></div></div>';
            echo '<input type="hidden" name="contact_output_roles_present" value="1"><div class="uk-grid-small uk-child-width-1-2@s uk-child-width-1-4@m uk-margin-top" uk-grid>';
            foreach (['processor'=>'Innendienst','sales'=>'Außendienst','dispatcher'=>'Disponent','area_lead'=>'Bereichsleitung'] as $outputRole => $outputLabel) {
                echo '<div><label class="uk-card uk-card-default uk-card-body" style="display:block;padding:12px;cursor:pointer"><input class="uk-checkbox" type="checkbox" name="contact_output_roles['.e($outputRole).']" value="1"'.checked(!empty($contactOutputRoles[$outputRole])).'> <strong>'.e($outputLabel).'</strong></label></div>';
            }
            echo '</div>';
            echo '</div></div></div>';
        }
        if ($placeholderSource === 'booking_contact') {
            echo '<div class="uk-width-1-1"><label>Headline / Editorial-Titel</label><input class="uk-input" name="booking_headline" value="'.e((string)($blockData['booking_headline'] ?? '')).'" placeholder="z.B. Auftragsabwicklung"><div class="w-small w-muted">Große typografische Headline der Auftragssektion.</div></div>';
            echo '<div class="uk-width-1-1"><label>Hinweistext</label><textarea class="uk-textarea" rows="4" name="booking_intro_text" placeholder="Kurzer, klarer Hinweis für Aufträge, Abrufe und Sendungsanmeldungen.">'.e((string)($blockData['booking_intro_text'] ?? '')).'</textarea></div>';
            echo '<div class="uk-width-1-1"><label>Zusatzhinweis / Fußtext</label><textarea class="uk-textarea" rows="3" name="booking_footer_text" placeholder="Optionaler, leiser Zusatzhinweis.">'.e((string)($blockData['booking_footer_text'] ?? '')).'</textarea></div>';
        }
        echo '<input type="hidden" name="content" value="'.e((string)($block['content'] ?? '')).'">';
        echo '<input type="hidden" name="post_content" value="'.e((string)($blockData['post_content'] ?? '')).'">';
    } elseif ($isCoverCustomerBlock) {
        $coverPreviewOffer = (array)($coverCustomerPreview['offer'] ?? []);
        $coverPreviewLines = (array)($coverCustomerPreview['customer_lines'] ?? []);
        $coverPreviewAddress = trim((string)($coverCustomerPreview['address'] ?? ''));
        $coverPreviewEmail = trim((string)(($coverCustomerPreview['contact_email'] ?? '') ?: ($coverCustomerPreview['customer_email'] ?? '')));
        echo '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Dynamische Kundendaten</strong><br>Dieser Systembaustein wird direkt aus dem Kundenstamm und den Angebotsdaten erzeugt. Änderungen am Kunden werden beim nächsten Öffnen und bei der PDF-Erstellung berücksichtigt.</div></div>';
        if (!empty($coverCustomerPreview['error']) || !$coverPreviewOffer) {
            echo '<div class="uk-width-1-1"><div class="uk-alert-danger" uk-alert>'.e((string)($coverCustomerPreview['error'] ?? 'Für dieses Angebot konnten keine Kundenstammdaten geladen werden.')).'</div></div>';
        } else {
            echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default w-card"><div class="uk-card-header"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><h3 class="w-section-title uk-margin-remove">Vorschau der geladenen Stammdaten</h3><div class="w-small w-muted uk-margin-small-top">Entspricht den dynamischen Kundendaten des Angebotsdeckblatts.</div></div><a class="uk-button uk-button-default uk-button-small" href="/admin/customers/edit?id='.(int)$offerCustomerIdForBlock.'"><span uk-icon="pencil"></span> Kundenstamm bearbeiten</a></div></div><div class="uk-card-body">';
            echo '<dl class="uk-description-list">';
            echo '<dt>Unternehmen und Ansprechpartner</dt><dd>'.($coverPreviewLines ? implode('<br>', array_map(static fn($line): string => e((string)$line), $coverPreviewLines)) : '<span class="w-muted">—</span>').'</dd>';
            echo '<dt>Adresse</dt><dd>'.($coverPreviewAddress !== '' ? e($coverPreviewAddress) : '<span class="w-muted">—</span>').'</dd>';
            echo '<dt>E-Mail</dt><dd>'.($coverPreviewEmail !== '' ? e($coverPreviewEmail) : '<span class="w-muted">—</span>').'</dd>';
            echo '<dt>Projekt</dt><dd>'.(trim((string)($coverPreviewOffer['project_name'] ?? '')) !== '' ? e((string)$coverPreviewOffer['project_name']) : '<span class="w-muted">—</span>').'</dd>';
            echo '<dt>Angebotsdatum</dt><dd>'.(!empty($coverPreviewOffer['offer_date']) ? e(date('d.m.Y', strtotime((string)$coverPreviewOffer['offer_date']))) : '<span class="w-muted">—</span>').'</dd>';
            echo '<dt>Gültig bis</dt><dd>'.(!empty($coverPreviewOffer['valid_until']) ? e(date('d.m.Y', strtotime((string)$coverPreviewOffer['valid_until']))) : '<span class="w-muted">—</span>').'</dd>';
            echo '<dt>Kundenlogo</dt><dd>'.(!empty($coverCustomerPreview['has_logo']) ? '<span class="uk-label uk-label-success">vorhanden</span>' : '<span class="w-muted">nicht hinterlegt</span>').'</dd>';
            echo '</dl></div></div></div>';
        }
        echo '<input type="hidden" name="content" value="'.e((string)($block['content'] ?? '')).'">';
        echo '<input type="hidden" name="post_content" value="'.e((string)($blockData['post_content'] ?? '')).'">';
    } elseif ($editorKind === 'sea_freight') {
        echo '<input type="hidden" name="content" value="'.e((string)($block['content'] ?? '')).'">';
        echo '<input type="hidden" name="post_content" value="'.e((string)($blockData['post_content'] ?? '')).'">';
    } elseif (wenzel_offer_is_payment_terms_block($block)) {
        echo '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Dynamischer Systeminhalt</strong><br>Die Zahlungsbedingungen werden aus dem Kundenstamm ermittelt und über die Variable <code>'.e(wenzel_offer_customer_payment_terms_variable()).'</code> innerhalb der Offert- und Übernahmebedingungen ausgegeben. Dieser Systembaustein erscheint nicht eigenständig im PDF.</div></div>';
        echo '<div class="uk-width-1-1"><label>Inhaltsvariable</label><textarea class="uk-textarea" rows="2" name="content" readonly>'.e(wenzel_offer_customer_payment_terms_variable()).'</textarea><div class="w-small w-muted">Die Variable wird in den Offertbedingungen durch die aktuell gültigen Kundenwerte ersetzt.</div></div>';
        echo '<input type="hidden" name="post_content" value="'.e((string)($blockData['post_content'] ?? '')).'">';
    } elseif ($isPlainTextEditor) {
        echo '<div class="uk-width-1-1"><label>Text / Inhalt</label><textarea class="uk-textarea js-offer-block-content" rows="8" name="content">'.e($block['content']).'</textarea><div class="w-small w-muted">Dieser Text wird als normaler Textbaustein im PDF ausgegeben.</div></div>';
        echo '<input type="hidden" name="post_content" value="'.e((string)($blockData['post_content'] ?? '')).'">';
    } else {
        $introLabel = offer_is_fuel_surcharge_block($block) ? 'Einleittext vor der Treibstoffzuschlags-Tabelle' : 'Einleittext';
        echo '<div class="uk-width-1-1" data-priority-step="2"><label>'.e($introLabel).'</label><textarea class="uk-textarea js-offer-block-content" rows="5" name="content">'.e($block['content']).'</textarea><div class="w-small w-muted">Erscheint im PDF vor den bausteinbezogenen Detailinformationen.</div></div>';
        $deferStructuredPostContent = true;
    }
    if ($editorKind === 'scale') {
        $scaleRowsForEdit = $blockData['scale_rows'] ?? [];
        // v221: Bearbeitungsmaske zeigt nur echte Instanzdaten. Keine automatische
        // Anzeige der zentralen Treibstofftabelle, sonst wirkt ein leerer Baustein gefüllt.
        $scaleHelp = offer_is_fuel_surcharge_block($block)
            ? 'Treibstoffzuschläge werden als Staffelwerte gepflegt. Spalten mit <code>|</code> trennen: Dieselpreis-Bereich | Zuschlag | Hinweis/Gültigkeit.'
            : 'Eine Zeile je Staffel. Spalten mit <code>|</code> trennen: Bezeichnung | Wert | Hinweis.';
        $scaleHeadersForEdit = offer_scale_headers_for_output($blockData, $block);
        echo '<div class="uk-width-1-1"><label>Überschriften der Staffel-Tabelle</label><input class="uk-input" name="scale_headers_text" value="'.e(implode(' | ', $scaleHeadersForEdit)).'" placeholder="Staffel | Wert | Hinweis"><div class="w-small w-muted">Die Spaltenüberschriften gelten für diesen Angebotsbaustein und werden im PDF übernommen.</div></div>';
        echo '<div class="uk-width-1-1"><label>Staffel-Zeilen</label><textarea class="uk-textarea" data-editorjs="off" rows="6" name="scale_rows_text" placeholder="z.B. Dieselpreis € 1,50 bis € 1,60 | 12,50 % | gültig ab ...">'.e(pipe_rows_to_text($scaleRowsForEdit)).'</textarea><div class="w-small w-muted">'.$scaleHelp.' Leer speichern bedeutet: keine Staffel im PDF.</div></div>';
        if (offer_is_fuel_surcharge_block($block)) {
            echo '<div class="uk-width-1-1"><div class="w-form-section" style="margin-top:10px;"><h3 class="w-section-title">Zusatzinfos Treibstoffzuschläge</h3><div class="uk-grid-small" uk-grid>';
            echo '<div class="uk-width-1-2@m"><label>Quelle / Link</label><input class="uk-input" name="source_url" value="'.e($blockData['source_url'] ?? '').'" placeholder="https://..."></div>';
            echo '<div class="uk-width-1-2@m"><label>Zeitpunkt der Preisanpassung</label><input class="uk-input" name="adjustment_timing" value="'.e($blockData['adjustment_timing'] ?? '').'" placeholder="z.B. monatlich gemäß Benzinpreismonitor"></div>';
            echo '<div class="uk-width-1-2@m"><label>Zusatzinfo 1</label><input class="uk-input" name="free_field_1" value="'.e($blockData['free_fields']['field_1'] ?? '').'"></div>';
            echo '<div class="uk-width-1-2@m"><label>Zusatzinfo 2</label><input class="uk-input" name="free_field_2" value="'.e($blockData['free_fields']['field_2'] ?? '').'"></div>';
            echo '<div class="uk-width-1-1"><div class="w-small w-muted">Diese Werte werden aus den Zusatz-Standardwerten der Bausteinvorlage übernommen und können pro Angebot überschrieben werden.</div></div>';
            echo '</div></div></div>';
        }
    }
    if ($editorKind === 'table') {
        echo '<div class="uk-width-1-1"><label>Tabellen-Kopfzeile</label><input class="uk-input" name="table_headers_text" value="'.e(implode(' | ', $blockData['table_headers'] ?? [])).'" placeholder="Spalte 1 | Spalte 2 | Spalte 3"></div>';
        echo '<div class="uk-width-1-1"><label>Tabellen-Zeilen</label><textarea class="uk-textarea" data-editorjs="off" rows="7" name="table_rows_text" placeholder="Wert 1 | Wert 2 | Wert 3">'.e(pipe_rows_to_text($blockData['table_rows'] ?? [])).'</textarea><div class="w-small w-muted">Eine Zeile je Tabellenzeile. Spalten mit <code>|</code> trennen.</div></div>';
    }
    if ($editorKind === 'destination') {
        $destinationsForEdit = offer_normalize_destinations($blockData);
        $offerCustomerIdForDestination = 0;
        try {
            $offerCustomerStmt = $pdo->prepare('SELECT customer_id FROM offers WHERE id=:id LIMIT 1');
            $offerCustomerStmt->execute([':id' => $offerId]);
            $offerCustomerIdForDestination = (int)$offerCustomerStmt->fetchColumn();
        } catch (Throwable $destinationCustomerError) {
            $offerCustomerIdForDestination = 0;
        }
        echo '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Destinationen</strong><br>Abholadresse und Lieferadresse werden strukturiert erfasst und im Angebot/PDF als Tabelle ausgegeben. Kundenadressen können per Livesuche übernommen werden; manuelle Eingabe bleibt jederzeit möglich.</div></div>';
        echo '<div class="uk-width-1-1">'.offer_destination_form_html('pickup', $destinationsForEdit['pickup'], 'Abholadresse', (int)$offerCustomerIdForDestination).'</div>';
        echo '<div class="uk-width-1-1">'.offer_destination_form_html('delivery', $destinationsForEdit['delivery'], 'Lieferadresse', (int)$offerCustomerIdForDestination).'</div>';
    }
    if ($editorKind === 'warehouse_logistics') {
        echo \App\Views\OfferWarehouseRenderer::formHtml((isset($blockData['warehouse']) && is_array($blockData['warehouse'])) ? $blockData['warehouse'] : \App\Services\OfferWarehouseService::effectiveData($blockData));
    }
    if ($editorKind === 'intermodal_route') {
        \App\Services\IntermodalOfferService::schemaEnsure($pdo);
        echo \App\Services\IntermodalRenderer::formHtml($blockData['intermodal'] ?? $blockData);
    }
    if ($editorKind === 'sea_freight') {
        $seaOfferValidUntil = \App\Services\SeaFreightOfferService::validUntilForOffer($pdo, (int)$offerId);
        $seaEditorData = $blockData['sea_freight'] ?? $blockData;
        $seaEditorData = array_replace($seaEditorData, $seaFreightCatalogs ?? []);
        $seaCostDefinitions = \App\Services\SeaFreightOfferService::definitionsForBlockInstance($block);
        $seaEditorData['extra_definitions'] = $seaCostDefinitions;
        echo \App\Services\SeaFreightRenderer::formHtml($seaEditorData, $seaOfferValidUntil, $seaCostDefinitions, $seaCustomerAddresses ?? []);
    }
    if ($editorKind === 'service_options') {
        echo \App\Views\OfferServiceOptionsRenderer::optionsFormHtml($blockData['service_options'] ?? [], 'service', $block, $blockData);
    }
    if ($deferStructuredPostContent) {
        echo '<div class="uk-width-1-1" data-priority-step="4"><label>Ausleittext</label><textarea class="uk-textarea" rows="5" name="post_content">'.e((string)($blockData['post_content'] ?? '')).'</textarea><div class="w-small w-muted">Erscheint im PDF nach den bausteinbezogenen Detailinformationen.</div></div>';
    }
    echo '</div></div>';

    echo '<details class="w-form-section" data-block-details="text-tools"><summary class="w-section-title">Texthilfen &amp; Variablen</summary><div class="uk-grid-small uk-margin-top" uk-grid>';
    if ($textTemplates) {
        echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default uk-card-body"><label><strong>Mustertext einfügen</strong></label><div class="w-small w-muted uk-margin-small-bottom">'.e($templateTargetHint).'</div><div class="uk-grid-small" uk-grid><div class="uk-width-expand"><select class="uk-select js-text-template-select"><option value="">Mustertext wählen …</option>';
        foreach ($textTemplates as $tpl) { echo '<option value="'.(int)$tpl['id'].'" data-content="'.e((string)$tpl['content']).'">'.e($tpl['title']).' · '.e(offer_text_template_freight_types()[$tpl['freight_type']] ?? $tpl['freight_type']).'</option>'; }
        echo '</select></div><div class="uk-width-auto"><button type="button" class="uk-button uk-button-default js-insert-text-template">Text einfügen</button></div></div><div class="w-small w-muted uk-margin-small-top">Mustertexte werden unter Einstellungen → Mustertexte administriert.</div></div></div>';
    }
    echo '<div class="uk-width-1-1"><strong>Variablen für Textbereiche</strong><div class="uk-margin-small-top">'; $chips=[]; foreach($globalVariables as $gv){ $chips[]='<code>{'.e($gv['variable_key']).'}</code>'; } foreach($systemVariableChips as $chip){ $chips[]='<code>'.e($chip).'</code>'; } echo implode(' ', array_unique($chips)).'</div></div>';
    echo '</div></details>';

    echo '<details class="w-form-section" data-block-details="advanced-settings"><summary class="w-section-title">Weitere Einstellungen</summary><div class="uk-grid-small uk-margin-top" uk-grid>';
    echo '<div class="uk-width-1-1"><label>Bausteintitel</label><input class="uk-input" name="title" value="'.e($block['title']).'" placeholder="z.B. Frachtmatrix Österreich 2026"><div class="w-small w-muted">Erscheint unter der Bausteinbezeichnung in der Angebotsübersicht und wird für PDF/Inhaltsverzeichnis vorbereitet.</div></div>';
    echo '<div class="uk-width-1-1"><label>PDF-Textausrichtung</label><select class="uk-select" name="text_align">';
    foreach (offer_allowed_text_aligns() as $alignKey=>$alignLabel) { echo '<option value="'.e($alignKey).'"'.selected($currentAlign,$alignKey).'>'.e($alignLabel).'</option>'; }
    echo '</select><div class="w-small w-muted">Gilt für den gesamten freien Text dieses Bausteins.</div></div>';
    echo '</div></details>';

    if (($block['block_code'] ?? '') === 'surcharge.svs' && function_exists('svs_scale_ready') && svs_scale_ready()) {
        $svsRows = $pdo->query('SELECT * FROM offer_svs_insurance_scale WHERE is_active=1 ORDER BY sort_order,id')->fetchAll();
        echo '<div class="w-form-section"><h3 class="w-section-title">SVS-Preisstaffel</h3><p class="w-card-subtitle">Zentrale Staffel. Änderungen an der Staffel erfolgen unter Angebote → Preiswartung bzw. SVS-Staffel.</p><div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-small"><thead><tr><th>Warenwert</th><th>Preis pro Sendung</th><th>Hinweis</th></tr></thead><tbody>';
        foreach($svsRows as $sr) {
            $range = 'ab € '.number_format((float)$sr['goods_value_from'],2,',','.');
            if ($sr['goods_value_to'] !== null) $range = 'bis € '.number_format((float)$sr['goods_value_to'],2,',','.');
            echo '<tr><td>'.e($range).'</td><td>'.($sr['requires_request'] ? '<span class="uk-label w-badge-locked">auf Anfrage</span>' : '€ '.number_format((float)$sr['price_per_shipment'],2,',','.')).'</td><td>'.e($sr['note']).'</td></tr>';
        }
        echo '</tbody></table></div><div class="uk-margin-small-top"><a class="uk-button uk-button-default uk-button-small" href="/admin/offers/svs-insurance">SVS-Staffel bearbeiten</a></div></div>';
    }

    echo '<div class="w-block-save-dock" role="group" aria-label="Baustein bearbeiten"><div class="w-block-save-dock__info"><label for="blockEditStatus">Bearbeitungsstatus</label><select class="uk-select" id="blockEditStatus" name="edit_status"><option value="open"'.selected($block['edit_status'],'open').'>offen</option><option value="complete"'.selected($block['edit_status'],'complete').'>fertig</option><option value="skipped"'.selected($block['edit_status'],'skipped').'>übersprungen</option></select></div><div class="w-block-save-dock__actions">';
    echo '<a class="uk-button w-block-action w-block-action--close" href="/admin/offers/show?id='.(int)$offerId.'" title="Schließt die Bearbeitung; nicht gespeicherte Änderungen werden verworfen"><span uk-icon="close"></span><span>Schließen</span></a>';
    echo '<button class="uk-button w-block-action w-block-action--save" type="submit" name="save_action" value="save" onclick="var f=document.getElementById(\'wSaveActionField\'); if(f){f.value=\'save\';}" title="Speichert und bleibt in diesem Baustein"><span uk-icon="check"></span><span>Baustein speichern</span></button>';
    echo '<button class="uk-button w-block-action w-block-action--overview" type="submit" name="save_action" value="save_overview" onclick="var f=document.getElementById(\'wSaveActionField\'); if(f){f.value=\'save_overview\';}" title="Speichert und öffnet die Angebotsübersicht"><span uk-icon="list"></span><span>Speichern und zur Übersicht</span></button>';
    echo '<button class="uk-button w-block-action w-block-action--next" type="submit" name="save_action" value="save_next" onclick="var f=document.getElementById(\'wSaveActionField\'); if(f){f.value=\'save_next\';}" title="Speichert mit aktuellem Status und öffnet den nächsten Baustein"><span uk-icon="arrow-right"></span><span>Speichern und weiter</span></button>';
    echo '<button class="uk-button w-block-action w-block-action--finish" type="submit" name="save_action" value="finish_save_next" onclick="var f=document.getElementById(\'wSaveActionField\'); if(f){f.value=\'finish_save_next\';}" title="Setzt den Status auf fertig, speichert und öffnet den nächsten Baustein"><span uk-icon="check"></span><span>Fertig, Speichern und weiter</span></button>';
    echo '</div></div></form>';
    echo <<<'HTML'
<script>
(function(){
  document.querySelectorAll('[data-transit-time-service-editor]').forEach(function(editor){
    var select=editor.querySelector('[data-transit-time-service-select]');
    if(!select){return;}
    var syncPreview=function(){
      var selectedId=String(select.value||'');
      editor.querySelectorAll('[data-transit-time-service-preview]').forEach(function(preview){
        preview.hidden=preview.getAttribute('data-transit-time-service-preview')!==selectedId;
      });
    };
    select.addEventListener('change',syncPreview);
    syncPreview();
  });
})();
(function(){
  const sel=document.querySelector(".js-text-template-select"), btn=document.querySelector(".js-insert-text-template"), ta=document.querySelector(".js-offer-block-content");
  if(btn&&sel&&ta){
    btn.addEventListener("click",function(){
      const opt=sel.options[sel.selectedIndex];
      if(!opt||!opt.dataset.content){return;}
      const text=opt.dataset.content;
      const prefix=ta.value.trim()?"\n\n":"";
      ta.value=(ta.value||"")+prefix+text;
      ta.dispatchEvent(new Event("input",{bubbles:true}));
    });
  }
})();
(function(){
  function esc(v){return String(v||"").replace(/[&<>"]/g,function(c){return {"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;"}[c]||c;});}
  function setField(prefix,name,value){
    var el=document.querySelector('[name="'+prefix+'_'+name+'"]');
    if(el){
      el.value=value||"";
      el.dispatchEvent(new Event("input",{bubbles:true}));
      el.dispatchEvent(new Event("change",{bubbles:true}));
    }
  }
  function initCard(card){
    var input=card.querySelector(".js-destination-address-search"), results=card.querySelector(".js-destination-address-results"), prefix=card.getAttribute("data-destination-prefix")||"", customerId=card.getAttribute("data-offer-customer-id")||"0", timer=null, controller=null;
    if(!input||!results||!prefix){return;}
    function close(){results.innerHTML="";results.classList.remove("is-open");}
    function render(items){
      results.innerHTML="";
      results.classList.add("is-open");
      if(!items||!items.length){
        var empty=document.createElement("div");
        empty.className="w-live-result-empty";
        empty.textContent="Keine passende Adresse gefunden";
        results.appendChild(empty);
        return;
      }
      items.forEach(function(item){
        var b=document.createElement("button");
        b.type="button";
        b.className="w-lead-live-result";
        b.innerHTML="<strong>"+esc(item.display||item.name||"Adresse")+"</strong>"+(item.subline?"<br><span class=\"w-small w-muted\">"+esc(item.subline)+"</span>":"");
        b.addEventListener("click",function(){
          setField(prefix,"label",item.label||item.type_label||"");
          setField(prefix,"name",item.name||item.customer_name||"");
          setField(prefix,"street",item.street||"");
          setField(prefix,"zip",item.zip||"");
          setField(prefix,"city",item.city||"");
          setField(prefix,"country",item.country||"AT");
          input.value=item.display||item.name||"";
          close();
        });
        results.appendChild(b);
      });
    }
    function search(){
      var q=input.value.trim();
      if(controller){controller.abort();}
      controller=new AbortController();
      var url="/admin/customer-addresses/search?customer_id="+encodeURIComponent(customerId)+"&q="+encodeURIComponent(q);
      fetch(url,{credentials:"same-origin",headers:{"Accept":"application/json"},signal:controller.signal})
        .then(function(r){return r.json();})
        .then(function(data){render(data&&data.items?data.items:[]);})
        .catch(function(err){
          if(err&&err.name==="AbortError"){return;}
          results.innerHTML="<div class=\"w-live-result-empty\">Adresssuche konnte nicht geladen werden.</div>";
          results.classList.add("is-open");
        });
    }
    input.addEventListener("input",function(){clearTimeout(timer);timer=setTimeout(search,180);});
    input.addEventListener("focus",function(){if(input.value.trim().length||customerId!=="0"){search();}});
    document.addEventListener("click",function(ev){if(!card.contains(ev.target)){close();}});
  }
  document.querySelectorAll(".w-destination-address-card").forEach(initCard);
})();
</script>
HTML;

    page_end();
