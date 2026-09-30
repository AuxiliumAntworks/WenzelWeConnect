<?php
use App\Services\TenderCatalogService;
$detailUrl=static fn(string $path,array $extra=[]):string=>'/system/tenders/'.$path.'?'.http_build_query(['id'=>$id,'tenant'=>$tenant]+$extra);
?>
<div class="w-actionbar"><div><h2 class="w-card-title uk-margin-remove"><?= e($t['title']) ?></h2><p class="w-card-subtitle uk-margin-small-top"><?= e($t['customer_name']) ?> · <?= e(TenderCatalogService::statusLabel($t['status_code'])) ?></p></div><div class="w-actions">
<?php if($canDocuments): ?>
<a class="uk-button uk-button-default" href="<?= e($detailUrl('approval-workflow')) ?>"><span uk-icon="check"></span> Zur Freigabe senden</a>
<a class="uk-button w-primary" href="<?= e($detailUrl('delivery')) ?>"><span uk-icon="mail"></span> Ergebnisdokumente dem Kunden senden</a>
<a class="uk-button uk-button-default" href="<?= e($detailUrl('approval-workflow')) ?>"><span uk-icon="upload"></span> Portal-Upload dokumentieren</a>
<?php endif; ?>
<?php if($canWrite): ?><a class="uk-button uk-button-default" href="<?= e($detailUrl('edit')) ?>"><span uk-icon="pencil"></span> Bearbeiten</a><?php endif; ?>
<?php if($canDocuments): ?><a class="uk-button uk-button-default" href="<?= e($detailUrl('approval-check')) ?>">Freigabevorprüfung</a><?php endif; ?>
</div></div>
