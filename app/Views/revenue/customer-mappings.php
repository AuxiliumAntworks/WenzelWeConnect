<?php
use App\Admin\Layout;
use App\Admin\Ui;
use App\Views\RevenueRenderer as R;
use App\Services\RevenueReportingService;

Layout::pageStart('Externe Kundennummern & Adressnummern', (string)$customer['name'].' · Shipping.net und Translogica je Adresse verwalten.', $user, 'Controlling');
        R::moduleNav('mappings');
        foreach ($flash as $type=>$message) { Ui::toast($message, $type); }
        echo '<div class="wc-actionbar"><div><p>Je Kundenadresse können eine Kundennummer und/oder eine Adressnummer hinterlegt werden. Für Shipping.net und Translogica ist die jeweilige Kundennummer maßgeblich. Adressnummern sind ausschließlich Referenz-/Prüfinformation.</p></div><div><a class="wc-button wc-button--secondary" href="/admin/customers/show?id='.(int)$customerId.'#customer-tab-panel-revenue"><span uk-icon="arrow-left"></span><span>Zur Kundenakte</span></a></div></div>';
        echo '<form class="wc-card" method="post" action="/admin/revenue/customer-mapping-save">'.\csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$customerId.'"><div class="uk-grid-small" uk-grid>';
        echo '<div class="uk-width-1-5@m">'.R::select('source','Quelle',['shippingnet'=>'Shipping.net','translogica'=>'Translogica'],'shippingnet').'</div>';
        echo '<div class="uk-width-1-4@m">'.R::input('source_customer_number','Kundennummer','','text','z. B. SN- oder TL-Kundennummer').'<div class="wc-field__help">Primärschlüssel für den Umsatzabgleich der gewählten Quelle; je Adresse pflegen.</div></div>';
        echo '<div class="uk-width-1-4@m">'.R::input('external_address_id','Adressnummer','','text','z. B. SN-/TL-Adressreferenz').'<div class="wc-field__help">Nur Referenz-/Prüfinformation; keine automatische Zuordnungswirkung.</div></div>';
        echo '<div class="uk-width-expand@m"><div class="wc-field"><label class="wc-field__label" for="revenue-customer-address">Kundenadresse</label><select class="wc-select" id="revenue-customer-address" name="customer_address_id">';
        foreach ($addresses as $address) { echo '<option value="'.(int)$address['id'].'">'.\e((string)$address['label']).'</option>'; }
        echo '</select></div></div><div class="uk-width-auto@m uk-flex uk-flex-bottom"><button class="wc-button wc-button--primary"><span uk-icon="plus"></span><span>Zuordnung hinzufügen</span></button></div></div><p class="w-small w-muted uk-margin-small-top">Die Nummern werden je Haupt-, Projekt- oder Subadresse gepflegt. Bei Shipping.net und Translogica muss die Kundennummer als eindeutiger Umsatzschlüssel verwendet werden; die Adressnummer ist nur Referenzinformation.</p></form>';

        echo '<div class="wc-table-wrap uk-margin-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle wc-table"><thead><tr><th>Quelle</th><th>Kundennummer</th><th>Adressnummer</th><th>Interne Adresse</th><th>Umsatzabgleich</th><th>Status</th><th></th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $address = (int)($row['customer_address_id'] ?? 0) > 0 ? trim((string)($row['address_label'] ?: $row['address_name'] ?: '').' · '.(string)($row['street'] ?? '').' '.(string)($row['zip'] ?? '').' '.(string)($row['city'] ?? '')) : 'Hauptadresse';
            $customerNumber = trim((string)($row['source_customer_number'] ?? ''));
            $addressNumber = trim((string)($row['external_address_id'] ?? ''));
            echo '<tr><td>'.\e(RevenueReportingService::sourceLabel((string)$row['source'])).'</td><td>'.($customerNumber !== ''?'<code>'.\e($customerNumber).'</code>':'—').'</td><td>'.($addressNumber !== ''?'<code>'.\e($addressNumber).'</code>':'—').'</td><td>'.\e($address).'</td><td>'.(in_array((string)$row['source'],['shippingnet','translogica'],true)?($customerNumber!==''?Ui::badge(RevenueReportingService::sourceLabel((string)$row['source']).'-Kundennummer aktiv','success'):Ui::badge('Keine Umsatzzuordnung','warning')):($addressNumber!==''?Ui::badge('Adressnummer aktiv','success'):Ui::badge('Keine Umsatzzuordnung','warning'))).'</td><td>'.Ui::badge(!empty($row['is_active'])?'Aktiv':'Inaktiv',!empty($row['is_active'])?'success':'neutral').'</td><td>';
            if (!empty($row['is_active'])) {
                echo '<form method="post" action="/admin/revenue/customer-mapping-disable">'.\csrf_field().'<input type="hidden" name="id" value="'.(int)$row['id'].'"><input type="hidden" name="customer_id" value="'.(int)$customerId.'"><button class="wc-button wc-button--danger wc-button--small" type="submit"><span uk-icon="ban"></span><span>Deaktivieren</span></button></form>';
            }
            echo '</td></tr>';
        }
        if (!$rows) { echo '<tr><td colspan="7">'.Ui::emptyState('Keine externen Nummern','Shipping.net- oder Translogica-Kundennummer beziehungsweise Adressnummer einer Adresse zuordnen.','link').'</td></tr>'; }
        echo '</tbody></table></div>';
        Layout::pageEnd();
        
    