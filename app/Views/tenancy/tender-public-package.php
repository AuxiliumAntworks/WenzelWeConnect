<?php
$title='Ausschreibungsunterlagen';
require dirname(__DIR__).'/portal/start.php';
?>
<section class="wc-card" data-public-package data-link-id="<?= $linkId?(int)$linkId:'' ?>" data-csrf="<?= $linkId?e(csrf_token()):'' ?>" data-access-url="/portal/tender/access" data-portal-url="<?= $linkId?'/portal/tender?link='.(int)$linkId:'' ?>">
    <div class="wc-card__body">
        <p class="wc-kicker" data-public-package-tenant hidden></p>
        <h1 data-public-package-heading>Ausschreibungs&shy;unterlagen</h1>
        <?php if ($linkId): ?>
            <p data-public-package-status role="status" aria-live="polite">Der Kundenlink wird geprüft …</p>
            <div data-public-package-content hidden>
                <p><strong data-public-package-title></strong></p>
                <div data-public-package-body><p>Dieses Paket enthält den unveränderlichen, intern freigegebenen Dokumentstand.</p></div>
                <p>Gültig bis <span data-public-package-expires></span> Uhr.</p>
                <p><a class="wc-button wc-button--primary" data-public-package-download>ZIP-Paket herunterladen</a></p>
                <small class="wc-customer-portal__hash">SHA-256: <span data-public-package-hash></span></small>
                <div class="wc-field__help" data-public-package-notice><p>Seitenaufrufe und Downloads werden aus Sicherheits- und Nachweisgründen protokolliert.</p></div>
            </div>
            <p data-public-package-help hidden>Bitte öffnen Sie den vollständigen Kundenlink aus unserer Nachricht erneut. Ist er nicht mehr gültig, wenden Sie sich für einen neuen Link an Ihren Ansprechpartner.</p>
            <noscript><p>Zum sicheren Öffnen dieses Kundenlinks muss JavaScript aktiviert sein.</p></noscript>
        <?php else: ?>
            <p role="status">Der Kundenlink ist ungültig, abgelaufen oder wurde widerrufen.</p>
            <p>Bitte öffnen Sie den vollständigen Kundenlink aus unserer Nachricht erneut. Ist er nicht mehr gültig, wenden Sie sich für einen neuen Link an Ihren Ansprechpartner.</p>
        <?php endif; ?>
    </div>
</section>
<?php if ($linkId): ?>
<script src="<?= e(\App\Services\CustomerPortalPresentationService::asset('/assets/admin/tenant-tender-public-package.js')) ?>" defer></script>
<?php endif; ?>
<?php require dirname(__DIR__).'/portal/end.php'; ?>
