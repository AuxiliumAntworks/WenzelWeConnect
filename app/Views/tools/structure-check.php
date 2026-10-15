<?php
/** @var array<int,array{path:string,ok:bool}> $checks */
/** @var int $indexLines */
?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Strukturcheck</title>
    <link rel="stylesheet" href="/vendor/uikit/uikit.min.css">
    <link rel="stylesheet" href="/assets/design-system/wc-design-system.css?v=eada7cd63ce1">
    <link rel="stylesheet" href="/assets/admin/admin-pro.css">
</head>
<body class="wc-design-system">
<main class="uk-container uk-container-small uk-margin-large-top uk-margin-large-bottom">
    <div class="uk-card uk-card-default uk-card-body w-card">
        <h1 class="uk-margin-small-bottom">Strukturcheck</h1>
        <p class="w-muted uk-margin-remove-top">Phase 3 Router ist aktiv. Bestehende Legacy-Routen fallen weiterhin in den Monolithen zurueck.</p>
        <dl class="uk-description-list uk-description-list-divider">
            <dt>public/index.php</dt>
            <dd><?= e((string)$indexLines) ?> Zeilen</dd>
        </dl>
        <table class="uk-table uk-table-divider uk-table-small uk-table-middle">
            <thead>
            <tr>
                <th>Pruefung</th>
                <th>Status</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($checks as $check): ?>
                <tr>
                    <td><code><?= e($check['path']) ?></code></td>
                    <td>
                        <?php if ($check['ok']): ?>
                            <span class="uk-label uk-label-success">OK</span>
                        <?php else: ?>
                            <span class="uk-label uk-label-danger">Fehlt</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="w-small w-muted uk-margin-remove-bottom">Neue Routen werden in <code>app/Http/routes.php</code> registriert.</p>
    </div>
</main>
<script src="/vendor/uikit/uikit.min.js"></script>
<script src="/vendor/uikit/uikit-icons.min.js"></script>
</body>
</html>
