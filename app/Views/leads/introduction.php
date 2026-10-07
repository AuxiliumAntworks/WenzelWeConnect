<?php declare(strict_types=1);
$introductionUrl=static fn(string $url):string=>\App\Tenancy\LeadRequestContext::url($url);
page_start('Vorstellung senden', 'Unternehmen, Empfänger und Vorstellungsvorlage auswählen');
?>
<div class="w-actionbar">
    <div><h2 class="w-card-title">Vorstellung vorbereiten</h2><p class="w-card-subtitle">Bereiten Sie eine persönliche Unternehmensvorstellung vor und bearbeiten Sie diese anschließend im Mail-Editor.</p></div>
    <div class="w-actions"><a class="uk-button uk-button-default" href="<?= e($introductionUrl('/system/leads')) ?>"><span uk-icon="arrow-left"></span> Zu den Leads</a></div>
</div>
<?php if (is_array($flash ?? null)): ?>
    <div class="uk-alert-danger" role="alert"><?= e((string)$flash['message']) ?></div>
<?php endif; ?>
<form method="post" action="/system/leads/introduction" class="uk-card uk-card-default uk-card-body w-card" id="leadIntroductionForm">
    <?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><?= \App\Views\NewsletterViewState::fields() ?>
    <div class="uk-grid uk-grid-medium uk-child-width-1-2@m" uk-grid>
        <div class="uk-margin-bottom">
            <label for="introductionCustomerSearch">Unternehmen *</label>
            <input class="uk-input" type="search" id="introductionCustomerSearch" required>
            <input type="hidden" name="customer_id" id="introductionCustomerId">
        </div>
        <div class="uk-margin-bottom">
            <label for="introductionContactSearch">Ansprechpartner (optional)</label>
            <input class="uk-input" type="search" id="introductionContactSearch" disabled>
            <input type="hidden" name="customer_contact_id" id="introductionContactId" disabled>
            <p class="w-small w-muted">Ohne Ansprechpartner wird die allgemeine E-Mail-Adresse des Unternehmens verwendet.</p>
        </div>
    </div>
    <div class="uk-margin">
        <label for="introductionTemplate">Vorstellungsvorlage *</label>
        <select class="uk-select" name="template_id" id="introductionTemplate" required>
            <option value="">Bitte wählen</option>
            <?php foreach ($templates as $template): ?>
                <option value="<?= (int)$template['id'] ?>"><?= e((string)$template['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php if (!$templates): ?>
        <div class="uk-alert-warning" role="status">Es ist noch keine Vorlage der Kategorie „Vorstellung“ vorhanden. Legen Sie zuerst eine Vorstellungsvorlage an.</div>
    <?php endif; ?>
    <p class="w-small w-muted">Der offene Mail-Lead wird erst bei erfolgreicher Übergabe an die Versandqueue angelegt. Entwürfe und Testmails erzeugen keinen Lead.</p>
    <div class="w-actions">
        <button class="uk-button w-primary" type="submit" <?= !$templates ? 'disabled' : '' ?>><span uk-icon="forward"></span> Im Editor öffnen</button>
        <a class="uk-button uk-button-default" href="<?= e($introductionUrl('/system/newsletters/templates/create?category=presentation')) ?>"><span uk-icon="plus"></span> Neue Vorstellungsvorlage</a>
    </div>
    <noscript><p class="uk-alert-warning">Bitte JavaScript aktivieren, um Unternehmen und Ansprechpartner auszuwählen.</p></noscript>
</form>
<script src="/assets/admin/lead-introduction.js?v=<?= substr(hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/lead-introduction.js'),0,16) ?>" defer></script>
<?php page_end(); ?>
