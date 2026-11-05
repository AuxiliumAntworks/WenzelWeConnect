<?php
declare(strict_types=1);
// Stylesheet der gemeinsamen Angebotstabelle für Seiten außerhalb von /system/offers (Version aus Dateiinhalt).
$offerListStylePath = dirname(__DIR__, 3).'/public/assets/admin/mobile-entity-lists.css';
echo '<link rel="stylesheet" href="/assets/admin/mobile-entity-lists.css?v='.e(substr((string)hash_file('sha256', $offerListStylePath), 0, 16)).'">';
