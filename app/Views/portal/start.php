<?php use App\Services\CustomerPortalPresentationService as Portal; ?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive,nosnippet">
    <meta name="referrer" content="no-referrer">
    <title><?= e($title) ?> · <?= e($portal['label']) ?></title>
    <?php if ($portal['logo'] !== ''): ?><link rel="icon" href="/asset/favicon"><?php endif; ?>
    <link rel="stylesheet" href="/storage/fonts/montserrat/montserrat-local.css?v=1">
    <link rel="stylesheet" href="<?= e(Portal::asset('/assets/design-system/wc-design-system.css')) ?>">
    <link rel="stylesheet" href="<?= e(Portal::asset('/assets/design-system/wc-customer-portal.css')) ?>">
    <?php if ($portal['css'] !== ''): ?><style><?= $portal['css'] ?></style><?php endif; ?>
</head>
<body class="wc-design-system wc-customer-portal">
<div class="wc-customer-portal__shell">
    <header class="wc-card wc-customer-portal__header">
        <div>
            <p class="wc-customer-portal__brand"><?= e($portal['label']) ?></p>
            <a class="wc-customer-portal__home" href="/portal">Kundenportal</a>
        </div>
        <?php if ($portal['logo'] !== ''): ?>
            <img class="wc-customer-portal__logo" src="<?= e($portal['logo']) ?>" alt="<?= e($portal['label']) ?>">
        <?php endif; ?>
    </header>
    <main id="portal-content">
