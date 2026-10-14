<?php
declare(strict_types=1);

namespace App\Views;

final class OfferReminderRenderer
{
    public static function badge(array $check): string {
        $level = (string)($check['level'] ?? 'muted');
        $text = (string)($check['result'] ?? '');
        if ($level === 'success') { return '<span class="uk-label w-badge-active">'.e($text).'</span>'; }
        if ($level === 'danger') { return '<span class="uk-label uk-label-danger">'.e($text).'</span>'; }
        if ($level === 'warning') { return '<span class="uk-label uk-label-warning">'.e($text).'</span>'; }
        return '<span class="uk-label">'.e($text ?: 'ausgeschlossen').'</span>';
    }

    public static function table(array $rows, ?string $refreshUrl=null): void {
        echo '<div class="uk-card uk-card-default w-card w-table-card uk-margin-large-top" id="reminder-diagnose"><div class="uk-card-header"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap uk-grid-small" uk-grid><div><h3 class="w-card-title uk-margin-remove">Reminder-Prüftabelle</h3><div class="w-card-subtitle">Zeigt, warum Angebote fällig, bald fällig, ausgeschlossen oder fehlerhaft sind. Geprüft werden Status, Versanddatum, Tage, Fälligkeit und Empfänger.</div></div><div><a class="uk-button uk-button-default" href="'.e($refreshUrl??'/system/settings/mail#reminder-diagnose').'">Tabelle aktualisieren</a></div></div></div>';
        echo '<div class="w-table-wrap"><table class="uk-table uk-table-divider uk-table-small uk-table-middle"><thead><tr><th>Angebot</th><th>Kunde</th><th>Status</th><th>Versanddatum</th><th>Kunden-Reminder</th><th>Kundenbetreuer-Reminder</th><th>Grund / Diagnose</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $offerNumber = trim((string)($r['offer_number'] ?? '')) ?: 'Angebot ohne Angebotsnummer';
            $title = (string)($r['title'] ?? '');
            $customer = (string)($r['customer_name'] ?? '');
            $status = (string)($r['status'] ?? '');
            $delivery = (string)($r['effective_delivery_at'] ?? '');
            $source = \App\Services\OfferReminderDiagnosticService::deliverySourceLabel($r);
            $cc = (array)($r['customer_check'] ?? []);
            $sc = (array)($r['sales_check'] ?? []);
            $offerLink = ((int)($r['id'] ?? 0) > 0) ? '<a href="/system/offers/show?id='.(int)$r['id'].'">'.e($offerNumber).'</a>' : e($offerNumber);
            echo '<tr>';
            echo '<td><strong>'.$offerLink.'</strong><div class="w-small w-muted">'.e($title).'</div></td>';
            echo '<td>'.e($customer).'</td>';
            echo '<td><code>'.e($status).'</code><div class="w-small w-muted">normiert: '.e(class_exists(\App\Services\OfferStatusService::class) ? \App\Services\OfferStatusService::key($status) : strtolower($status)).'</div></td>';
            echo '<td>'.($delivery !== '' ? e($delivery) : '<span class="w-muted">fehlt</span>').'<div class="w-small w-muted">Quelle: '.e($source).'</div></td>';
            echo '<td>'.self::badge($cc).'<div class="w-small">Tage: '.(int)($cc['days'] ?? 0).' · fällig ab: '.e((string)($cc['due_at'] ?? '')).'</div><div class="w-small w-muted">Empfänger: '.e((string)($cc['recipient'] ?? '')).'</div></td>';
            echo '<td>'.self::badge($sc).'<div class="w-small">Tage: '.(int)($sc['days'] ?? 0).' · fällig ab: '.e((string)($sc['due_at'] ?? '')).'</div><div class="w-small w-muted">Empfänger: '.e((string)($sc['recipient'] ?? '')).'</div></td>';
            echo '<td><div><strong>Kunde:</strong> '.e((string)($cc['reason'] ?? '')).'</div><div><strong>Kundenbetreuer:</strong> '.e((string)($sc['reason'] ?? '')).'</div></td>';
            echo '</tr>';
        }
        if (!$rows) { echo '<tr><td colspan="7"><div class="w-empty">Keine Angebote für die Reminder-Diagnose gefunden.</div></td></tr>'; }
        echo '</tbody></table></div><div class="uk-card-footer"><div class="uk-alert-primary" uk-alert><strong>Lesart:</strong> Grün = sofort versandbereit, Gelb = noch nicht fällig, Rot = fachlicher Fehler wie fehlender Empfänger, Grau = bewusst ausgeschlossen. Wenn ein Angebot hier nicht grün wird, steht der konkrete Ausschlussgrund in der letzten Spalte.</div></div></div>';
    }
}
