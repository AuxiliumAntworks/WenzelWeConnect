<?php
/** @var array<int,array<string,mixed>> $rows */
/** @var array<int,string> $protectedCodes */

\page_start('Ausschreibungsstati', 'Statuswerte für Ausschreibungen zentral verwalten.');
\alert_saved();
?>
<form method="post" class="w-form-panel">
    <?= \csrf_field() ?>
    <div class="w-actionbar">
        <div>
            <h2 class="w-card-title">Ausschreibungsstati</h2>
            <p class="w-card-subtitle">Diese Werte erscheinen in Ausschreibungsliste, Formularen und Statusanzeigen. Deaktivierte Stati bleiben bei bestehenden Ausschreibungen lesbar.</p>
        </div>
        <div class="w-actions">
            <a class="uk-button uk-button-default" href="/system/settings/offers">Einstellungen</a>
            <a class="uk-button uk-button-default" href="/system/tenders">Ausschreibungen</a>
            <button class="uk-button w-primary"><span uk-icon="check"></span> Speichern</button>
        </div>
    </div>
    <div class="uk-alert-primary" uk-alert><strong>Abschlussstatus:</strong> Mit „Abgeschlossen“ legen Sie je Status fest, ob die Bearbeitung beendet ist. Diese Ausschreibungen entfallen in „Heute dran“ und erreichen 100 % Fortschritt. Kennzeichnen Sie beispielsweise „Nicht angeboten“ als abgeschlossen, wenn keine weitere Bearbeitung erforderlich ist. „Aktiv“ steuert die Verfügbarkeit des Status, nicht den Abschluss.</div>
    <p class="w-muted">Nach erfolgreichem Versand zur Freigabe wird der Status „Zur Freigabe gesendet“ gesetzt, nach Kundenversand oder dokumentiertem Portal-Upload „Abgegeben“.</p>
    <div class="uk-overflow-auto">
        <table class="uk-table uk-table-divider uk-table-small w-admin-table">
            <thead><tr><th style="width:90px">Sort.</th><th>Technischer Schlüssel</th><th>Bezeichnung</th><th>Aktiv</th><th>Abgeschlossen</th></tr></thead>
            <tbody>
            <?php $index = 0; foreach ($rows as $row):
                $code = (string)($row['code'] ?? '');
                $protected = in_array($code, $protectedCodes, true);
            ?>
                <tr>
                    <td><input class="uk-input" type="number" min="0" name="sort_order[]" value="<?= \e((string)($row['sort_order'] ?? 100)) ?>"></td>
                    <td><input class="uk-input" name="code[]" value="<?= \e($code) ?>" <?= $protected ? 'readonly' : '' ?> placeholder="waiting_customer"></td>
                    <td><input class="uk-input" name="name[]" value="<?= \e((string)($row['name'] ?? '')) ?>" placeholder="Warte auf Kunde"></td>
                    <td><input class="uk-checkbox" type="checkbox" name="is_active[<?= $index ?>]"<?= \checked((int)($row['is_active'] ?? 1) === 1) ?>></td>
                    <td><input class="uk-checkbox" type="checkbox" name="is_final[<?= $index ?>]"<?= \checked((int)($row['is_final'] ?? 0) === 1) ?>></td>
                </tr>
            <?php $index++; endforeach; ?>
            <?php for ($j = 0; $j < 3; $j++, $index++): ?>
                <tr class="w-muted-row">
                    <td><input class="uk-input" type="number" min="0" name="sort_order[]" value="<?= 200 + $j * 10 ?>"></td>
                    <td><input class="uk-input" name="code[]" placeholder="neuer_status"></td>
                    <td><input class="uk-input" name="name[]" placeholder="Neuer Status"></td>
                    <td><input class="uk-checkbox" type="checkbox" name="is_active[<?= $index ?>]" checked></td>
                    <td><input class="uk-checkbox" type="checkbox" name="is_final[<?= $index ?>]"></td>
                </tr>
            <?php endfor; ?>
            </tbody>
        </table>
    </div>
    <div class="uk-alert-warning" uk-alert><strong>Technischer Schlüssel:</strong> Die Standardschlüssel sind geschützt, weil automatische Prozessschritte darauf zugreifen. Eigene Statuswerte können ergänzt werden; ihr Schlüssel sollte nach dem ersten Einsatz nicht mehr geändert werden.</div>
</form>
<?php if(isset($reasonRows))require __DIR__.'/tender-round-reasons.php'; ?>
<?php \page_end(); ?>
