<?php use App\Admin\Ui; $presentationOnly=$presentationOnly??false; $ownNewsletterTenant=$ownNewsletterTenant??false; $dispatchTypes=$dispatchTypes??array_keys(\App\Tenancy\TenantNewsletterPolicy::TYPES); \page_start('Empfängerliste erstellen', 'Gefilterte Kundendaten verwenden oder eine Excel-Liste hochladen'); ?>
<link rel="stylesheet" href="/assets/admin/newsletters.css?v=1">
<?php if (!empty($flash)): ?><?= Ui::alert((string)$flash['message'], $flash['type'] === 'danger' ? 'danger' : 'success') ?><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="wc-newsletter-list-form" data-newsletter-source-form>
    <?= \csrf_field() ?><?= \App\Views\NewsletterViewState::fields($newsletterFormFields??[]) ?>
    <section class="wc-section"><div class="wc-section__header"><div><h2 class="wc-section__title">1. Datenquelle</h2><p class="wc-section__subtitle">Die Empfänger werden beim Speichern als nachvollziehbare Momentaufnahme abgelegt.</p></div></div><div class="wc-section__body">
        <?= Ui::textField('name', 'Bezeichnung der Liste', '', ['required'=>true,'maxlength'=>190,'placeholder'=>'z. B. Bestandskunden Österreich']) ?>
        <div class="wc-newsletter-source-choices">
            <label class="wc-newsletter-source-card"><input type="radio" name="source_type" value="customers" checked><span uk-icon="database"></span><strong>Kundendaten</strong><small>Aktive Ansprechpartner nach Land, Sprache, Typ, Abteilung und Tag filtern.</small></label>
            <label class="wc-newsletter-source-card"><input type="radio" name="source_type" value="excel"><span uk-icon="upload"></span><strong>Excel-Liste</strong><small>.xlsx-Datei mit einer Spalte E-Mail und optionalen Personalisierungsfeldern.</small></label>
        </div>
    </div></section>

    <section class="wc-section" data-source-panel="customers"><div class="wc-section__header"><div><h2 class="wc-section__title">2. Kundenfilter</h2><p class="wc-section__subtitle">Leere Filterfelder beziehen alle passenden Werte ein.</p></div></div><div class="wc-section__body"><div class="wc-newsletter-filter-grid">
        <div class="wc-field"><label class="wc-field__label">Kundenstatus</label><select class="wc-select" name="customer_status"><option value="active">Aktiv</option><option value="">Alle</option><option value="inactive">Inaktiv</option><option value="blocked">Gesperrt</option><option value="archived">Archiviert</option></select></div>
        <div class="wc-field"><label class="wc-field__label">Kundentyp</label><select class="wc-select" name="customer_type"><option value="">Alle</option><option value="customer">Kunde</option><option value="prospect">Interessent</option><option value="partner">Partner</option><option value="other">Sonstige</option></select></div>
        <div class="wc-field"><label class="wc-field__label">Land</label><select class="wc-select" name="country_code"><option value="">Alle</option><?php foreach ($countries as $value): ?><option><?= e((string)$value) ?></option><?php endforeach; ?></select></div>
        <div class="wc-field"><label class="wc-field__label">Sprache</label><select class="wc-select" name="language_code"><option value="">Alle</option><?php foreach ($languages as $value): ?><option><?= e((string)$value) ?></option><?php endforeach; ?></select></div>
        <div class="wc-field"><label class="wc-field__label">Abteilung</label><select class="wc-select" name="department"><option value="">Alle</option><?php foreach ($departments as $value): ?><option><?= e((string)$value) ?></option><?php endforeach; ?></select></div>
        <div class="wc-field"><label class="wc-field__label">Unternehmens-Tag</label><select class="wc-select" name="tag_id"><option value="0">Alle</option><?php foreach ($tags as $tag): ?><option value="<?= (int)$tag['id'] ?>"><?= e((string)$tag['name']) ?></option><?php endforeach; ?></select></div>
    </div><div class="wc-newsletter-checks"><?= Ui::checkbox('primary_only','Nur Hauptansprechpartner',false,'1','Reduziert jeden Kunden auf als primär markierte Kontakte.') ?><?= Ui::checkbox('include_company_email','Allgemeine Firmenadresse ergänzen',false,'1','Nimmt zusätzlich die E-Mail-Adresse aus den Unternehmensgrunddaten auf.') ?></div></div></section>

    <section class="wc-section" data-source-panel="excel" hidden><div class="wc-section__header"><div><h2 class="wc-section__title">2. Excel-Datei</h2><p class="wc-section__subtitle">Alle Spalten der Excel-Datei werden vollständig übernommen und als Personalisierungsvariablen angeboten. Eine Spalte „E-Mail“ ist verpflichtend.</p></div></div><div class="wc-section__body"><?= Ui::filePicker('workbook','newsletterWorkbook',false,'.xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet') ?><div class="wc-field__help">Maximal 20 MB und 50.000 gültige Empfänger. Ungültige und doppelte E-Mail-Adressen werden übersprungen. Beispiel: „Ausstellername“ wird zu <code>{ausstellername}</code>, „Datensatz-ID“ zu <code>{datensatz_id}</code>.</div></div></section>
    <div class="wc-actions wc-newsletter-form-actions"><?= Ui::button('Abbrechen','/system/newsletters','ghost','close') ?><?= Ui::button('Empfängerliste erstellen','','primary','check',['type'=>'submit']) ?></div>
</form>
<script src="/assets/admin/newsletters.js?v=be465547eb023b72"></script>
<?php \page_end(); ?>
