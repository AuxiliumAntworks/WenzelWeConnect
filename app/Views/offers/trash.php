<?php

\page_start('Papierkorb Angebote', 'Ausgeblendete Angebote. Die Daten sind nicht gelöscht und können wiederhergestellt werden.');
if (isset($_GET['hidden'])) {
    echo '<div class="uk-alert-success" uk-alert>Angebot wurde in den Papierkorb verschoben.</div>';
}
echo '<div class="w-actionbar w-offers-actionbar"><form class="w-filter-grid" method="get"><input type="hidden" name="page" value="1"><input type="hidden" name="per_page" value="'.(int)$pagination['per_page'].'"><div><label>Livesuche</label><input class="uk-input" name="q" placeholder="Angebotsnummer, Projekt, Kunde" value="'.e($q).'"></div><div><label>Status</label><select class="uk-select" name="status"><option value="">Alle Stati</option>';
foreach ($statusOptions as $key => $label) {
    echo '<option value="'.e((string)$key).'"'.selected($status, (string)$key).'>'.e((string)$label).'</option>';
}
echo '</select></div><div><button class="uk-button uk-button-default">Filtern</button></div><div><a class="uk-button uk-button-default" href="/admin/offers/trash?_filter_reset=1" data-filter-reset="true"><span uk-icon="refresh"></span> Zurücksetzen</a></div></form><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/offers"><span uk-icon="list"></span> Aktive Angebote</a><a class="uk-button w-primary" href="/admin/offers/create"><span uk-icon="plus"></span> Angebot anlegen</a></div></div>';
echo '<div class="uk-alert-primary" uk-alert><strong>Hinweis:</strong> Der Papierkorb blendet Angebote aus der normalen Übersicht aus. PDFs, Bausteine, Mails, Leads, Notizen und Auditdaten bleiben erhalten.</div>';
echo wenzel_admin_pagination_controls($pagination);
echo '<div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle"><thead><tr><th>Angebot</th><th>Kunde</th><th>Projekt</th><th>Status</th><th>Ausgeblendet</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
foreach ($offers as $offer) {
    echo '<tr><td><strong>'.e((string)$offer['offer_number']).'</strong><div class="w-small w-muted">'.e((string)($offer['main_customer_number'] ?: '—')).'</div></td><td>'.e((string)$offer['customer_name']).'<div class="w-small w-muted">'.e((string)($offer['title'] ?: '—')).'</div></td><td>'.e((string)($offer['project_name'] ?: '—')).'</td><td>'.offer_status_label((string)$offer['status']).'</td><td>'.wenzel_offer_trash_badge_html($offer).'</td><td><div class="w-table-actions"><a class="uk-button uk-button-default uk-button-small" href="/admin/offers/show?id='.(int)$offer['id'].'">Details</a><form method="post" action="/admin/offers/restore" class="uk-display-inline" onsubmit="return confirm(&quot;Angebot wiederherstellen und in der normalen Übersicht anzeigen?&quot;);">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$offer['id'].'"><button class="uk-button w-primary uk-button-small" type="submit"><span uk-icon="refresh"></span> Wiederherstellen</button></form></div></td></tr>';
}
if (!$offers) {
    echo '<tr><td colspan="6"><div class="w-empty">Der Papierkorb ist leer.</div></td></tr>';
}
echo '</tbody></table></div>'.wenzel_admin_pagination_controls($pagination);
\page_end();
