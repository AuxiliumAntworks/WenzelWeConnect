<?php
require __DIR__.'/../../app/bootstrap.php';
$now = new DateTimeImmutable('2026-09-22');
$offerAchievements = [
    \App\Services\DashboardOfferAchievementService::evaluate('sent', ['2026-08-01'=>10,'2026-09-21'=>12], $now),
    \App\Services\DashboardOfferAchievementService::evaluate('accepted', ['2026-08-01'=>8,'2026-09-01'=>28,'2026-09-21'=>4], $now),
];
?><!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css">
<script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script>
<body><main class="uk-container"><h1>Guten Morgen!</h1><?php require __DIR__.'/../../app/Views/dashboard/offer-achievements.php'; ?></main></body></html>
