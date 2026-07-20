<?php

if ($error !== '') {
    \page_start('PDF-Originalstände nicht verfügbar', 'Archivierte Angebotsstände');
    echo '<div class="uk-alert-danger" uk-alert>'.e($error).'</div><p><a class="uk-button uk-button-default" href="/admin/offers">Zur Angebotsliste</a></p>';
    \page_end();
    return;
}

$formatDate = static function ($value): string {
    $value = trim((string)$value);
    if ($value === '' || $value === '0000-00-00') { return '—'; }
    $timestamp = strtotime($value);
    return $timestamp ? date('d.m.Y', $timestamp) : $value;
};
\page_start('PDF-Originalstände '.(string)$offer['offer_number'], 'Unveränderliche PDF-Stände aus Freigabe, Kundenversand und Kundenannahme.');
echo '<div class="w-actionbar"><div><h2 class="w-card-title uk-margin-remove">'.e((string)$offer['title']).'</h2><p class="w-card-subtitle uk-margin-remove">'.e((string)$offer['customer_name']).' · Status '.e($statusLabel).'</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/offers/show?id='.$offerId.'"><span uk-icon="arrow-left"></span> Zum Angebot</a><a class="uk-button uk-button-default" href="/admin/offers/pdf?id='.$offerId.'" target="_blank"><span uk-icon="file-pdf"></span> Aktuelles PDF</a></div></div>';
echo '<div class="w-offer-archive-summary uk-margin-bottom"><div><span>Archivstände</span><strong>'.count($archives).'</strong></div><div><span>Angebotsdatum</span><strong>'.e($formatDate($offer['offer_date'] ?? '')).'</strong></div><div><span>Gültig bis</span><strong>'.e($formatDate($offer['valid_until'] ?? '')).'</strong></div><div><span>Freigabe</span><strong>'.e((string)$approvalMeta['label']).'</strong></div></div>';
echo '<div class="uk-card uk-card-default w-card w-table-card"><div class="uk-card-header"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><h3 class="w-card-title uk-margin-remove">Archivierte Originale</h3><p class="w-card-subtitle uk-margin-remove">Jeder Stand ist append-only gespeichert. Die SHA-256-Prüfsumme wird beim Download vollständig kontrolliert.</p></div><span class="uk-label">'.count($archives).' Datei'.(count($archives) === 1 ? '' : 'en').'</span></div></div>';
if ($archives) {
    echo '<div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-middle uk-margin-remove"><thead><tr><th>Ereignis</th><th>Zeitpunkt</th><th>Status beim Archivieren</th><th>Datei</th><th>Prüfsumme</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
    foreach ($archives as $archive) {
        $archiveTime = trim((string)($archive['archived_at'] ?? $archive['created_at'] ?? ''));
        $archiveTimestamp = $archiveTime !== '' ? strtotime($archiveTime) : false;
        $archiveHash = trim((string)($archive['sha256'] ?? ''));
        $snapshotKey = wenzel_offer_status_key((string)($archive['offer_status_snapshot'] ?? ''));
        $snapshotLabel = $statusOptions[$snapshotKey] ?? ((string)($archive['offer_status_snapshot'] ?? '') ?: '—');
        echo '<tr><td><strong>'.e(wenzel_offer_pdf_archive_event_label((string)($archive['archive_event'] ?? ''))).'</strong></td><td>'.e($archiveTimestamp ? date('d.m.Y H:i:s', $archiveTimestamp) : ($archiveTime ?: '—')).'</td><td><span class="uk-label w-offer-archive-status">'.e($snapshotLabel).'</span></td><td><strong>'.e((string)($archive['file_name'] ?? '')).'</strong><div class="w-small w-muted">'.number_format(((int)($archive['file_size'] ?? 0)) / 1024, 1, ',', '.').' KB</div></td><td><code title="'.e($archiveHash).'">'.e($archiveHash !== '' ? substr($archiveHash, 0, 20).'…' : '—').'</code></td><td class="uk-text-right"><a class="uk-button w-primary uk-button-small" href="/admin/offers/pdf-archive-download?id='.(int)$archive['id'].'"><span uk-icon="download"></span> Original laden</a></td></tr>';
    }
    echo '</tbody></table></div>';
} else {
    echo '<div class="w-empty uk-margin">Noch kein PDF-Originalstand vorhanden. Ein Stand wird bei Freigabe, Kundenversand oder Annahme durch den Kunden automatisch angelegt.</div>';
}
echo '</div>';
\page_end();
