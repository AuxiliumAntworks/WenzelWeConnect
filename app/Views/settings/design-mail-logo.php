<?php
use App\Admin\Ui;
$mailLogoPreview = (\App\Tenancy\TenantDesignParameterContext::active()?\App\Tenancy\TenantDesignParameterContext::assetUrl('main_logo_mail').'&legacy=':'/asset/mail-logo?v=').rawurlencode((string)($assets['main_logo_mail']['updated_at'] ?? ''));
$mailLogoUrl = rtrim(\App\Services\ApplicationUrlService::publicBase($_SERVER), '/').'/asset/mail-logo';
if(\App\Tenancy\TenantDesignParameterContext::active())$mailLogoUrl=\App\Tenancy\TenantDesignParameterContext::assetUrl('main_logo_mail');
?>
<div class="wc-design-upload">
    <div id="branding-preview-main_logo_mail" data-mail-logo-preview>
        <?php foreach (['Hell'=>['#ffffff','#111429'], 'Dunkel'=>['#111429','#ffffff']] as $mode => [$background, $foreground]): ?>
            <div class="wc-design-upload__preview wc-design-upload__preview--brand" style="background:<?= e($background) ?>;color:<?= e($foreground) ?>">
                <span data-mail-logo-sample style="display:block;width:100%"><?php if(!\App\Tenancy\TenantDesignParameterContext::active()||\App\Tenancy\TenantDesignParameterContext::value('asset:main_logo_mail')!==''): ?><img src="<?= e($mailLogoPreview) ?>" alt="Logo für Mail – <?= e($mode) ?>" style="width:min(220px,80%);height:72px;object-fit:contain"><?php else: ?>Kein Mail-Logo hinterlegt<?php endif; ?></span>
                <strong><?= e($mode) ?></strong>
            </div>
        <?php endforeach; ?>
    </div>
    <label for="design-main_logo_mail">Logo für Mail</label>
    <?= Ui::filePicker('main_logo_mail', 'design-main_logo_mail', false, '.png,.jpg,.jpeg', ['data-preview-target'=>'branding-preview-main_logo_mail']) ?>
    <small>Weitere Version von Logo Standard für E-Mails. Transparentes PNG mit heller Kontur empfohlen, damit dunkle Schrift auch auf dunklem Hintergrund erkennbar bleibt. PNG/JPEG · maximal 5 MB.</small>
    <small>Aktuell: <?= e($assetPath('main_logo_mail', 'nicht hinterlegt – bisheriges Mail-Logo wird verwendet')) ?></small>
    <small><?= \App\Tenancy\TenantDesignParameterContext::active()?'Geschützte Vorschau des ausgewählten Profils; keine öffentliche Mail-URL:':'In der Signaturauswahl „Design: Logo für Mail“ wählen oder diese öffentliche Logo-URL in den Maileinstellungen hinterlegen:' ?></small>
    <a href="<?= e($mailLogoUrl) ?>" target="_blank" rel="noopener" style="overflow-wrap:anywhere"><?= e($mailLogoUrl) ?></a>
</div>
