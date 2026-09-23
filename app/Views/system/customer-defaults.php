<?php

page_start('Unternehmen · Standardwerte', 'Standard-Zahlungsbedingungen je Mandant verwalten.');
    alert_saved();
    echo '<nav class="uk-margin uk-flex uk-flex-wrap uk-grid-small" aria-label="Mandant auswählen">';
    foreach ($tenants as $row) echo '<a class="uk-button '.((int)$row['id']===$tenant?'w-primary':'uk-button-default').'" href="/system/settings/customer-defaults?tenant='.(int)$row['id'].'"'.((int)$row['id']===$tenant?' aria-current="page"':'').'>'.e($row['name']).'</a>';
    echo '</nav>';
    echo '<div class="uk-alert-primary" uk-alert><strong>Mandant:</strong> '.e($tenantName).'</div>';
    echo '<form method="post" action="/system/settings/customer-defaults?tenant='.(int)$tenant.'" class="w-form-panel">'.csrf_field();
    foreach ($fields as $name=>$value) echo '<input type="hidden" name="'.e($name).'" value="'.e($value).'">';
    echo '<div class="uk-grid-small uk-child-width-1-1 uk-child-width-1-2@m" uk-grid>';
    echo '<div><label>Standard-Zahlungsziel in Tagen</label><div class="uk-inline uk-width-1-1"><span class="uk-form-icon uk-form-icon-flip w-muted">Tage</span><input class="uk-input" type="number" min="0" max="3650" step="1" required name="customer_default_payment_terms_days" value="'.(int)$paymentTermsDays.'"></div><div class="w-small w-muted uk-margin-small-top">Netto-Fälligkeit ohne Abzug bei neu angelegten Unternehmen.</div></div>';
    echo '<div><label>Standard-Fakturenlauf in Tagen</label><div class="uk-inline uk-width-1-1"><span class="uk-form-icon uk-form-icon-flip w-muted">Tage</span><input class="uk-input" type="number" min="0" max="3650" step="1" required name="customer_default_invoice_cycle_days" value="'.(int)$invoiceCycleDays.'"></div><div class="w-small w-muted uk-margin-small-top">Standardabstand zwischen Fakturenläufen bei neu angelegten Unternehmen.</div></div>';
    echo '</div><div class="uk-alert-primary uk-margin-top" uk-alert><strong>Wirkung:</strong> Die Standards dienen nur als Vorbelegung. In der Kundenbearbeitung können Netto-Zahlungsziel, Fakturenlauf und Skontostaffel weiterhin je Unternehmen angepasst werden.</div>';
    echo '<div class="uk-text-right"><button class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Standardwerte speichern</button></div></form>';
    page_end();
