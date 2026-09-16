<?php
declare(strict_types=1);
page_start('Build-Check', 'Prüft die ausgelieferten Einstiegspunkte und Module.');
if ($opcacheMessage !== '') { echo '<div class="uk-alert-primary" uk-alert>'.e($opcacheMessage).'</div>'; }
?>
<div class="uk-card uk-card-default uk-card-body w-card">
    <h2 class="w-card-title">Aktiver Build</h2>
    <p>Build-ID: <code><?= e((string)(defined('WENZEL_BUILD_ID') ? WENZEL_BUILD_ID : 'nicht definiert')) ?></code>
    · PHP: <?= e(PHP_SAPI) ?> · OPcache: <?= $opcacheEnabled ? 'aktiv' : 'inaktiv / unbekannt' ?></p>
    <div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small">
        <thead><tr><th>Datei</th><th>Dateizeit</th><th>SHA-256</th><th>OPcache</th></tr></thead>
        <tbody><?php foreach ($files as $file): ?>
            <tr><td><code><?= e($file['path']) ?></code></td><td><?= $file['exists'] ? e($file['modified']) : 'Fehlt' ?></td>
                <td><code><?= e($file['sha256']) ?></code></td><td><?= $file['cached'] ? 'Ja' : 'Nein' ?></td></tr>
        <?php endforeach ?></tbody>
    </table></div>
    <form method="post" class="uk-margin-top"><?= csrf_field() ?><input type="hidden" name="action" value="invalidate_opcache">
        <button class="uk-button uk-button-default"><span uk-icon="refresh"></span> OPcache für angezeigte Anwendungsdateien invalidieren</button>
    </form>
    <p class="w-muted">Dateiprüfsummen mit dem ausgelieferten Stand vergleichen. Nach einem Deployment müssen Frontcontroller, Routentabelle und Module zusammenpassen.</p>
</div>
<?php page_end(); ?>
