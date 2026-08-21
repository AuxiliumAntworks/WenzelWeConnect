<?php
use App\Admin\Ui;
$isDraft = !$campaign || (string)$campaign['status'] === 'draft';
$companyPreset = !$campaign && ($preset ?? '') === 'company_presentation';
$selectedList = (int)($campaign['list_id'] ?? $_GET['list_id'] ?? 0);
$blocks = (array)($campaign['blocks'] ?? ($companyPreset ? [['type'=>'text','text'=>'Guten Tag {vorname} {nachname},','url'=>''],['type'=>'text','text'=>'anbei erhalten Sie unsere Firmenvorstellung. Für Rückfragen stehen wir gerne zur Verfügung.','url'=>'']] : [['type'=>'heading','text'=>'Hallo {vorname},','url'=>''],['type'=>'text','text'=>'hier steht Ihr Newsletter-Inhalt.','url'=>'']]));
$status = (string)($campaign['status'] ?? 'draft');
$statusLabel = ['draft'=>'Entwurf','queued'=>'In Queue','sending'=>'Wird versendet','sent'=>'Versendet','failed'=>'Fehlgeschlagen'][$status] ?? $status;
\page_start($campaign ? (string)$campaign['title'] : 'Neue Newsletter-Kampagne', 'Inhalte in Blöcken aufbauen, personalisieren und vor dem Versand prüfen', null, 'Newsletter · Kampagne');
?>
<link rel="stylesheet" href="/assets/admin/newsletters.css?v=1">
<?php if (!empty($flash)): ?><?= Ui::alert((string)$flash['message'], $flash['type'] === 'danger' ? 'danger' : 'success') ?><?php endif; ?>
<div class="wc-actions wc-newsletter-page-actions"><?= Ui::button('Zur Übersicht','/admin/newsletters','ghost','arrow-left') ?><?= Ui::badge($statusLabel, $status==='sent' ? 'success' : ($status==='failed' ? 'danger' : ($status==='draft' ? 'neutral' : 'warning'))) ?></div>

<?php if (!$isDraft): ?>
<section class="wc-focus-surface"><div><span class="wc-focus-surface__eyebrow">Versandstatus</span><h2><?= (int)$campaign['sent_count'] ?> von <?= (int)$campaign['recipient_count'] ?> versendet</h2><p><?= (int)$campaign['failed_count'] ?> fehlgeschlagen. Inhalte und Zielgruppe sind nach Übergabe an die Queue gesperrt.</p></div></section>
<?php endif; ?>

