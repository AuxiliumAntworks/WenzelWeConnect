<?php
use App\Tenancy\TenantDesignParameterContext as ParameterContext;
use App\Tenancy\TenantDesignParameterCatalog as ParameterCatalog;
if (!ParameterContext::active()) return;
$parameterPanel=ParameterContext::panel();$parameterScope=$parameterPanel['scope'];$parameterPage=$parameterPanel['page'];
$parameterPostPath='/system/settings/'.($parameterPage==='design-system'?'design-system/spacing':$parameterPage).'?scope='.$parameterScope;
$parameterHash=static fn(string $file):string=>substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/'.$file),0,16);
?>
<link rel="stylesheet" href="/assets/admin/tenant-design-parameters.css?v=<?= e($parameterHash('tenant-design-parameters.css')) ?>">
<link rel="stylesheet" href="/assets/admin/tenant-design.css?v=<?= e($parameterHash('tenant-design.css')) ?>">
<script src="/assets/admin/tenant-design-parameters.js?v=<?= e($parameterHash('tenant-design-parameters.js')) ?>" defer></script>
<div class="w-tabs-shell"><nav class="w-tabs-nav wc-tenant-switcher" aria-label="Mandantendesign">
<?php foreach($parameterPanel['contexts'] as $parameterTenant): ?><a class="w-tab-button" href="<?= e('/system/settings/'.$parameterPage.'?scope='.(int)$parameterTenant['scope_id']) ?>" <?= (int)$parameterTenant['scope_id']===$parameterScope?'aria-current="page"':'' ?>><?= e($parameterTenant['name']) ?></a><?php endforeach; ?>
</nav></div>
<div class="wc-actions"><?= \App\Admin\Ui::button('PDF-Vorschau','/system/settings/design-patterns?'.http_build_query(['scope'=>$parameterScope,'mode'=>'pdf']),'secondary','file-pdf') ?></div>
<p class="wc-field__help">Designkontext: <strong><?php foreach($parameterPanel['contexts'] as $parameterTenant)if((int)$parameterTenant['scope_id']===$parameterScope)echo e($parameterTenant['name']); ?></strong>. Änderungen werden im ausgewählten Designprofil gespeichert. Der Arbeitsmandant bleibt unverändert.</p>
<?php if($parameterPanel['error']!==''): ?><?= \App\Admin\Ui::alert($parameterPanel['error'],'danger','Design nicht gespeichert') ?><?php endif; ?>
<?php if($parameterPanel['can_write']&&$parameterPage!=='design-patterns'): ?>
<details class="wc-accordion wc-design-parameter-tools">
<summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="copy" aria-hidden="true"></span><span class="wc-accordion__title">Werte kopieren und Verlauf</span><span class="wc-accordion__chevron" aria-hidden="true"></span></summary>
<div class="wc-accordion__body">
<form method="post" action="<?= e($parameterPostPath) ?>" data-design-copy>
<?= csrf_field() ?><?php require __DIR__.'/design-parameter-form.php'; ?>
<input type="hidden" name="design_action" value="copy"><input type="hidden" name="design_source_signature" value="">
<div class="wc-form-grid"><label class="wc-field"><span class="wc-field__label">Kopiervorlage</span><select class="wc-select" name="design_source" required>
<?php foreach($parameterPanel['sources'] as $source): ?><option value="<?= e($source['context']) ?>" data-signature="<?= e($source['signature']) ?>"><?= e($source['name']) ?></option><?php endforeach; ?>
</select><span class="wc-field__help">Kopiert die Werte dieser Seite unabhängig. Spätere Änderungen der Quelle werden nicht übernommen.</span></label>
<?php if($parameterPage==='design'): ?><label class="wc-field"><span class="wc-field__label">Markenmedien</span><span><input type="checkbox" name="copy_media" value="1"> Logos, Icons und Briefpapier mitkopieren</span></label><?php endif; ?>
</div><div class="wc-actions"><button class="wc-button wc-button--secondary" type="submit">Werte kopieren</button></div></form>
<?php if($parameterPanel['history']): ?>
<form method="post" action="<?= e($parameterPostPath) ?>" data-design-restore>
<?= csrf_field() ?><?php require __DIR__.'/design-parameter-form.php'; ?><input type="hidden" name="design_action" value="restore">
<label class="wc-field"><span class="wc-field__label">Gespeicherter Stand</span><select class="wc-select" name="design_history"><?php foreach($parameterPanel['history'] as $h): ?><option value="<?= (int)$h['id'] ?>"><?= e($h['occurred_at'].' · '.$h['reason']) ?></option><?php endforeach; ?></select></label><div class="wc-actions"><button class="wc-button wc-button--secondary" type="submit">Bereich wiederherstellen</button></div></form>
<?php endif; ?>
</div></details>
<?php endif; ?>
<?php
$parameterConfig=['scope'=>$parameterScope,'page'=>$parameterPage,'write'=>$parameterPanel['can_write'],'own'=>array_keys($parameterPanel['own']),'base'=>ParameterCatalog::formValues($parameterPanel['base']),'fields'=>array_intersect_key(ParameterCatalog::fields(),array_flip(ParameterCatalog::keys($parameterPage))),'files'=>ParameterCatalog::FILES,'submitted'=>$parameterPanel['submitted']??[]];
foreach(['base','submitted'] as $parameterPart) {
    if(isset($parameterConfig[$parameterPart]['pdf_footer_left_template']) && is_string($parameterConfig[$parameterPart]['pdf_footer_left_template']))
        $parameterConfig[$parameterPart]['pdf_footer_left_template']=\App\Services\PdfFooterTemplateService::editorValue($parameterConfig[$parameterPart]['pdf_footer_left_template']);
}
?>
<script type="application/json" id="wc-design-parameter-config"><?= json_encode($parameterConfig,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script>
<noscript><p class="wc-field__help">Für die Auswahl eigener oder geerbter Werte ist JavaScript erforderlich. Es werden ohne vollständig geladene Felder keine Designwerte gespeichert.</p></noscript>
