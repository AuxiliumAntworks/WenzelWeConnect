<?php $newsLink = \App\Services\NewsLinkService::forDisplay($news['link_url'] ?? ''); ?>
<?php if ($newsLink !== ''): ?>
<a class="wc-button wc-button--secondary" href="<?= e($newsLink) ?>" target="_blank" rel="noopener noreferrer" title="Link in neuem Tab öffnen">Link öffnen <span uk-icon="icon: link-external" aria-hidden="true"></span></a>
<?php endif; ?>
