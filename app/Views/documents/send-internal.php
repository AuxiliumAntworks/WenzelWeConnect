<?php
declare(strict_types=1);
use App\Admin\Ui;
use App\Services\{CustomerDocumentActionText,EditorVariableCatalogService,PersonNameService};

/** Nutzerauftrag 26.11.2026: „Dokument intern senden“ mit dem Funktionsumfang von „Angebot intern senden“. */
$posted=$posted??[];$fieldErrors=$fieldErrors??[];
$showUrl='/system/documents/show?'.http_build_query(['id'=>$id,'tenant'=>$tenant]);
$assetVersion=static fn(string $file):string=>substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/'.$file),0,16);
$people=PersonNameService::forList($recipients);
$selectedIds=static function(string $field) use ($posted): array {
    $values=is_array($posted[$field]??null)?$posted[$field]:[];
    return array_values(array_filter(array_map('intval',$values)));
};
$recipientList=static function(string $field,string $label,string $help,bool $required) use ($people,$selectedIds,$fieldErrors): string {
    $selected=$selectedIds($field);if(!$selected)$selected=[0];
    $error=(string)($fieldErrors[$field]??'');$errorId='document-mail-'.$field.'-error';
    $html='<div class="wc-field wc-form-grid__full" data-recipient-list="'.e($field).'"'.($error!==''?' data-field-error="'.e($errorId).'"':'').'>';
    // Drei Rasterzeilen der Feldkomponente: Beschriftung, Bedienbereich (Livesuchen, Hinzufügen, Fehler), Hilfetext.
    $html.='<span class="wc-field__label" data-recipient-heading>'.e($label).($required?' *':'').'</span><div class="wc-recipient-control"><div data-recipient-choices>';
    foreach($selected as $value){
        $html.='<div class="wc-recipient-choice"><label class="uk-hidden-visually">'.e($label).'</label><select class="uk-select" name="'.e($field).'[]"'.($required?' data-recipient-required="1"':'').'><option value="">Bitte wählen</option>';
        foreach($people as $person)$html.='<option value="'.(int)$person['id'].'" data-email="'.e((string)$person['email']).'"'.((int)$person['id']===$value?' selected':'').'>'.e((string)$person['name']).'</option>';
        $html.='</select><button type="button" class="uk-button uk-button-default uk-button-small" data-recipient-remove hidden aria-label="'.e($label).' entfernen">Entfernen</button></div>';
    }
    $html.='</div><div><button type="button" class="uk-button uk-button-default uk-button-small" data-recipient-add hidden><span uk-icon="plus"></span> Weitere Person hinzufügen</button></div>';
    if($error!=='')$html.='<div class="wc-field__error" id="'.e($errorId).'" role="alert">'.e($error).'</div>';
    return $html.'</div><div class="wc-field__help">'.e($help).'</div></div>';
};
$fieldError=static function(string $field) use ($fieldErrors): string {
    $error=(string)($fieldErrors[$field]??'');
    return $error===''?'':'<div class="wc-field__error" id="document-mail-'.e($field).'-error" role="alert">'.e($error).'</div>';
};
$invalid=static fn(string $field):string=>isset($fieldErrors[$field])?' aria-invalid="true" aria-describedby="document-mail-'.e($field).'-error"':'';
$documentLabel=trim((string)($document['document_number']??'').' · '.(string)(($document['subject']??'')?:($document['title']??'')),' ·');
$attachmentLabel=(string)($document['document_type']??'')==='letter'?'Anschreiben als PDF':'Originaldatei: '.(string)(($document['original_name']??'')?:($document['title']??''));
$statusLabels=['pending'=>'Ausstehend','sending'=>'Übertragung läuft','sent'=>'Versendet','uncertain'=>'Ausgang ungeklärt','failed'=>'Nicht versendet','skipped'=>'Übersprungen'];

