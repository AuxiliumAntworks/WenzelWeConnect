<?php declare(strict_types=1); ?>
<link rel="stylesheet" href="/assets/admin/workspace.css?v=<?= e($version) ?>">
<div id="wc-workspace" data-tenant="<?= (int)$tenant ?>" data-workspace="<?= e($workspace) ?>" data-csrf="<?= e(csrf_token()) ?>">
    <aside id="wc-workspace-pins" class="wc-workspace-pins" aria-label="Mein Schreibtisch" hidden>
        <header><h2>Mein Schreibtisch</h2><button type="button" class="wc-button wc-button--ghost" data-workspace-close aria-label="Schreibtisch schließen">×</button></header>
        <p class="wc-workspace-hint">Persönliche Schnellzugriffe</p>
        <div data-workspace-pin-list></div>
        <p data-workspace-message role="status" aria-live="polite"></p>
        <button type="button" class="wc-button wc-button--ghost" data-workspace-reload>Neu laden</button>
    </aside>
    <dialog class="wc-workspace-search" aria-labelledby="wc-workspace-search-title">
        <header><h2 id="wc-workspace-search-title">Globale Schnellsuche</h2><button type="button" class="wc-button wc-button--ghost" data-search-close aria-label="Suche schließen">×</button></header>
        <div class="wc-workspace-search-filters" role="group" aria-label="Nach Art filtern">
            <?php foreach (['all'=>'Alle', 'customer'=>'Kunden', 'contact'=>'Kontakte', 'lead'=>'Leads', 'offer'=>'Angebote', 'tender'=>'Ausschreibungen'] as $type=>$label): ?>
                <button type="button" class="wc-button wc-button--ghost wc-button--small" data-search-type="<?= e($type) ?>" aria-pressed="<?= $type === 'all' ? 'true' : 'false' ?>"><?= e($label) ?></button>
            <?php endforeach; ?>
        </div>
        <label for="wc-workspace-query">Kunden, Kontakte, Leads, Angebote und Ausschreibungen</label>
        <input class="wc-input" id="wc-workspace-query" type="search" maxlength="120" autocomplete="off" placeholder="Name, Firma, Nummer, E-Mail oder Telefon …">
        <div class="wc-workspace-search-body">
        <p data-search-status role="status" aria-live="polite">Mindestens zwei Zeichen eingeben.</p>
        <div data-search-results></div>
        </div>
    </dialog>
</div>
<script src="/assets/admin/workspace.js?v=<?= e($version) ?>" defer></script>
