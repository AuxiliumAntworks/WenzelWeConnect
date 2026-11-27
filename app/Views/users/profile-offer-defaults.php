<?php
// Nutzerauftrag 26.11.2026: Vorbelegung für neue Angebote je Mandant (Teil des Formulars „Persönliche Einstellungen“).
use App\Admin\Ui;
use App\Services\OfferContactFunctionPdfService;
use App\Services\UserOfferDefaultsService;

$offerDefaultTenants = $offerDefaultTenants ?? [];
if ($offerDefaultTenants !== []) {
    $offerDefaultScript = dirname(__DIR__, 3).'/public/assets/admin/user-offer-defaults.js';
    // Nutzerauftrag 26.11.2026: als zugeklapptes wc-accordion; Mandanten flach als Unterkarten (keine Verschachtelung).
    echo '<details class="wc-accordion" id="offer-defaults" data-profile-section="offer-defaults"><summary class="wc-accordion__summary"><span class="wc-accordion__icon" aria-hidden="true" uk-icon="file-text"></span><span class="wc-accordion__heading"><span class="wc-accordion__title">Vorbelegung für neue Angebote</span><span class="wc-accordion__subtitle">Gilt nur für Angebote, die Sie im jeweiligen Mandanten neu anlegen. Im Kunden hinterlegte Standard-Ansprechpartner haben Vorrang.</span></span><span class="wc-accordion__chevron" aria-hidden="true" uk-icon="chevron-down"></span></summary><div class="wc-accordion__body">';
    echo '<input type="hidden" name="offer_defaults_present" value="1"><div class="wc-stack wc-stack--vertical">';
    foreach ($offerDefaultTenants as $tenantId => $tenant) {
        $stored = $offerDefaultValues[$tenantId] ?? null;
        $prefix = 'offer_defaults['.(int)$tenantId.']';
        $idPrefix = 'offer-defaults-'.(int)$tenantId;
        echo '<div class="wc-card" data-offer-default-tenant><div class="wc-card__header"><div><h4 class="uk-h5 uk-text-bold uk-margin-remove">'.e((string)$tenant['name']).'</h4><p class="wc-card__subtitle" data-offer-default-state>'.($stored !== null ? 'Eigene Vorbelegung' : 'Bisheriges Verhalten').'</p></div></div>';
        echo '<div class="wc-stack wc-stack--vertical">';
        echo Ui::checkbox($prefix.'[enabled]', 'Vorbelegung für diesen Mandanten verwenden', $stored !== null, '1', 'Ausgeschaltet gilt das bisherige Verhalten bei der Neuanlage.', ['id' => $idPrefix.'-enabled', 'data-offer-default-enable' => '1']);
        // Nutzerentscheidung 26.11.2026: ohne aktivierte Vorbelegung ausgeblendet (wc-check hat keinen Deaktiviert-Stil).
        echo '<div class="uk-grid-small uk-child-width-1-2@m" uk-grid data-offer-default-fields'.($stored === null ? ' hidden' : '').'>';
        echo '<div><div class="wc-field"><span class="wc-field__label">Mich vorbelegen als</span><div class="wc-stack wc-stack--vertical">';
        if ($tenant['allowed'] === []) {
            echo '<p class="w-small w-muted uk-margin-remove">Ihr verknüpfter Ansprechpartner ist in diesem Mandanten für keine dieser Rollen auswählbar.</p>';
        }
        foreach (UserOfferDefaultsService::ROLES as $role => $label) {
            if (!in_array($role, $tenant['allowed'], true)) continue;
            echo Ui::checkbox($prefix.'[assign]['.$role.']', $label, !empty($stored['assign'][$role]), '1', '', ['id' => $idPrefix.'-assign-'.$role]);
        }
        echo '</div></div></div>';
        echo '<div><div class="wc-field"><span class="wc-field__label">Ansprechpartner im PDF</span><div class="wc-stack wc-stack--vertical">';
        foreach ($offerDefaultPdfRoles as $role => $label) {
            echo Ui::checkbox($prefix.'[pdf]['.$role.']', $label, $stored !== null ? !empty($stored['pdf_roles'][$role]) : $role !== 'area_lead', '1', '', ['id' => $idPrefix.'-pdf-'.$role]);
        }
        echo '</div></div></div>';
        echo '<div><div class="wc-field"><span class="wc-field__label">Funktion im PDF</span><div class="wc-stack wc-stack--vertical">';
        foreach (OfferContactFunctionPdfService::AREAS as $area => $label) {
            echo Ui::checkbox($prefix.'[function]['.$area.']', $label, $stored !== null ? !empty($stored['function_display'][$area]) : true, '1', '', ['id' => $idPrefix.'-function-'.$area]);
        }
        echo '</div></div></div>';
        echo '</div></div></div>';
    }
    echo '</div></div></details>';
    echo '<script src="/assets/admin/user-offer-defaults.js?v='.e(is_file($offerDefaultScript) ? substr((string)hash_file('sha256', $offerDefaultScript), 0, 16) : '1').'" defer></script>';
}
