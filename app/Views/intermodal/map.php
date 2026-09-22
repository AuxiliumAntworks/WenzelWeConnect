<?php declare(strict_types=1); ?>
<div data-intermodal-map data-map-points="<?= e(json_encode($points,JSON_UNESCAPED_UNICODE)) ?>" data-tile-url="<?= e($tileUrl) ?>">
    <?php if ($missing): ?><p class="uk-alert-warning">Die Adresse konnte für folgende Stationen noch nicht eindeutig verortet werden: <?= e(implode(', ',$missing)) ?>. Bitte Adresse prüfen und erneut speichern.</p><?php endif; ?>
    <?php if ($missingRail): ?><p class="uk-alert-warning">Kein vollständiger, verwendbarer Schienenverlauf gespeichert. Bitte eine gepflegte Bahnverbindung auswählen; es wird keine geschätzte Bahnlinie angezeigt.</p><?php endif; ?>
    <div data-map-canvas style="height:460px;max-width:100%;border:1px solid #d9dee7;border-radius:14px;background:#eef2f6"></div>
    <p class="w-small w-muted">Grün: Vor-/Nachlauf Straße · Dunkel: gespeicherter Schienenverlauf</p>
    <div data-map-status aria-live="polite"></div>
</div>
<script src="/assets/admin/intermodal-map.js?v=1-system1" defer></script>
