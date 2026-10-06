<?php
/** @var array $values Prepared signature page values. */
        \page_start('Signatur-Einstellungen', 'Layout, Feldrechte und AD-Writeback fuer den Signaturgenerator definieren.');
        \alert_saved();
        if (isset($_GET['ad_synced'])) {
            echo '<div class="uk-alert-success" uk-alert>AD/Microsoft-365-Wert wurde erfolgreich geschrieben.</div>';
        }
        if (isset($_GET['ad_sync_error'])) {
            echo '<div class="uk-alert-danger" uk-alert><strong>AD/Microsoft-365-Writeback fehlgeschlagen.</strong><br>'.\e((string)$_GET['ad_sync_error']).'</div>';
        }
        echo '<form method="post" action="/system/settings/signatures" class="w-form-panel">'.\csrf_field();
        echo '<div class="w-actionbar"><div><h2 class="w-card-title">Signaturgenerator konfigurieren</h2><p class="w-card-subtitle">Das Layout ist zentral, Benutzer pflegen nur erlaubte Felder.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/signature"><span uk-icon="eye"></span> User-Ansicht</a><button class="uk-button w-primary"><span uk-icon="check"></span> Einstellungen speichern</button></div></div>';

        echo '<div class="uk-grid-small" uk-grid><div class="uk-width-1-2@l">';
        echo '<div class="uk-card uk-card-default uk-card-body w-card"><h3>Outlook-HTML-Template</h3><textarea class="uk-textarea js-signature-jodit" id="signatureTemplateHtml"'.\App\Services\EditorVariableCatalogService::attributes('signature').' rows="22" name="template_html" spellcheck="false" data-editorjs="off" data-signature-source="1">'.\e($template).'</textarea><div class="w-small w-muted uk-margin-small-top">Platzhalter: ';
        foreach (array_keys($defs) as $key) {
                $variableKey = \App\Services\SignatureFieldService::variableKey($key);
            $tokenHtml = $key === 'logo_url'
                ? '<div style="margin:0 0 12px 0;"><img src="{logo_url}" alt="Wenzel Logistics" width="150" style="display:block;width:150px;height:auto;border:0;"></div>'
                : '{'.$variableKey.'}';
            echo '<button class="uk-button uk-button-default uk-button-small js-signature-token" type="button" data-token="'.\e($tokenHtml).'"><code>{'.\e($variableKey).'}</code></button> ';
        }
        echo '</div><div class="w-small w-muted uk-margin-small-top">Fuer Outlook bitte Tabellenlayout, Inline-CSS und oeffentliche HTTPS-Bild-URLs verwenden. Jodit bearbeitet das HTML komfortabel; die Textarea bleibt als Fallback erhalten.</div></div>';
        echo '</div><div class="uk-width-1-2@l">';
        echo '<div class="uk-card uk-card-default uk-card-body w-card"><h3>Vorschau</h3><div style="padding:18px;border:1px solid #dfe5ec;background:#fff;overflow:auto;">'.$preview.'</div></div>';
        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin"><h3>Globale Standardwerte</h3><div class="uk-grid-small" uk-grid>';
        echo '<div class="uk-width-1-1"><label>Firma</label><input class="uk-input" name="company_name" value="'.\e($companyName).'"></div>';
        echo '<div class="uk-width-1-1"><label>Website-URL</label><input class="uk-input" name="website_url" value="'.\e($websiteUrl).'"><div class="w-small w-muted uk-margin-small-top"><code>{website}</code> gibt nur die lesbare Domain aus, <code>{url}</code> die vollständige HTTPS-Adresse.</div></div>';
        echo '<div class="uk-width-1-1"><label>Logo aus Einstellungen</label><select class="uk-select" name="logo_choice" id="signatureLogoChoice">';
        foreach ($logoOptions as $url => $label) {
            echo '<option value="'.\e($url).'"'.\selected($selectedLogoChoice, $url).'>'.\e($label).'</option>';
        }
        echo '<option value="__custom__"'.\selected($selectedLogoChoice, '__custom__').'>Eigene URL</option></select><div class="uk-margin-small-top"><input class="uk-input" id="signatureLogoCustom" name="logo_url_custom" value="'.\e($selectedLogoChoice === '__custom__' ? $selectedLogoUrl : '').'" placeholder="https://... oder /asset/public-logo"></div><div class="uk-margin-small-top" style="background:#f6f8fb;border:1px solid #dfe5ec;border-radius:8px;padding:12px"><img id="signatureLogoPreview" src="'.\e($selectedLogoUrl).'" alt="Logo" style="max-width:220px;max-height:90px;object-fit:contain"></div><div class="w-small w-muted uk-margin-small-top">Platzhalter im Template: <code>{logo_url}</code>. Fuer Outlook ist eine oeffentliche HTTPS-URL ideal; im System funktionieren auch die Asset-Pfade aus den Design-Einstellungen.</div></div>';
        echo '<div class="uk-width-1-1"><label>Standard-Profilbild-URL</label><input class="uk-input" name="default_photo_url" value="'.\e($defaultPhotoUrl).'" placeholder="https://..."><div class="w-small w-muted uk-margin-small-top">Optionaler Platzhalter: <code>{photo_url}</code>.</div></div>';
        echo '</div></div></div></div>';

        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin"><h3>Feldrechte und AD-Writeback</h3><div class="w-small w-muted uk-margin-small-bottom">Bearbeiten und AD-Schreiben sind getrennt. Der Writeback laeuft ueber die System-App per Client-Credentials und benoetigt Application Permissions mit Admin Consent.</div>';
        echo '<table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Feld</th><th>Quelle</th><th>AD-Attribut</th><th>User darf bearbeiten</th><th>Ins AD schreiben</th><th>Freigabe noetig</th></tr></thead><tbody>';
        foreach ($rules as $key => $rule) {
            echo '<tr><td><strong>'.\e((string)$rule['label']).'</strong><div class="w-small w-muted"><code>{'.\e(\App\Services\SignatureFieldService::variableKey($key)).'}</code></div></td>';
            echo '<td><select class="uk-select uk-form-small" name="fields['.\e($key).'][source]">';
            foreach (['ad'=>'AD/Microsoft 365','weconnect'=>'WeConnect','system'=>'System','manual'=>'Manuell'] as $source => $label) {
                echo '<option value="'.\e($source).'"'.\selected((string)$rule['source'], $source).'>'.\e($label).'</option>';
            }
            echo '</select></td>';
            echo '<td><input class="uk-input uk-form-small" name="fields['.\e($key).'][ad_attribute]" value="'.\e((string)$rule['ad_attribute']).'"></td>';
            echo '<td><label><input class="uk-checkbox" type="checkbox" name="fields['.\e($key).'][editable]" value="1"'.(!empty($rule['editable']) ? ' checked' : '').'> ja</label></td>';
            echo '<td><label><input class="uk-checkbox" type="checkbox" name="fields['.\e($key).'][writeback]" value="1"'.(!empty($rule['writeback']) ? ' checked' : '').'> ja</label></td>';
            echo '<td><label><input class="uk-checkbox" type="checkbox" name="fields['.\e($key).'][approval]" value="1"'.(!empty($rule['approval']) ? ' checked' : '').'> ja</label></td></tr>';
        }
        echo '</tbody></table></div>';
        echo '<div class="uk-text-right"><button class="uk-button w-primary"><span uk-icon="check"></span> Einstellungen speichern</button></div></form>';

        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin" id="ad-writeback"><h3>AD-Writeback Queue</h3>';
        if (!$pending) {
            echo '<div class="w-empty">Keine offenen oder fehlerhaften AD-Aenderungen.</div>';
        } else {
            echo '<table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>User</th><th>Feld</th><th>Wert</th><th>Status</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
            foreach ($pending as $row) {
                $fieldKey = (string)($row['field_key'] ?? '');
                $fieldLabel = (string)($rules[$fieldKey]['label'] ?? $fieldKey);
                echo '<tr><td><strong>'.\e((string)($row['name'] ?: 'User #'.$row['user_id'])).'</strong><div class="w-small w-muted">'.\e((string)($row['email'] ?? '')).'</div></td>';
                echo '<td>'.\e($fieldLabel).'<div class="w-small w-muted"><code>'.\e((string)($rules[$fieldKey]['ad_attribute'] ?? '')).'</code></div></td>';
                echo '<td>'.\e((string)($row['pending_ad_value'] ?? $row['value_text'] ?? '')).'</td>';
                echo '<td>'.\e(\App\Services\SignatureFieldService::statusLabel((string)$row['ad_status']));
                if ((string)($row['ad_error_text'] ?? '') !== '') {
                    echo '<div class="w-small uk-text-danger">'.\e((string)$row['ad_error_text']).'</div>';
                }
                echo '</td><td class="uk-text-right">';
                foreach (['pending_sync'=>'Ins AD schreiben','local'=>'Ablehnen','synced'=>'Als synchronisiert markieren'] as $status => $label) {
                    echo '<form method="post" style="display:inline-block;margin-left:6px">'.\csrf_field().'<input type="hidden" name="action" value="ad_status"><input type="hidden" name="id" value="'.(int)$row['id'].'"><input type="hidden" name="status" value="'.\e($status).'"><button class="uk-button uk-button-default uk-button-small">'.\e($label).'</button></form>';
                }
                echo '</td></tr>';
            }
            echo '</tbody></table><div class="w-small w-muted">Hinweis: Microsoft kann einzelne Profilfelder trotz Berechtigung tenantseitig ablehnen. Fehler bleiben hier sichtbar.</div>';
        }
        echo '</div>';
        echo '<link rel="stylesheet" href="/vendor/jodit/jodit.min.css">';
        echo '<script src="/vendor/jodit/jodit.min.js"></script>';
        echo '<script>(function(){function initLogo(){var select=document.getElementById("signatureLogoChoice"),custom=document.getElementById("signatureLogoCustom"),preview=document.getElementById("signatureLogoPreview");if(!select||!custom||!preview)return;function update(){var customMode=select.value==="__custom__";var wrap=custom.closest("div");if(wrap)wrap.style.display=customMode?"block":"none";preview.src=customMode?custom.value:select.value;}select.addEventListener("change",update);custom.addEventListener("input",update);update();}function initJodit(){var textarea=document.getElementById("signatureTemplateHtml");if(!textarea||typeof Jodit==="undefined")return;var editor=Jodit.make(textarea,{height:520,language:"de",toolbarAdaptive:false,askBeforePasteHTML:false,askBeforePasteFromWord:false,defaultActionOnPaste:"insert_as_html",beautifyHTML:true,enter:"P",buttons:["source","|","bold","italic","underline","strikethrough","|","ul","ol","|","font","fontsize","brush","paragraph","|","table","link","image","hr","|","left","center","right","|","eraser","undo","redo","fullsize"],uploader:{insertImageAsBase64URI:false},placeholder:"Outlook-kompatibles Signatur-HTML gestalten..."});window.WenzelEditorVariables?.jodit(editor,textarea);document.querySelectorAll(".js-signature-token").forEach(function(button){button.addEventListener("click",function(){editor.selection.insertHTML(button.getAttribute("data-token")||"");editor.synchronizeValues();});});var form=textarea.closest("form");if(form){form.addEventListener("submit",function(){editor.synchronizeValues();});}}function init(){initLogo();initJodit();}if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",init);}else{init();}})();</script>';
        \page_end();
