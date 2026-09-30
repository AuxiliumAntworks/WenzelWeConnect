<?php
declare(strict_types=1);
page_start('KI-Protokoll', 'Alle ausgeführten KI-Anfragen einschließlich Fehlern und OpenAI-Kostenabfragen.');
?>
<div class="w-form-panel">
    <div class="w-actionbar">
        <div><h2 class="w-card-title">KI-Anfragen</h2><p class="w-card-subtitle">Technische Metadaten ohne Eingabetexte, Antwortinhalte oder Zugangsdaten. Zeitangaben in UTC.</p></div>
        <div class="w-actions"><a class="uk-button uk-button-default" href="/system/settings/ai-request-log">Neueste laden</a></div>
    </div>
    <?php if ($error !== ''): ?>
        <div class="uk-alert-warning" uk-alert><?= e($error) ?></div>
    <?php else:
        $filters = array_filter(['operation'=>$operation, 'status'=>$status, 'user_id'=>$userId, 'tenant_id'=>$tenantId], static fn($value): bool => $value !== '' && $value !== 0);
        $url = static fn(int $before): string => '/system/settings/ai-request-log?'.http_build_query($filters + ($before > 0 ? ['before_id'=>$before] : []));
        $number = static fn($value): string => $value === null ? '—' : number_format((int)$value, 0, ',', '.');
    ?>
    <form method="get" class="uk-grid-small uk-flex-bottom" uk-grid>
        <div class="uk-width-1-4@m"><label for="ai-log-operation">Funktion</label><select id="ai-log-operation" name="operation" class="uk-select"><option value="">Alle Funktionen</option><?php foreach ($operations as $code=>$label): ?><option value="<?= e($code) ?>"<?= $operation === $code ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
        <div class="uk-width-1-5@m"><label for="ai-log-status">Ergebnis</label><select id="ai-log-status" name="status" class="uk-select"><option value="">Alle Ergebnisse</option><option value="success"<?= $status === 'success' ? ' selected' : '' ?>>Erfolgreich</option><option value="error"<?= $status === 'error' ? ' selected' : '' ?>>Fehler</option></select></div>
        <div class="uk-width-1-5@m"><label for="ai-log-user">Benutzer-ID</label><input id="ai-log-user" class="uk-input" type="number" min="1" name="user_id" value="<?= $userId ?: '' ?>"></div>
        <div class="uk-width-1-5@m"><label for="ai-log-tenant">Mandanten-ID</label><input id="ai-log-tenant" class="uk-input" type="number" min="1" name="tenant_id" value="<?= $tenantId ?: '' ?>"></div>
        <div class="uk-width-auto"><button class="uk-button w-primary">Filtern</button></div>
    </form>
    <section class="uk-margin-top" aria-label="Kennzahlen zur Filterauswahl">
        <dl class="wc-form-grid">
            <div class="wc-form-grid__third"><dt class="w-kpi-label">Unterschiedliche Benutzer</dt><dd class="wc-field__value uk-margin-remove uk-text-bold"><?= $number($summary['user_count']) ?></dd></div>
            <div class="wc-form-grid__third"><dt class="w-kpi-label">KI-Anfragen</dt><dd class="wc-field__value uk-margin-remove uk-text-bold"><?= $number($summary['request_count']) ?></dd></div>
            <div class="wc-form-grid__third"><dt class="w-kpi-label">Ø Tokens pro Anfrage</dt><dd class="wc-field__value uk-margin-remove uk-text-bold"><?= $summary['average_tokens'] === null ? '—' : number_format($summary['average_tokens'], 1, ',', '.') ?></dd></div>
        </dl>
        <p class="w-small w-muted">Gesamte Filterauswahl über alle Seiten. Anfragen einschließlich Fehlern und Kostenabfragen; Benutzer ohne Systemaufrufe. Token-Durchschnitt aus vorhandenen Gesamtwerten.</p>
    </section>
    <div class="uk-overflow-auto uk-margin-top"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle">
        <thead><tr><th>Zeitpunkt (UTC)</th><th>Benutzer / Mandant</th><th>Funktion / Verwendungszweck / Modell</th><th>Ergebnis</th><th>Dauer</th><th>Tokens<br><span class="w-small">Eingabe / Ausgabe / Gesamt</span></th></tr></thead>
        <tbody><?php foreach ($rows as $row): ?>
            <tr>
                <td><?= e($row['created_at']) ?><div class="w-small w-muted">#<?= (int)$row['id'] ?></div></td>
                <td><?= e($row['user_name'] ?: ($row['user_id'] ? 'Benutzer #'.$row['user_id'] : 'System')) ?><div class="w-small w-muted"><?= $row['user_id'] ? 'Benutzer-ID '.(int)$row['user_id'].' · ' : '' ?><?= $row['tenant_id'] ? 'Mandant #'.(int)$row['tenant_id'] : 'Kein Arbeitsmandant' ?></div></td>
                <td><?= e($operations[$row['operation']] ?? $row['operation']) ?><div class="w-small"><?= e(\App\Services\AiRequestLogService::tokenPurpose($row['operation'])) ?></div><div class="w-small w-muted"><?= e($row['model'] ?? '—') ?></div></td>
                <td><strong><?= $row['status'] === 'success' ? 'Erfolgreich' : 'Fehler' ?></strong><div class="w-small w-muted">HTTP <?= $number($row['http_status']) ?><?= $row['status'] === 'error' ? ' · Fehlercode '.$number($row['error_code']) : '' ?></div></td>
                <td><?= $number($row['duration_ms']) ?> ms</td>
                <td><?= $number($row['input_tokens']) ?> / <?= $number($row['output_tokens']) ?> / <?= $number($row['total_tokens']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="6"><div class="w-empty">Keine KI-Anfragen für diese Auswahl vorhanden.</div></td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <div class="uk-flex uk-flex-between uk-flex-middle uk-margin-top">
        <a class="uk-button uk-button-default" href="<?= e($url(0)) ?>">Neueste</a>
        <span class="w-small w-muted"><?= count($rows) ?> Einträge</span>
        <?php if ($hasMore): ?><a class="uk-button w-primary" href="<?= e($url($nextBeforeId)) ?>">Ältere Einträge</a><?php endif; ?>
    </div>
    <p class="w-small w-muted">„—“ bedeutet: vom Anbieter nicht geliefert. Lokal abgewiesene Eingaben und zwischengespeicherte Guthabenwerte lösen keine KI-Anfrage aus. Kostenabfragen erscheinen je abgerufener Seite.</p>
    <p class="w-small w-muted"><strong>Wofür werden Tokens gebraucht?</strong> Eingabetokens entstehen durch den übergebenen Text, KI-Anweisungen, das Antwortschema und gegebenenfalls mitgesendete Kataloge oder Adressen. Ausgabetokens entstehen durch die erzeugte Antwort; je nach Modell zählen auch interne Reasoning-Tokens dazu. Die Zahlen gelten für die gesamte Anfrage, nicht für einzelne Felder. Auch eine fehlerhafte oder verworfene Antwort kann Tokens verbrauchen.</p>
    <p class="w-small w-muted"><strong>Zuordnung bei OpenAI:</strong> Der Verwendungszweck wird hier aus der protokollierten Funktion ermittelt. Frei vergebene Zwecke sind keine unterstützte Gruppierung in OpenAIs Usage-Auswertung. Eine getrennte Auswertung wäre über eigene OpenAI-Projekte oder API-Schlüssel je Zweck möglich. Die aktuelle Konfiguration nimmt diese Trennung nicht automatisch vor. <a href="https://platform.openai.com/usage" target="_blank" rel="noopener noreferrer">OpenAI-Verbrauch öffnen</a>.</p>
    <?php endif; ?>
</div>
<?php page_end(); ?>
