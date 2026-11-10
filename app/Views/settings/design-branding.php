<?php use App\Admin\Ui; ?>
        <details class="wc-accordion" id="medien">
            <summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="image" aria-hidden="true"></span><span class="wc-accordion__title">Markenmedien</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>
            <div class="wc-accordion__body">
                <div class="wc-design-grid wc-design-grid--four">
                    <?php foreach ([
                        ['main_logo', 'Logo Standard', '.svg,.png,.jpg,.jpeg,.webp'],
                        ['main_logo_mail', 'Logo für Mail', '.png,.jpg,.jpeg'],
                        ['main_logo_dark', 'Logo dunkle Navbar', '.svg,.png,.jpg,.jpeg,.webp'],
                        ['main_icon', 'Icon', '.svg,.png,.jpg,.jpeg,.webp'],
                    ] as [$key, $label, $accept]): ?>
                        <?php if ($key === 'main_logo_mail'): ?>
                            <?php require __DIR__.'/design-mail-logo.php'; ?>
                            <?php continue; ?>
                        <?php endif; ?>
                        <?php $previewId = 'branding-preview-'.$key; ?>
                        <div class="wc-design-upload"><div class="wc-design-upload__preview wc-design-upload__preview--brand" id="<?= e($previewId) ?>"<?= $key === 'main_logo_dark' ? ' style="background:'.e($designValue('color_background_dark', '#111429')).';color:#fff"' : '' ?>><?php if ($assetPath($key) !== ''): ?><img src="<?= e(\App\Tenancy\TenantDesignParameterContext::active()?\App\Tenancy\TenantDesignParameterContext::assetUrl($key):'/system/asset?key='.$key.'&fallback=&v='.rawurlencode((string)($assets[$key]['updated_at']??''))) ?>" alt="<?= e($label) ?>" style="width:min(220px,80%);height:72px;object-fit:contain"><?php else: ?><span uk-icon="image; ratio:2"></span><?php endif; ?><strong><?= e($label) ?></strong></div><label><?= e($label) ?></label><?= Ui::filePicker($key, 'design-'.$key, false, $accept, ['data-preview-target' => $previewId]) ?><small>Aktuell: <?= e($assetPath($key, 'nicht hinterlegt')) ?></small></div>
                    <?php endforeach; ?>
                </div>
                <hr>
                <?php $mailDarkBarTile = \App\Tenancy\TenantDesignParameterContext::active(); /* Nutzerauftrag 09.11.2026: Logo für den dunklen Mailbalken, nur im Mandantendesign gespeichert. */ ?>
                <div class="wc-design-grid <?= $mailDarkBarTile ? 'wc-design-grid--three' : 'wc-design-grid--two' ?>">
                    <div class="wc-design-upload"><div class="wc-design-upload__preview wc-design-upload__preview--login"<?= $assetPath('login_background_image') !== '' ? ' style="background-image:linear-gradient(rgba(17,20,41,.35),rgba(17,20,41,.35)),url('.e(\App\Tenancy\TenantDesignParameterContext::active()?\App\Tenancy\TenantDesignParameterContext::assetUrl('login_background_image'):'/asset/login-background').')"' : '' ?>><span uk-icon="image; ratio:2"></span><strong>Login-Hintergrund</strong></div><label>Hintergrundbild Login</label><?= Ui::filePicker('login_background_image', 'design-login-background', false, '.svg,.png,.jpg,.jpeg,.webp') ?><small>Aktuell: <?= e($assetPath('login_background_image', 'nicht hinterlegt')) ?> · maximal 5 MB</small></div>
                    <div class="wc-design-upload"><div class="wc-design-upload__preview"><?php if ($assetPath('site_favicon') !== ''): ?><img src="<?= e(\App\Tenancy\TenantDesignParameterContext::active()?\App\Tenancy\TenantDesignParameterContext::assetUrl('site_favicon'):'/asset/favicon?v='.rawurlencode((string)($assets['site_favicon']['updated_at']??''))) ?>" alt="Website-Icon"><?php else: ?><span uk-icon="image; ratio:2"></span><?php endif; ?><strong>Website-Icon</strong></div><label>Icon als SVG hochladen</label><?= Ui::filePicker('site_favicon', 'design-favicon', false, '.svg,image/svg+xml') ?><small><?= \App\Tenancy\TenantDesignParameterContext::active() ? 'SVG-Vorschau des ausgewählten Designprofils; bestehende Browser-, Apple-Touch- und Web-App-Icons bleiben unverändert' : 'Erzeugt automatisch favicon.ico sowie PNG-Dateien für Browser, Apple Touch und Web-Apps' ?> · maximal 5 MB</small></div>
                    <?php if ($mailDarkBarTile): ?>
                        <div class="wc-design-upload"><div class="wc-design-upload__preview wc-design-upload__preview--brand wc-design-upload__preview--mail-dark-bar" id="branding-preview-main_logo_mail_dark"><?php if ($assetPath('main_logo_mail_dark') !== ''): ?><img src="<?= e(\App\Tenancy\TenantDesignParameterContext::assetUrl('main_logo_mail_dark')) ?>" alt="Logo für Mail – dunkler Balken"><?php else: ?><span uk-icon="image; ratio:2"></span><?php endif; ?><strong>Dunkler Mailbalken</strong></div><label>Logo für Mail – dunkler Balken</label><?= Ui::filePicker('main_logo_mail_dark', 'design-main_logo_mail_dark', false, '.png,.jpg,.jpeg', ['data-preview-target' => 'branding-preview-main_logo_mail_dark']) ?><small>Erscheint im dunklen Kopfbalken der Systemmails, wenn unter Einstellungen → Mail keine Logo-URL für den Mailkopf eingetragen ist. Helle Logovariante verwenden; wird öffentlich für E-Mails bereitgestellt. PNG/JPEG · maximal 5 MB. Aktuell: <?= e($assetPath('main_logo_mail_dark', 'nicht hinterlegt')) ?></small></div>
                    <?php endif; ?>
                </div>
            </div>
        </details>
