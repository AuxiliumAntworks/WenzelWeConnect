<?php
/** Customer-code context only; no editable customer identity. */
$asset=static fn(string $path): string=>'/'.$path.'?v='.substr(hash_file('sha256',dirname(__DIR__,3).'/public/'.$path),0,12);
require __DIR__.'/../public-request/layout.php';
$renderPublicHead('Transportauftrag mit Dokumenten', '<link rel="stylesheet" href="'.e($asset('assets/admin/admin-pro.css')).'">');
?>
<link rel="stylesheet" href="<?= e($asset('assets/transport-orders.css')) ?>">
<link rel="stylesheet" href="<?= e($asset('assets/admin/editor-variables.css')) ?>">
<section class="w-request-card" id="transportOrder" data-draft="<?= e($form) ?>">
  <div class="w-request-card-head"><div><h2>Transportauftrag mit Dokumenten</h2><p><?= e($access['name']) ?></p></div></div>
  <?php if ($draft['receipt']): ?>
    <div role="status"><h3>Transportauftrag erhalten</h3><p>Ihre Referenz: <strong><?= e($draft['receipt']) ?></strong></p></div>
  <?php else: ?>
  <p>Erfassen Sie die Teilaufträge einzeln. Je Teilauftrag benötigen wir einen CMR oder Transportauftrag und einen Lieferschein. Prüfen Sie anschließend die aus dem Auftragsdokument gelesenen Angaben.</p>
  <p class="w-request-note">PDFs bis 12 MiB je Datei, insgesamt 64 MiB und bis zu 20 Teilaufträge. Nicht erkannte Angaben können Sie ergänzen. Der Formularzugang gilt für zwei Stunden.</p>
  <noscript>Bitte JavaScript aktivieren, um Dokumente hochzuladen und Angaben zu prüfen.</noscript>
  <form id="transportOrderForm" novalidate>
    <?= csrf_field() ?>
    <div id="transportStatus" role="status" aria-live="polite"></div>
    <div id="transportParts" class="wc-accordion-list"></div>
    <button class="uk-button uk-button-default uk-margin-top" type="button" id="addTransportPart"><span uk-icon="plus"></span> Teilauftrag hinzufügen</button>
    <section class="w-request-section"><h3>Zusatzinformationen zum gesamten Transportauftrag</h3><div id="transportNotes"></div></section>
    <p class="w-request-note" role="note">Die Durchführung gilt erst nach Rückbestätigung durch die Disposition als bestätigt.</p>
    <div class="uk-margin-top"><button class="uk-button w-primary" type="submit" id="submitTransportOrder">Transportauftrag absenden</button></div>
  </form>
  <script type="application/json" id="transportInitial"><?= json_encode(['parts'=>$draft['parts'],'countries'=>$countries,'labels'=>\App\Services\TransportOrderFields::LABELS,'limits'=>\App\Services\TransportOrderFields::LIMITS],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR) ?></script>
  <?php endif ?>
</section>
<script src="/vendor/editorjs/editorjs.umd.js?v=1"></script>
<script src="/vendor/editorjs/header.umd.js?v=1"></script>
<script src="/vendor/editorjs/list.umd.js?v=1"></script>
<script src="<?= e($asset('assets/admin/editor-variables.js')) ?>"></script>
<script src="<?= e($asset('assets/admin/country-select.js')) ?>"></script>
<script src="<?= e($asset('assets/transport-orders.js')) ?>"></script>
<?php $renderPublicEnd(); ?>
