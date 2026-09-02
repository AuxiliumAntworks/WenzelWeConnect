<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>Intermodal PDF-Karte: Diagnose</title>
    <style>
        body{font-family:-apple-system,Arial,sans-serif;padding:24px;max-width:900px;margin:0 auto;color:#111429}
        table{width:100%;border-collapse:collapse;margin-bottom:20px}
        td{padding:9px 6px;border-bottom:1px solid #e2e7ef;font-size:14px;vertical-align:top}
        .ok{color:#2d7a2d;font-weight:bold;white-space:nowrap}
        .fail{color:#c0392b;font-weight:bold;white-space:nowrap}
        img{max-width:100%;border:1px solid #d9dee7;display:block;margin-top:8px}
        select,button{font-size:14px;padding:6px}
        ul.linedetail{font-size:13px;color:#2d3340;background:#f5f7fa;padding:10px 16px;border-radius:6px}
    </style>
</head>
<body>
<h1>Intermodal PDF-Karte: Diagnose</h1>
<p>Diese Seite prüft auf diesem Server alle Voraussetzungen für die echte OpenStreetMap-Karte im PDF-Export und testet ein konkretes Bahnhofspaar.</p>

<?php if ($allTerminals): ?>
<form method="get" style="margin-bottom:20px;background:#f5f7fa;padding:14px;border-radius:8px">
    <div style="margin-bottom:8px">
        <label>Von:
            <select name="from_terminal">
                <?php foreach ($allTerminals as $terminal): ?>
                <option value="<?= (int)$terminal['id'] ?>"<?= $fromTerminalId === (int)$terminal['id'] ? ' selected' : '' ?>><?= e((string)$terminal['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Nach:
            <select name="to_terminal">
                <?php foreach ($allTerminals as $terminal): ?>
                <option value="<?= (int)$terminal['id'] ?>"<?= $toTerminalId === (int)$terminal['id'] ? ' selected' : '' ?>><?= e((string)$terminal['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit">Testen</button>
    </div>
</form>
<?php endif; ?>

<?php if ($usedCustomPair): ?>
<p><strong>Getestetes Paar:</strong> <?= e($fromName) ?> (<?= $fromLat ?>, <?= $fromLng ?>) → <?= e($toName) ?> (<?= $toLat ?>, <?= $toLng ?>)</p>
<?php endif; ?>

<?php if ($staticLineDetail): ?>
<ul class="linedetail">
    <?php foreach ($staticLineDetail as $detail): ?><li><?= e($detail) ?></li><?php endforeach; ?>
</ul>
<?php endif; ?>

<table>
    <?php foreach ($checks as [$label, $pass]): ?>
    <tr>
        <td><?= e($label) ?></td>
        <td class="<?= $pass ? 'ok' : 'fail' ?>"><?= $pass ? 'OK' : 'FEHLER' ?></td>
    </tr>
    <?php endforeach; ?>
</table>

<?php if ($testPng !== null): ?>
<h2>Testkarte (<?= e($fromName) ?> → <?= e($toName) ?>)</h2>
<img src="data:image/png;base64,<?= base64_encode($testPng) ?>" alt="Testkarte">
<p style="font-size:13px;color:#555b66">Hinweis: Route und Marker werden im PDF als separates SVG-Overlay ergänzt. Diese Ansicht prüft ausschließlich den Kachel-Untergrund.</p>
<?php endif; ?>
</body>
</html>