page_back_action($showUrl,'Zurück zum Dokument');
page_start('Dokument intern senden',$documentLabel);
?>
<link rel="stylesheet" href="/assets/admin/document-internal-mail.css?v=<?= e($assetVersion('document-internal-mail.css')) ?>">
<?php if(!empty($_GET['saved'])): ?><?php Ui::toast('Der Entwurf wurde gespeichert.','success','Entwurf gespeichert'); ?><?php endif; ?>
<?php if(!empty($mailError)): ?><?= Ui::alert((string)$mailError,'danger','Nicht versendet') ?><?php endif; ?>
<?php if($externalMailBlocked): ?><?= Ui::alert('Externer Versand bleibt in der lokalen Testinstallation gesperrt.','info') ?><?php endif; ?>
<form method="post" action="/system/documents/send-internal?<?= e(http_build_query(['id'=>$id,'tenant'=>$tenant])) ?>" class="wc-stack wc-stack--vertical" data-document-internal-mail novalidate>
    <?= csrf_field() ?><input type="hidden" name="context" value="<?= e($mailForm['context']) ?>"><input type="hidden" name="signature" value="<?= e($mailForm['signature']) ?>">
    <input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="document_text_format" value="<?= e(CustomerDocumentActionText::FORMAT) ?>">
    <section class="wc-section">
        <header class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="users"></span><div class="wc-section__heading"><h2 class="wc-section__title">Absender und Empfänger</h2><p class="wc-section__subtitle">Eine Mail an alle ausgewählten Personen. Auswählbar sind aktive Mitglieder dieses Mandanten, die das Dokument sehen und herunterladen dürfen.</p></div></header>
        <div class="wc-section__body"><div class="wc-form-grid">
            <div class="wc-field wc-form-grid__full">
                <?php if($senderOptions): ?><?= \App\Views\M365MailboxRenderer::senderSelect($senderOptions,$senderSelected) ?>
                <?php else: ?><span class="wc-field__label">Absender</span><div class="wc-field__value">Systemadresse des Mandanten</div><div class="wc-field__help">Für Sie ist kein Microsoft-Postfach für diesen Mandanten freigegeben.</div><?php endif; ?>
            </div>
            <?= $recipientList('to_user_ids','An','Weitere Personen über „Weitere Person hinzufügen“.',true) ?>
            <?= $recipientList('cc_user_ids','CC','Optional.',false) ?>
            <?= $recipientList('bcc_user_ids','BCC','Optional.',false) ?>
            <div class="wc-field"><label class="wc-field__label" for="document-mail-reply-to">Reply-To / Antwortadresse</label><div><input class="wc-input" type="email" id="document-mail-reply-to" name="reply_to_email" value="<?= e((string)($posted['reply_to_email']??$replyToDefault)) ?>"<?= $invalid('reply_to_email') ?>><?= $fieldError('reply_to_email') ?></div><div class="wc-field__help">Kann vor dem Versand angepasst werden.</div></div>
            <div class="wc-field"><span class="wc-field__label">Archiv-BCC</span><div class="wc-field__value"><?= e($archiveBcc!==''?$archiveBcc:'nicht gesetzt') ?></div><div class="wc-field__help">Wird aus den Mail-Einstellungen automatisch ergänzt.</div></div>
        </div></div>
    </section>
    <section class="wc-section">
        <header class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="mail"></span><div class="wc-section__heading"><h2 class="wc-section__title">Nachricht</h2><p class="wc-section__subtitle">Anhang: <?= e($attachmentLabel) ?> · Die Mail enthält zusätzlich den Button „Dokument im System öffnen“.</p></div></header>
        <div class="wc-section__body"><div class="wc-form-grid">
            <div class="wc-field wc-form-grid__full"><label class="wc-field__label" for="document-mail-subject">Betreff *</label><input class="wc-input" id="document-mail-subject" name="subject" maxlength="255" required value="<?= e((string)($posted['subject']??$subjectDefault)) ?>"<?= $invalid('subject') ?>><?= $fieldError('subject') ?></div>
            <div class="wc-field wc-form-grid__full"><label class="wc-field__label" for="document-mail-message">Nachricht *</label><textarea class="wc-textarea" id="document-mail-message" name="mail_message" rows="8" data-editorjs="on" data-editor-type="mail" data-editor-preserve-lines="1"<?= EditorVariableCatalogService::attributes(CustomerDocumentActionText::catalog()) ?><?= $invalid('mail_message') ?> aria-required="true"><?= e((string)($posted['mail_message']??$bodyDefault)) ?></textarea><?= $fieldError('mail_message') ?></div>
            <div class="wc-field wc-form-grid__full"><div class="wc-field__help">Kopie an mich: <?= $userCopyEnabled?'aktiv':'inaktiv' ?> · Betreffpräfix der Kopie: <code><?= e($userCopyPrefix) ?></code></div></div>
        </div></div>
    </section>
    <div class="wc-actions">
        <?= Ui::button('Intern senden','','primary','mail',['type'=>'submit','disabled'=>$externalMailBlocked||!$recipients]) ?>
        <?= Ui::button('Abbrechen',$showUrl,'secondary') ?>
    </div>
    <?php if(!$recipients): ?><?= Ui::alert('Für dieses Dokument ist kein aktives Mandantenmitglied mit Lese- und Downloadrecht und gültiger E-Mail-Adresse verfügbar.','warning') ?><?php endif; ?>
</form>
<section class="wc-section uk-margin-top">
    <header class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="history"></span><div class="wc-section__heading"><h2 class="wc-section__title">Interner Versandverlauf</h2></div></header>
    <div class="wc-section__body"><div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th>Zeitpunkt</th><th>Empfänger</th><th>Status</th><th>Benutzer / Absender</th><th>Anhang</th></tr></thead><tbody>
    <?php foreach($history as $row): ?><tr>
        <td data-label="Zeitpunkt"><?= e(date('d.m.Y H:i',strtotime((string)$row['created_at']))) ?></td>
        <td data-label="Empfänger"><?= e((string)$row['recipient']) ?><?php if(!empty($row['cc_recipients'])): ?><div class="w-small w-muted">CC: <?= e((string)$row['cc_recipients']) ?></div><?php endif; ?><div class="w-small w-muted"><?= e((string)$row['subject']) ?></div></td>
        <td data-label="Status"><?= Ui::badge($statusLabels[$row['status']]??(string)$row['status'],$row['status']==='sent'?'success':(in_array($row['status'],['uncertain','sending'],true)?'warning':'neutral')) ?></td>
        <td data-label="Benutzer / Absender"><?= e((string)($row['actor_name']?:'—')) ?><div class="w-small w-muted">Von: <?= e((string)($row['from_email']?:'—')) ?></div></td>
        <td data-label="Anhang"><?= e((string)($row['attachment_name']?:'—')) ?></td>
    </tr><?php endforeach; ?>
    <?php if(!$history): ?><tr><td colspan="5"><div class="w-empty">Noch kein interner Versand protokolliert.</div></td></tr><?php endif; ?>
    </tbody></table></div><?php if(array_filter($history,static fn(array $r):bool=>in_array($r['status'],['uncertain','sending'],true))): ?><p class="w-small w-muted uk-margin-small-top">Ungeklärte Versuche werden auf der Dokumentseite unter „Versandklärung“ geprüft.</p><?php endif; ?></div>
</section>
<script src="/assets/admin/document-internal-mail.js?v=<?= e($assetVersion('document-internal-mail.js')) ?>" defer></script>
<?php page_end(); ?>
