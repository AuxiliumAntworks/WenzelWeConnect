<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
$assets=[];$assetPath=static fn(string $key,string $fallback=''): string=>$fallback;
?><!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/design-settings.css"></head><body class="wc-design-system">
<main class="uk-container"><form enctype="multipart/form-data" method="post">
<?php require __DIR__.'/../../app/Views/settings/intermodal-icons.php'; ?>
<button type="submit">Design speichern</button></form></main><script src="/assets/admin/design-settings.js"></script></body></html>
