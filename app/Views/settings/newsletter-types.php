<?php
use App\Admin\Ui;
use App\Tenancy\TenantNewsletterPolicy;
// SettingsNavigation supplies the shared header back action for this settings path.
page_start('Newsletter-Versandarten', 'Erlaubte Versandarten je Mandant festlegen.', compact: true);
?>
<div class="w-tabs-shell"><nav class="w-tabs-nav wc-tenant-switcher" aria-label="Mandanten">
<?php foreach ($panel['contexts'] as $context): ?>
<a class="w-tab-button" href="/system/settings/newsletter-types?tenant=<?= (int)$context['id'] ?>"<?= (int)$context['id'] === $tenant ? ' aria-current="page"' : '' ?>><?= e($context['name']) ?></a>
<?php endforeach; ?>
</nav></div>
<?php if ($error !== ''): ?><?= Ui::alert($error, 'warning') ?><?php endif; ?>
<?php if (isset($_GET['saved'])): alert_saved(); endif; ?>
<form class="wc-stack wc-stack--vertical" method="post" action="/system/settings/newsletter-types?tenant=<?= $tenant ?>">
<?= csrf_field() ?>
<?php foreach ($fields as $key => $value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<section class="wc-section">
<header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title"><?= e($panel['target']['name']) ?> · Versandarten</h2></div></header>
<div class="wc-section__body"><div class="wc-form-grid">
<?php foreach (TenantNewsletterPolicy::TYPES as $key => $label): ?>
<div class="wc-field"><label class="wc-field__label" for="newsletter-type-<?= e($key) ?>"><?= e($label) ?></label>
<label class="wc-check"><input class="wc-check__control" type="checkbox" id="newsletter-type-<?= e($key) ?>" name="types[]" value="<?= e($key) ?>"<?= in_array($key, $panel['target']['types'], true) ? ' checked' : '' ?>><span class="wc-check__text">Freigegeben</span></label></div>
<?php endforeach; ?>
</div></div>
</section>
<div class="wc-actions"><?= Ui::button('Speichern', '', 'primary', 'check', ['data-tenant-save' => '', 'type' => 'submit']) ?></div>
</form>
<?php page_end(); ?>
