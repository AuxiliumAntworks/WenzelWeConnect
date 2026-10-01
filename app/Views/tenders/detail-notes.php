<?php
use App\Admin\Ui;
$noteReturnField=isset($guideStep)?'<input type="hidden" name="step" value="'.(int)$guideStep.'">':'';
        echo '<div class="w-tender-note-layout"><section class="uk-card uk-card-default uk-card-body w-card"><div class="w-actionbar uk-margin-remove"><div><h2 class="w-card-title">Notizverlauf</h2><p class="w-card-subtitle">Interne Notizen mit Status, Autor, Zeitstempel und Dokumentbezug.</p></div><div class="w-actions"><span class="uk-label">'.count($tenderNotes).' Einträge</span>'.($canEditNotes?'<a class="uk-button w-primary uk-button-small" href="#tender-note-compose" data-tender-note-compose-link><span uk-icon="arrow-down"></span> Notiz hinzufügen</a>':'').'</div></div>';
        if($tenderNotes){
            echo '<div class="w-tender-note-list uk-margin-top">';
            foreach($tenderNotes as $noteRow){
                $noteStatus=(string)($noteRow['status_code'] ?? 'note');
                [$noteStatusLabel,$noteStatusTone]=\App\Services\TenderNoteService::noteStatuses()[$noteStatus] ?? \App\Services\TenderNoteService::noteStatuses()['note'];
                $noteImageIds=array_values(array_filter(array_map('intval',explode(',',(string)($noteRow['image_ids'] ?? '')))));
                $noteBody=\App\Services\TenderNoteService::noteSanitizeHtml((string)$noteRow['body_html'],$noteImageIds);
                $noteEdited=!empty($noteRow['updated_at']) ? '<span class="w-tender-note__edited">Bearbeitet '.e(date('d.m.Y H:i',strtotime((string)$noteRow['updated_at']))).'</span>' : '';
                echo '<article class="w-tender-note"><div class="w-tender-note__meta">'.e(date('d.m.Y H:i',strtotime((string)$noteRow['created_at']))).'<strong>'.e((string)($noteRow['user_name'] ?: 'System')).'</strong>'.Ui::badge($noteStatusLabel,$noteStatusTone).$noteEdited.'</div><div class="w-tender-note__body">'.$noteBody;
                if(!empty($noteRow['document_id']) && !empty($noteRow['document_name'])){
                    echo '<a class="w-tender-note__document" href="/system/tenders/document-download?tender_id='.$id.'&document_id='.(int)$noteRow['document_id'].$tenantQuery.($tenantDetail?'&id='.(int)$id:'').'" target="_blank" rel="noopener"><span uk-icon="file-text"></span>'.e((string)$noteRow['document_name']).'</a>';
                }
                if($canEditNotes){
                    echo '<div class="w-tender-note__actions"><a class="uk-button uk-button-default uk-button-small" href="/system/tenders/note-edit?id='.(int)$noteRow['id'].$tenantQuery.(isset($guideStep)?'&step='.(int)$guideStep:'').'"><span uk-icon="pencil"></span> Bearbeiten</a><form method="post" action="/system/tenders/note-delete" class="uk-display-inline" onsubmit="return confirm(&quot;Notiz und eingebettete Screenshots endgültig löschen?&quot;);">'.csrf_field().self::noteContextFields($noteRow['form_fields'] ?? []).$noteReturnField.'<input type="hidden" name="tender_id" value="'.$id.'"><input type="hidden" name="note_id" value="'.(int)$noteRow['id'].'"><button class="uk-button uk-button-danger uk-button-small" type="submit"><span uk-icon="trash"></span> Löschen</button></form></div>';
                }
                echo '</div></article>';
            }
            echo '</div>';
        }else{
            echo '<div class="w-empty uk-margin-top">Noch keine Notizen vorhanden.</div>';
        }
        echo '</section>';
        if($canEditNotes){
            echo '<section id="tender-note-compose" class="uk-card uk-card-default uk-card-body w-card w-tender-note-editor-card"><div class="w-tender-note-compose-head"><div><h3 class="w-card-title">Notiz hinzufügen</h3><p class="w-card-subtitle">Status, Dokumentbezug, Text und Screenshots in einem Schritt erfassen.</p></div><span class="w-tender-note-shortcut">⌘/Strg + Enter</span></div><form method="post" action="/system/tenders/note-create" data-tender-note-editor>'.csrf_field().self::noteContextFields($noteFields ?? []).$noteReturnField.'<input type="hidden" name="tender_id" value="'.$id.'"><div data-note-image-ids></div><div class="w-tender-note-compose-meta">';
            echo '<div class="wc-field"><label class="wc-field__label" for="tenderNoteStatus">Status</label><select class="wc-select" id="tenderNoteStatus" name="status_code">'; foreach(\App\Services\TenderNoteService::noteStatuses() as $statusCode=>$statusMeta){ echo '<option value="'.e($statusCode).'">'.e((string)$statusMeta[0]).'</option>'; } echo '</select></div>';
            echo '<div class="wc-field"><label class="wc-field__label" for="tenderNoteDocument">Bezug auf Dokument</label><select class="wc-select" id="tenderNoteDocument" name="document_id"><option value="">Kein Dokumentbezug</option>'; foreach($documents as $documentOption){ echo '<option value="'.(int)$documentOption['id'].'">'.e((string)$documentOption['original_name']).' · '.e(\App\Services\TenderDocumentService::documentGroupLabel((string)$documentOption['document_group'])).'</option>'; } echo '</select></div></div>';
            echo '<div class="wc-field uk-margin-small-top"><label class="wc-field__label" for="tenderNoteBody">Notiz</label><textarea class="uk-textarea" id="tenderNoteBody" name="body_html" rows="10" data-note-body data-editorjs="off"></textarea></div>';
            echo '<div class="wc-field uk-margin-small-top"><label class="wc-field__label" for="tenderNoteImagePicker">Bilder oder Screenshots einfügen</label>'.Ui::filePicker('note_image_picker[]','tenderNoteImagePicker',true,'.jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp').'<div class="wc-field__help">Screenshot kopieren, in den Editor klicken und mit Cmd+V (Mac) beziehungsweise Strg+V einfügen. Alternativ Bilder hier ablegen · je Bild maximal 8 MB.</div><div class="w-small w-muted w-tender-note-image-status" data-note-image-status role="status"></div></div>';
            echo '<div class="w-tender-note-compose-actions"><button class="uk-button w-primary uk-margin-small-top" type="submit"><span uk-icon="comment"></span> Notiz speichern</button></div></form></section>';
        }
        echo '</div>';
        if($canEditNotes){
            echo '<script src="/vendor/jodit/jodit.min.js"></script><script src="/assets/admin/tender-note-editor.js?v=6-tenant"></script>';
        }
