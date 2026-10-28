<?php
\page_back_action('/system', 'Zurück zum Dashboard');
\page_start('Frachtdaten-Konverter', 'Wenzel · ShippingNet Import-Konverter · Transportaufträge auslesen und als CSV übergeben.');
$assetVersion = static fn(string $path): string => $path.'?v='.hash_file('sha256', dirname(__DIR__, 3).'/public'.$path);
?>
<link rel="stylesheet" href="<?= e($assetVersion('/assets/admin/freight-converter.css')) ?>">
<div class="freight-converter" data-freight-converter data-server-context="<?= e(json_encode($context['signed'], JSON_THROW_ON_ERROR)) ?>" data-owner="<?= (int)$context['owner'] ?>" data-tenant="<?= (int)$context['tenant'] ?>" data-csrf="<?= e(csrf_token()) ?>">




<div class="wrap">

<p id="persistence-status" role="status">Datenbank wird geladen …</p>
<button type="button" class="uk-button uk-button-default" id="persistence-retry" hidden>Speicherung erneut versuchen</button>
<div class="w-actionbar" aria-label="Konverteraktionen">
<div class="w-actions">
<button type="button" class="uk-button uk-button-default" id="stored-files">Originaldateien</button>
<button type="button" class="uk-button uk-button-default" id="stored-protocols">Exportprotokolle</button>
<a class="uk-button uk-button-default" href="/system/tools/freight-converter/templates">Vorlagen</a>
</div>
</div>
<div id="server-archive" hidden></div>
<section class="wc-section card">
  <div class="wc-section__header chead"><span class="badge">01</span><h2 class="wc-section__title ctitle">Aufträge laden</h2>
    <span class="cnote">PDF · XLSX · XLS · CSV · Outlook-E-Mail — mehrere gleichzeitig</span></div>
  <div class="drop" id="drop" aria-label="Transportaufträge laden" aria-describedby="converter-limits" tabindex="0" role="button">
    <div class="drop-main">Dateien hierher ziehen oder klicken</div>
    <div class="drop-sub">Auch E-Mails direkt aus Outlook (.msg/.eml) – die PDF- und Excel-Anhänge werden übernommen. Die passende Kundenvorlage wird automatisch erkannt.</div>
  </div>
  <span class="hidden"><input type="file" id="file" class="hidden" multiple accept=".xlsx,.xls,.xlsm,.csv,.tsv,.pdf,.msg,.eml"></span>
  <div class="files hidden" id="files"></div>
  <p id="converter-limits" class="hint">Je Datei maximal 25 MB · PDF maximal 500 Seiten · Tabellenraster maximal 250.000 Zellen.</p>
  <div id="dupwarn"></div>
  <div id="pruefwarn"></div>
  <div id="loaderr" role="alert"></div>
  <p class="hint">Jeder Auftrag wird zu einer Zeile — enthält ein PDF mehrere (z. B. ein Rundlauf), entstehen mehrere Zeilen. Die passende Kundenvorlage erkennt das Programm selbst; nur wenn das misslingt, fragt es nach. Wird derselbe Auftrag zweimal geladen, kommt eine Meldung — unabhängig vom Dateinamen.</p>
</section>

<div class="hidden">
  <select id="delim"><option value=";" selected>;</option></select>
  <select id="datefmt"><option value="de" selected>de</option></select>
  <select id="decsep"><option value="," selected>,</option></select>
  <select id="bom"><option value="1" selected>1</option></select>
  <select id="srccol"><option value="0" selected>0</option><option value="1">1</option></select>
</div>

<section class="wc-section card" id="sec-preview">
  <div class="wc-section__header chead"><span class="badge">02</span><h2 class="wc-section__title ctitle">Vorschau</h2>
    <span class="cnote" id="prevnote"></span></div>
  <p class="hint">Jede Zelle lässt sich anklicken und überschreiben – etwa ein fehlendes Datum oder eine Referenz. Klick auf die Zeilennummer zeigt das Original daneben, mit den gefundenen Werten gelb hinterlegt. Graue Spaltenköpfe sind nur Vorschau und kommen nicht ins CSV.</p>
  <div class="pruefleiste" id="pruefleiste"></div>
  <div class="tablewrap"><table id="preview"></table></div>
  <div class="actionbar">
    <div class="count"><b id="rowcount">0</b>Datensätze</div>
    <button class="uk-button uk-button-primary stamp" id="download">CSV herunterladen</button>
    <button class="uk-button uk-button-default ghost" id="resetedits" disabled>Handeingaben verwerfen</button>
    <label class="expopt" title="Aufträge, die von diesem Benutzer schon einmal als CSV exportiert wurden, kommen nicht noch einmal ins CSV"><input type="checkbox" id="nurneu" checked> schon exportierte weglassen</label>
    <label class="expopt" title="shipping.NET-Import: 18 Spalten genau wie die Testdatei (Absender = Ladestelle, Empfänger = Entladestelle). Alle Spalten: 26 Spalten wie in der Vorschau.">CSV <select id="csvformat" class="uk-select fmt"><option value="import" selected>shipping.NET-Import (18 Spalten)</option><option value="voll">alle Spalten (26)</option></select></label>
    <span class="expopt">Protokoll wird in der Datenbank gespeichert</span>
    <div class="count" id="expinfo"></div>
    <div class="count" id="editnote"></div>
    <div class="count filename" id="fnamehint"></div>
  </div>
</section>

</div>

<aside class="quelle hidden" id="quelle" aria-label="Original">
  <div class="qkopf">
    <div class="qtitel"><b id="qtitel"></b><span id="qsub"></span></div>
    <button class="uk-button uk-button-default ghost klein" id="qvor" title="Vorherige Seite">‹</button>
    <span id="qseite"></span>
    <button class="uk-button uk-button-default ghost klein" id="qnach" title="Nächste Seite">›</button>
    <button class="uk-button uk-button-default ghost klein" id="qzu" title="Schließen (Esc)">✕</button>
  </div>
  <div class="qinhalt" id="qinhalt"></div>
  <div class="qfuss">Gelb hinterlegt: Referenzen, Datum, PLZ und Firmen dieser Zeile. Original und Vorschau-Zeile vergleichen, dann bei Bedarf in der Tabelle korrigieren.</div>
</aside>
<span class="hidden"><input type="file" id="verlaufdatei" class="hidden" accept=".json"></span>



</div>
<script src="<?= e($assetVersion('/vendor/freight-converter/xlsx-0.20.3.min.js')) ?>" defer></script>
<script type="module" src="/system/tools/freight-converter/script?v=<?= e(hash('sha256', file_get_contents(dirname(__DIR__, 2).'/Resources/freight-converter/converter.js').file_get_contents(dirname(__DIR__, 2).'/Resources/freight-converter/templates.json').file_get_contents(dirname(__DIR__,3).'/public/assets/admin/freight-converter-mapping.js'))) ?>"></script>
<?php \page_end(); ?>
