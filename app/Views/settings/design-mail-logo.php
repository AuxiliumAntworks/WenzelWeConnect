<?php
use App\Admin\Ui;
$mailLogoPreview = '/asset/mail-logo?v='.rawurlencode((string)($assets['main_logo_mail']['updated_at'] ?? ''));
$mailLogoUrl = rtrim(\App\Services\ApplicationUrlService::publicBase($_SERVER), '/').'/asset/mail-logo';
?>
<div class="wc-design-upload">
    <div id="branding-preview-main_logo_mail" data-mail-logo-preview>
        <?php foreach (['Hell'=>['#ffffff','#111429'], 'Dunkel'=>['#111429','#ffffff']] as $mode => [$background, $foreground]): ?>
            <div class="wc-design-upload__preview wc-design-upload__preview--brand" style="background:<?= e($background) ?>;color:<?= e($foreground) ?>">
                <span data-mail-logo-sample style="display:block;width:100%"><img src="<?= e($mailLogoPreview) ?>" alt="Logo für Mail – <?= e($mode) ?>" style="width:min(220px,80%);height:72px;object-fit:contain"></span>
                <strong><?= e($mode) ?></strong>
            </div>
        <?php endforeach; ?>
    </div>
    <label for="design-main_logo_mail">Logo für Mail</label>
    <?= Ui::filePicker('main_logo_mail', 'design-main_logo_mail', false, '.png,.jpg,.jpeg', ['data-preview-target'=>'branding-preview-main_logo_mail']) ?>
    <small>Weitere Version von Logo Standard für E-Mails. Transparentes PNG mit heller Kontur empfohlen, damit dunkle Schrift auch auf dunklem Hintergrund erkennbar bleibt. PNG/JPEG · maximal 5 MB.</small>
    <small>Aktuell: <?= e($assetPath('main_logo_mail', 'nicht hinterlegt – bisheriges Mail-Logo wird verwendet')) ?></small>
    <small>In der Signaturauswahl „Design: Logo für Mail“ wählen oder diese öffentliche Logo-URL in den Maileinstellungen hinterlegen:</small>
    <a href="<?= e($mailLogoUrl) ?>" target="_blank" rel="noopener" style="overflow-wrap:anywhere"><?= e($mailLogoUrl) ?></a>
</div>
