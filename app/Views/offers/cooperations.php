<?php

\page_back_action('/system/offers', 'Angebote');
\page_start('Kooperationsvereinbarungen', 'Aus angenommenen Angeboten erzeugte Kooperationsvereinbarungen mit eigenem Nummernkreis.');
if (isset($_GET['deleted'])) {
    echo '<div class="uk-alert-success" uk-alert>Kooperationsvereinbarung '.e((string)($_GET['cooperation_number'] ?? '')).' wurde gelöscht.</div>';
}
echo '<div class="w-actionbar"><div><h2 class="w-card-title">Kooperationsvereinbarungen</h2><p class="w-card-subtitle">'.(int)$total.' Vereinbarung(en) im System.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/settings/offer-numbering"><span uk-icon="settings"></span> Nummernkreis</a></div></div>';
echo '<form method="get" class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom"><div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-expand@m"><label>Suche</label><input class="uk-input" name="q" value="'.e($q).'" placeholder="KV-Nummer, Angebot, Kunde"></div><div class="uk-width-auto@m"><button class="uk-button w-primary"><span uk-icon="search"></span> Suchen</button></div><div class="uk-width-auto@m"><a class="uk-button uk-button-default" href="/system/offers/cooperations?_filter_reset=1" data-filter-reset="true"><span uk-icon="refresh"></span> Zurücksetzen</a></div></div></form>';
echo \App\Views\PaginationRenderer::render($_GET, (string)($_SERVER['REQUEST_URI'] ?? ''), $pagination);
echo '<div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle"><thead><tr><th>Kooperationsvereinbarung</th><th>Kunde</th><th>Referenzangebot</th><th>Unterschriften</th><th>Erstellt</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
foreach ($agreements as $row) {
    $agreementNumber = (string)($row['agreement_number'] ?? '');
    $pdfUrl = '/system/offers/cooperation-pdf?number='.rawurlencode($agreementNumber).'&v='.time();
    $offerId = (int)($row['offer_id'] ?? 0);
    $customerNumber = trim((string)($row['main_customer_number'] ?? ''));
    echo '<tr><td><strong>'.e($agreementNumber).'</strong><div class="w-small w-muted">Referenz: '.e((string)($row['original_offer_number'] ?? '')).'</div></td>';
    echo '<td>'.e((string)($row['customer_name'] ?? '')).($customerNumber !== '' ? '<div class="w-small w-muted">'.e($customerNumber).'</div>' : '').'</td>';
    echo '<td><a href="/system/offers/show?id='.$offerId.'">'.e((string)($row['offer_number'] ?? $row['original_offer_number'] ?? '')).'</a><div class="w-small w-muted">'.e((string)($row['offer_title'] ?? '')).'</div></td>';
    echo '<td><div class="w-small"><strong>Kunde:</strong> '.e((string)($row['customer_signatory_name'] ?? '')).'</div><div class="w-small"><strong>Wenzel:</strong> '.e((string)($row['wenzel_signatory_name'] ?? '')).'</div></td>';
    echo '<td>'.(!empty($row['created_at']) ? e(date('d.m.Y H:i', strtotime((string)$row['created_at']))) : '—').'<div class="w-small w-muted">'.e((string)($row['created_by_name'] ?? '')).'</div></td>';
    echo '<td class="uk-text-right"><div class="w-table-actions"><a class="uk-button w-primary uk-button-small" href="'.e($pdfUrl).'" target="_blank" rel="noopener"><span uk-icon="file-pdf"></span> PDF</a><a class="uk-button uk-button-default uk-button-small" href="/system/offers/show?id='.$offerId.'"><span uk-icon="file-text"></span> Angebot</a>';
    if ($canDeleteCooperations && (!array_key_exists('can_delete', $row) || !empty($row['can_delete']))) {
        echo '<form method="post" action="/system/offers/cooperation-delete" class="uk-display-inline" onsubmit="return confirm(&quot;Kooperationsvereinbarung '.e($agreementNumber).' wirklich löschen? Das ursprüngliche Angebot bleibt erhalten.&quot;);">'.csrf_field().'<input type="hidden" name="agreement_id" value="'.(int)($row['id'] ?? 0).'"><input type="hidden" name="return_to" value="cooperations"><button class="uk-button uk-button-danger uk-button-small" type="submit" title="Kooperationsvereinbarung löschen"><span uk-icon="trash"></span></button></form>';
    }
    echo '</div></td></tr>';
}
if (!$agreements) { echo '<tr><td colspan="6"><div class="w-empty">Noch keine Kooperationsvereinbarungen gefunden.</div></td></tr>'; }
echo '</tbody></table></div>'.\App\Views\PaginationRenderer::render($_GET, (string)($_SERVER['REQUEST_URI'] ?? ''), $pagination);
\page_end();
