<?php

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Env;
use App\External\MssqlContacts;
use App\Help\HelpService;
use App\Services\Address0ImportAnalysisService;
use App\Services\BrowserTestAccessService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\TrustedNetworkService;

page_start('Unternehmen · Standardwerte', 'Standard-Zahlungsbedingungen für neu angelegte Unternehmen zentral verwalten.');
    alert_saved();
    if (!empty($_SESSION['customer_defaults_error'])) {
        echo '<div class="uk-alert-danger" uk-alert>'.e((string)$_SESSION['customer_defaults_error']).'</div>';
        unset($_SESSION['customer_defaults_error']);
    }
    $paymentTermsDays = \App\Services\CustomerPaymentTermsService::defaultDays('customer_default_payment_terms_days', 30);
    $invoiceCycleDays = \App\Services\CustomerPaymentTermsService::defaultDays('customer_default_invoice_cycle_days', 30);
    echo '<form method="post" class="w-form-panel">'.csrf_field();
    echo '<div class="w-actionbar"><div><h2 class="w-card-title">Standardwerte für Unternehmen</h2><p class="w-card-subtitle">Diese Werte werden bei neuen Unternehmen vorbelegt. Bestehende Unternehmen und individuell geänderte Zahlungsbedingungen bleiben unverändert.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/settings/offers"><span uk-icon="arrow-left"></span> Einstellungen</a><button class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Speichern</button></div></div>';
    echo '<div class="uk-grid-small uk-child-width-1-1 uk-child-width-1-2@m" uk-grid>';
    echo '<div><label>Standard-Zahlungsziel in Tagen</label><div class="uk-inline uk-width-1-1"><span class="uk-form-icon uk-form-icon-flip w-muted">Tage</span><input class="uk-input" type="number" min="0" max="3650" step="1" required name="customer_default_payment_terms_days" value="'.(int)$paymentTermsDays.'"></div><div class="w-small w-muted uk-margin-small-top">Netto-Fälligkeit ohne Abzug bei neu angelegten Unternehmen.</div></div>';
    echo '<div><label>Standard-Fakturenlauf in Tagen</label><div class="uk-inline uk-width-1-1"><span class="uk-form-icon uk-form-icon-flip w-muted">Tage</span><input class="uk-input" type="number" min="0" max="3650" step="1" required name="customer_default_invoice_cycle_days" value="'.(int)$invoiceCycleDays.'"></div><div class="w-small w-muted uk-margin-small-top">Standardabstand zwischen Fakturenläufen bei neu angelegten Unternehmen.</div></div>';
    echo '</div><div class="uk-alert-primary uk-margin-top" uk-alert><strong>Wirkung:</strong> Die Standards dienen nur als Vorbelegung. In der Kundenbearbeitung können Netto-Zahlungsziel, Fakturenlauf und Skontostaffel weiterhin je Unternehmen angepasst werden.</div>';
    echo '<div class="uk-text-right"><button class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Standardwerte speichern</button></div></form>';
    page_end();
