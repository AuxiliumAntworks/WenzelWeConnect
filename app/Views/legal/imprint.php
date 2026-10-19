<?php
declare(strict_types=1);

page_back_action('/system', 'Zurück zur Übersicht');
page_start('Impressum', (string)($imprint['tenant_name'] ?? ''), kicker: 'Rechtliches');
?>
<?php if ($message !== ''): ?>
    <div class="uk-alert-primary" role="status"><?= e($message) ?></div>
<?php elseif ($imprint !== null): $details = $imprint['details']; ?>
    <div class="uk-grid-small uk-child-width-1-2@m uk-margin-top" uk-grid>
        <div>
            <section class="wc-section" aria-labelledby="imprint-company">
                <div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title" id="imprint-company">Unternehmen und Kontakt</h2></div></div>
                <div class="wc-section__body uk-text-break">
                    <?php if ($details['company_name'] !== ''): ?><p class="uk-text-bold"><?= e($details['company_name']) ?></p><?php endif; ?>
                    <?php foreach ([$details['street'], trim($details['zip'].' '.$details['city']), $details['country']] as $line): ?>
                        <?php if ($line !== ''): ?><div><?= e($line) ?></div><?php endif; ?>
                    <?php endforeach; ?>
                    <dl class="uk-description-list">
                        <?php if ($details['phone'] !== ''): ?><dt>Telefon</dt><dd><?= e($details['phone']) ?></dd><?php endif; ?>
                        <?php if ($details['email'] !== ''): ?>
                            <dt>E-Mail</dt><dd><?php if ($imprint['email_url'] !== ''): ?><a href="<?= e($imprint['email_url']) ?>"><?= e($details['email']) ?></a><?php else: ?><?= e($details['email']) ?><?php endif; ?></dd>
                        <?php endif; ?>
                        <?php if ($details['website'] !== ''): ?>
                            <dt>Website</dt><dd><?php if ($imprint['website_url'] !== ''): ?><a href="<?= e($imprint['website_url']) ?>"><?= e($details['website']) ?></a><?php else: ?><?= e($details['website']) ?><?php endif; ?></dd>
                        <?php endif; ?>
                    </dl>
                    <?php if ($details['company_name'] === '' || $details['street'] === '' || $details['city'] === ''): ?>
                        <p class="w-muted">Die Unternehmensangaben dieses Mandanten sind noch unvollständig.</p>
                    <?php endif; ?>
                </div>
            </section>
        </div>
        <div>
            <section class="wc-section" aria-labelledby="imprint-register">
                <div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title" id="imprint-register">Rechtliche Angaben</h2></div></div>
                <div class="wc-section__body uk-text-break">
                    <dl class="uk-description-list">
                        <?php foreach (['uid'=>'Umsatzsteuer-Identifikationsnummer', 'company_register'=>'Firmenbuchnummer', 'court'=>'Firmenbuchgericht'] as $key=>$label): ?>
                            <?php if ($details[$key] !== ''): ?><dt><?= e($label) ?></dt><dd><?= e($details[$key]) ?></dd><?php endif; ?>
                        <?php endforeach; ?>
                    </dl>
                    <?php if ($details['legal_notes'] !== ''): ?><div><?= nl2br(e($details['legal_notes'])) ?></div><?php endif; ?>
                    <?php if ($details['uid'] === '' && $details['company_register'] === '' && $details['court'] === '' && $details['legal_notes'] === ''): ?>
                        <p class="w-muted">Für diesen Mandanten sind noch keine rechtlichen Angaben hinterlegt.</p>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
<?php endif; ?>
<section class="wc-section uk-margin-top" aria-labelledby="imprint-project">
    <div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title" id="imprint-project">Projekt WeConnect</h2></div></div>
    <div class="wc-section__body">
        <p>Projektidee und Umsetzung<br>Werner Moritz</p>
        <dl class="uk-description-list">
            <dt>Projektstart</dt><dd><time datetime="2026-06-01">01.06.2026</time></dd>
            <dt>Werkzeuge</dt><dd>Visual Studio, ChatGPT, Claude</dd>
        </dl>
    </div>
</section>
<?php page_end(); ?>