<div class="wc-newsletter-editor-layout" data-newsletter-editor>
<div>
<form method="post" enctype="multipart/form-data" id="newsletterCampaignForm" data-newsletter-campaign-form>
    <?= \csrf_field() ?><input type="hidden" name="id" value="<?= (int)($campaign['id'] ?? 0) ?>"><input type="hidden" name="content_json" value="<?= e(json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" data-newsletter-content>
    <section class="wc-section"><div class="wc-section__header"><div><h2 class="wc-section__title">Mail-Design</h2><p class="wc-section__subtitle">Darstellung und Empfängerwirkung vor dem Aufbau festlegen.</p></div></div><div class="wc-section__body"><div class="wc-newsletter-design-choices">
        <?php $selectedDesign=(string)($campaign['design_style'] ?? ($companyPreset ? 'info_mail' : 'newsletter_classic')); ?>
        <label class="wc-newsletter-design-card"><input type="radio" name="design_style" value="newsletter_classic"<?= $selectedDesign==='newsletter_classic'?' checked':'' ?><?= !$isDraft?' disabled':'' ?>><span uk-icon="image"></span><strong>Newsletter klassisch</strong><small>Markanter Kartenrahmen und verpflichtender Abmeldelink.</small></label>
        <label class="wc-newsletter-design-card"><input type="radio" name="design_style" value="newsletter_compact"<?= $selectedDesign==='newsletter_compact'?' checked':'' ?><?= !$isDraft?' disabled':'' ?>><span uk-icon="file-text"></span><strong>Newsletter kompakt</strong><small>Reduzierte, helle Darstellung mit verpflichtender Abmeldung.</small></label>
        <label class="wc-newsletter-design-card"><input type="radio" name="design_style" value="info_mail"<?= $selectedDesign==='info_mail'?' checked':'' ?><?= !$isDraft?' disabled':'' ?>><span uk-icon="mail"></span><strong>Info-Mail</strong><small>Reguläre Mailoptik ohne Newsletter-Footer und ohne Abmeldung.</small></label>
    </div><div class="wc-alert wc-alert--warning" data-info-mail-notice<?= $selectedDesign!=='info_mail'?' hidden':'' ?>><span uk-icon="warning"></span><div><strong class="wc-alert__title">Nur für notwendige Information</strong> Info-Mails verwenden dieselben definierten Kunden- oder Excel-Listen, ignorieren aber Newsletter-Abmeldungen. Nicht für Werbung verwenden.</div></div></div></section>
    <section class="wc-section"><div class="wc-section__header"><div><h2 class="wc-section__title">Kampagnendaten</h2><p class="wc-section__subtitle">Interner Name, Betreff und Empfängerquelle</p></div></div><div class="wc-section__body"><div class="wc-newsletter-meta-grid">
        <?= Ui::textField('title','Interner Kampagnenname',(string)($campaign['title'] ?? ($companyPreset ? 'Firmenvorstellung' : '')),['required'=>true,'maxlength'=>190,'disabled'=>!$isDraft]) ?>
        <?= Ui::textField('subject','E-Mail-Betreff',(string)($campaign['subject'] ?? ($companyPreset ? 'Firmenvorstellung Wenzel Logistics' : '')),['required'=>true,'maxlength'=>255,'disabled'=>!$isDraft]) ?>
        <?= Ui::textField('preview_text','Vorschautext',(string)($campaign['preview_text'] ?? ''),['maxlength'=>255,'disabled'=>!$isDraft], 'Wird in vielen Posteingängen neben dem Betreff angezeigt.') ?>
        <div class="wc-field"><label class="wc-field__label">Empfängerquelle</label><div class="wc-newsletter-recipient-mode"><label><input type="radio" name="recipient_mode" value="list"<?= (string)($campaign['recipient_mode'] ?? ($companyPreset ? 'direct' : 'list'))==='list'?' checked':'' ?><?= !$isDraft?' disabled':'' ?>> Definierte Kunden-/Excel-Liste</label><label><input type="radio" name="recipient_mode" value="direct"<?= (string)($campaign['recipient_mode'] ?? ($companyPreset ? 'direct' : 'list'))==='direct'?' checked':'' ?><?= !$isDraft?' disabled':'' ?>> Empfänger direkt eingeben</label></div></div>
        <div class="wc-field" data-recipient-panel="list"><label class="wc-field__label" for="newsletterList">Empfängerliste</label><select class="wc-select" id="newsletterList" name="list_id" required<?= !$isDraft ? ' disabled' : '' ?>><option value="">Bitte auswählen</option><?php foreach ($lists as $list): ?><option value="<?= (int)$list['id'] ?>"<?= $selectedList===(int)$list['id'] ? ' selected' : '' ?>><?= e((string)$list['name']) ?> · <?= number_format((int)$list['recipient_count'],0,',','.') ?> Empfänger</option><?php endforeach; ?></select></div>
        <div class="wc-field" data-recipient-panel="direct" hidden><label class="wc-field__label" for="newsletterDirectRecipients">Direkte Empfänger</label><textarea class="wc-textarea" id="newsletterDirectRecipients" name="direct_recipients" rows="4" data-editorjs="off" data-plain-text="1" placeholder="name@firma.at oder Max Muster &lt;max@firma.at&gt;"<?= !$isDraft?' disabled':'' ?>><?= e(implode("\n",array_map(static fn(array $recipient): string => trim(($recipient['first_name'] ?? '').' '.($recipient['last_name'] ?? '')) !== '' ? trim(($recipient['first_name'] ?? '').' '.($recipient['last_name'] ?? '')).' <'.$recipient['email'].'>' : $recipient['email'],(array)($campaign['direct_recipients'] ?? [])))) ?></textarea><div class="wc-field__help">Mehrere Adressen mit Zeilenumbruch, Komma oder Semikolon trennen.</div></div>
    </div><details class="wc-newsletter-optional"><summary>Absender und Antwortadresse anpassen</summary><div class="wc-newsletter-meta-grid">
        <?= Ui::textField('sender_name','Absendername',(string)($campaign['sender_name'] ?? ''),['maxlength'=>190,'disabled'=>!$isDraft], 'Leer verwendet die zentrale Mail-Einstellung.') ?>
        <?= Ui::textField('reply_to','Reply-To',(string)($campaign['reply_to'] ?? ''),['type'=>'email','maxlength'=>320,'disabled'=>!$isDraft], 'Leer verwendet die zentrale Mail-Einstellung.') ?>
    </div></details></div></section>

    <section class="wc-section"><div class="wc-section__header"><div><h2 class="wc-section__title">Inhalt</h2><p class="wc-section__subtitle">Blöcke hinzufügen, verschieben und direkt in der Vorschau prüfen.</p></div></div><div class="wc-section__body">
        <div class="wc-newsletter-variables"><strong>Personalisierung:</strong> <code>{vorname}</code> <code>{nachname}</code> <code>{firma}</code> <code>{email}</code> <code>{jahr}</code> <code>{absender}</code></div>
        <div class="wc-newsletter-block-list" data-newsletter-blocks>
        <?php foreach ($blocks as $index=>$block): ?><article class="wc-newsletter-block" data-newsletter-block>
            <div class="wc-newsletter-block__toolbar"><label>Blocktyp <select class="wc-select wc-newsletter-block__type" data-block-type<?= !$isDraft ? ' disabled' : '' ?>><option value="heading"<?= $block['type']==='heading'?' selected':'' ?>>Überschrift</option><option value="text"<?= $block['type']==='text'?' selected':'' ?>>Text</option><option value="button"<?= $block['type']==='button'?' selected':'' ?>>Button</option><option value="divider"<?= $block['type']==='divider'?' selected':'' ?>>Trennlinie</option></select></label><?php if ($isDraft): ?><div class="wc-actions"><button class="wc-button wc-button--ghost wc-button--icon" type="button" data-block-up aria-label="Nach oben" uk-icon="arrow-up"></button><button class="wc-button wc-button--ghost wc-button--icon" type="button" data-block-down aria-label="Nach unten" uk-icon="arrow-down"></button><button class="wc-button wc-button--danger wc-button--icon" type="button" data-block-remove aria-label="Entfernen" uk-icon="trash"></button></div><?php endif; ?></div>
            <div class="wc-field" data-block-text-wrap<?= $block['type']==='divider'?' hidden':'' ?>><label class="wc-field__label">Text</label><textarea class="wc-textarea" rows="<?= $block['type']==='text'?6:2 ?>" data-block-text data-editorjs="off" data-plain-text="1"<?= !$isDraft?' disabled':'' ?>><?= e((string)($block['text'] ?? '')) ?></textarea></div>
            <div class="wc-field" data-block-url-wrap<?= $block['type']!=='button'?' hidden':'' ?>><label class="wc-field__label">Zieladresse (https://)</label><input class="wc-input" type="url" data-block-url value="<?= e((string)($block['url'] ?? '')) ?>" placeholder="https://…"<?= !$isDraft?' disabled':'' ?>></div>
        </article><?php endforeach; ?>
        </div>
        <?php if ($isDraft): ?><div class="wc-actions wc-newsletter-add-actions"><button class="wc-button wc-button--secondary" type="button" data-add-block="heading"><span uk-icon="header"></span> Überschrift</button><button class="wc-button wc-button--secondary" type="button" data-add-block="text"><span uk-icon="file-text"></span> Text</button><button class="wc-button wc-button--secondary" type="button" data-add-block="button"><span uk-icon="link"></span> Button</button><button class="wc-button wc-button--ghost" type="button" data-add-block="divider"><span uk-icon="minus"></span> Trennlinie</button></div><?php endif; ?>
    </div></section>
    <section class="wc-section"><div class="wc-section__header"><div><h2 class="wc-section__title">Anhänge</h2><p class="wc-section__subtitle">Zum Beispiel Firmenvorstellung, Produktblatt oder Preisübersicht.</p></div></div><div class="wc-section__body">
    <?php if (!empty($campaign['attachments'])): ?><div class="wc-newsletter-attachment-list"><?php foreach ($campaign['attachments'] as $attachment): ?><label class="wc-check"><input class="wc-check__control" type="checkbox" name="remove_attachment_ids[]" value="<?= (int)$attachment['id'] ?>"<?= !$isDraft?' disabled':'' ?>><span class="wc-check__text"><strong><?= e((string)$attachment['original_name']) ?></strong><small><?= number_format((int)$attachment['size_bytes']/1024,1,',','.') ?> KB · zum Entfernen markieren</small></span></label><?php endforeach; ?></div><?php endif; ?>
    <?php if ($isDraft): ?><?= Ui::filePicker('attachments[]','newsletterAttachments',true,'.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png') ?><div class="wc-field__help">Maximal fünf Dateien, 15 MB je Datei und 30 MB gemeinsam.</div><?php endif; ?>
    </div></section>
    <?php if ($isDraft): ?><div class="wc-actions wc-newsletter-form-actions"><?= Ui::button('Entwurf speichern','','primary','check',['type'=>'submit']) ?></div><?php endif; ?>
</form>

<?php if ($campaign && $isDraft): ?>
<?php $targetCount=(string)($campaign['recipient_mode'] ?? 'list')==='direct' ? count((array)($campaign['direct_recipients'] ?? [])) : (int)$campaign['list_recipient_count']; ?>
<section class="wc-card wc-newsletter-delivery-actions"><div class="wc-card__header"><div><h2 class="wc-card__title">Prüfen und versenden</h2><p class="wc-card__subtitle">Zuerst Testmail senden, danach die unveränderliche Versandwarteschlange erstellen.</p></div></div>
<form method="post" action="/admin/newsletters/campaigns/test" class="wc-newsletter-test-form"><?= \csrf_field() ?><input type="hidden" name="id" value="<?= (int)$campaign['id'] ?>"><?= Ui::textField('email','Test-E-Mail-Adresse','',['type'=>'email','required'=>true,'placeholder'=>'name@firma.at']) ?><?= Ui::button('Testmail senden','','secondary','mail',['type'=>'submit']) ?></form>
<form method="post" action="/admin/newsletters/campaigns/queue" onsubmit="return confirm('Kampagne mit <?= $targetCount ?> Empfängern verbindlich in die Versandwarteschlange stellen?');"><?= \csrf_field() ?><input type="hidden" name="id" value="<?= (int)$campaign['id'] ?>"><?= Ui::button('Versand in Queue stellen','','primary','play',['type'=>'submit']) ?></form>
</section>
<?php endif; ?>
</div>

<aside class="wc-newsletter-preview"><div class="wc-newsletter-preview__head"><strong>Live-Vorschau</strong><span>Desktopbreite</span></div><?php if ($campaign): ?><iframe title="Newsletter-Vorschau" src="/admin/newsletters/campaigns/preview?id=<?= (int)$campaign['id'] ?>" data-newsletter-preview-frame></iframe><?php else: ?><iframe title="Newsletter-Vorschau" src="about:blank" data-newsletter-preview-frame></iframe><?php endif; ?></aside>
</div>
<script src="/assets/admin/newsletters.js?v=1"></script>
<?php \page_end(); ?>
