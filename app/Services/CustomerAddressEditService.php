<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Database;
use App\Core\DatabaseSchema;
use RuntimeException;
use Throwable;

final class CustomerAddressEditService
{
    public function handle(): string
    {
        require_login();
        Auth::requirePermission('customers.edit');
        $pdo = Database::pdo();
        \App\Services\CustomerAddressSchemaService::ensure($pdo);
        $customerAddressTypeLabels = \App\Services\CustomerAddressService::typeLabels();
        $customerId = (int)($_GET['customer_id'] ?? $_POST['customer_id'] ?? 0);
        $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
        $addressData = ['address_type'=>'main','label'=>'','name'=>'','name_addition'=>'','street'=>'','zip'=>'','city'=>'','country_code'=>'AT','region_id'=>0,'is_default'=>0,'default_delivery_equipment'=>'','default_loading_time_from'=>'','default_loading_time_to'=>'','default_loading_schedule_json'=>'','default_loading_note'=>'','note'=>''];
        $shippingnetAddress = ['id'=>0,'source_customer_number'=>'','external_address_id'=>'','is_active'=>0];
        $translogicaAddress = $shippingnetAddress;
        // TL-Nummer je Mandant (Nutzerentscheidung 19.11.2026, Migration 527); Sysadmin alle. Seit 28.11.2026 (GM-5, alle
        // Mandanten) zählt der Arbeitsmandant wie im Kundenformular; nur ohne Arbeitsmandant gilt der Bestandsmandant.
        $tlTenantNumbers = new TranslogicaTenantNumbers($pdo);
        $tlTenantNumbersEnabled = $tlTenantNumbers->enabled();
        $tlTenants = $tlTenantNumbersEnabled ? $tlTenantNumbers->tenants() : [];
        $tlEditableTenants = $tlTenantNumbersEnabled ? $tlTenantNumbers->editableTenants(\App\Tenancy\TenantRequestContext::current(), (int)current_user_id()) : [];
        $tlTenantValues = [];
        $billingInstalled = DatabaseSchema::hasColumn($pdo, 'customer_addresses', 'is_billing');

        if ($customerId <= 0) {
            redirect('/system/customers?address_error=missing_customer');
        }
        $customerStatement = $pdo->prepare('SELECT id,name FROM customers WHERE id=:id LIMIT 1');
        $customerStatement->execute([':id' => $customerId]);
        $customerRow = $customerStatement->fetch();
        if (!$customerRow) {
            redirect('/system/customers?address_error=customer_not_found');
        }

        if ($id > 0) {
            $statement = $pdo->prepare('SELECT * FROM customer_addresses WHERE id=:id AND customer_id=:customer_id LIMIT 1');
            $statement->execute([':id' => $id, ':customer_id' => $customerId]);
            $address = $statement->fetch();
            if (!$address) {
                redirect('/system/customers/show?id='.$customerId.'&address_error=not_found');
            }
            $addressData = $address;
            $shippingnetAddress = \App\Services\CustomerExternalNumberService::shippingnet($pdo, $customerId, $id);
            $translogicaAddress = CustomerExternalNumberService::translogica($pdo, $customerId, $id);
            if ($tlTenantNumbersEnabled) { foreach ($tlTenantNumbers->load($customerId, $id) as $tlTenantId => $tlRow) { $tlTenantValues[$tlTenantId] = $tlRow['source_customer_number']; } }
            if (empty($translogicaAddress['is_active'])) {
                $translogicaAddress['source_customer_number'] = '';
                $translogicaAddress['external_address_id'] = '';
            }
        }

        // „Übernehmen“ aus den Systemadressen (Adresspool Paket 3, P3-2/P3-4): Formular vorbefüllen, beim Speichern verknüpfen.
        $sourceLinks = new CustomerSourceLinks($pdo);
        $sourceAddressId = (int)($_GET['source_address'] ?? $_POST['source_address'] ?? 0);
        $sourceAddress = null;
        if ($sourceAddressId > 0 && $sourceLinks->ready()) {
            $sourceAddress = $sourceLinks->address($sourceAddressId, $customerId, $sourceLinks->visibleTenants((int)current_user_id()));
            if ($sourceAddress === null) {
                redirect('/system/customers/show?id='.$customerId.'&address_error=source_not_found#customer-tab-addresses');
            }
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                $addressData = CustomerSourceLinks::prefillAddress($addressData, $sourceAddress, $id <= 0);
            }
        }
        $sourceAddressId = $sourceAddress !== null ? $sourceAddressId : 0;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            csrf_check();
            $loadingScheduleJson = \App\Services\LoadingScheduleService::fromInput($_POST['default_loading_schedule'] ?? []);
            $loadingScheduleFirst = \App\Services\LoadingScheduleService::firstWindow($loadingScheduleJson);
            $submittedAddressType = (string)($_POST['address_type'] ?? 'main');
            if (!array_key_exists($submittedAddressType, $customerAddressTypeLabels)) {
                $submittedAddressType = 'main';
            }
            $baseData = [
                ':customer_id' => $customerId,
                ':address_type' => $submittedAddressType,
                ':label' => trim((string)($_POST['label'] ?? '')),
                ':name' => trim((string)($_POST['name'] ?? '')),
                // Ältere geöffnete Formulare ohne das neue Feld erhalten den Bestand.
                ':name_addition' => array_key_exists('name_addition', $_POST)
                    ? trim((string)$_POST['name_addition'])
                    : ($addressData['name_addition'] ?? null),
                ':street' => trim((string)($_POST['street'] ?? '')),
                ':zip' => trim((string)($_POST['zip'] ?? '')),
                ':city' => trim((string)($_POST['city'] ?? '')),
                ':country_code' => strtoupper(substr(trim((string)($_POST['country_code'] ?? 'AT')), 0, 2)),
                ':region_id' => \App\Services\CountryRegionService::validId($pdo, (int)($_POST['region_id'] ?? 0), (string)($_POST['country_code'] ?? 'AT')),
                ':is_default' => isset($_POST['is_default']) ? 1 : 0,
                ':default_delivery_equipment' => \App\Services\PublicRequestFormatter::equipmentNormalize((string)($_POST['default_delivery_equipment'] ?? '')),
                ':default_loading_time_from' => $loadingScheduleFirst['from'] ?: null,
                ':default_loading_time_to' => $loadingScheduleFirst['to'] ?: null,
                ':default_loading_schedule_json' => $loadingScheduleJson,
                ':default_loading_note' => trim((string)($_POST['default_loading_note'] ?? '')),
                ':note' => trim((string)($_POST['note'] ?? '')),
            ];
            $shippingnetCustomerNumber = trim((string)($_POST['shippingnet_customer_number'] ?? ''));
            $shippingnetAddressNumber = trim((string)($_POST['shippingnet_address_number'] ?? ''));
            // Bereits geöffnete Formulare ohne TL-Felder dürfen Zuordnungen nicht löschen.
            $translogicaSubmitted = array_key_exists('translogica_customer_number', $_POST)
                && array_key_exists('translogica_address_number', $_POST);
            $translogicaCustomerNumber = trim((string)($_POST['translogica_customer_number'] ?? ''));
            $translogicaAddressNumber = trim((string)($_POST['translogica_address_number'] ?? ''));
            // Leeren der sichtbaren TL-Nummer entfernt die aktive Adresszuordnung.
            // Die verborgene technische Referenz darf diesen Vorgang nicht blockieren.
            if ($translogicaSubmitted && $translogicaCustomerNumber === '') {
                $translogicaAddressNumber = '';
            }
            $tlTenantPosted = $tlTenantNumbersEnabled && is_array($_POST['tl_numbers'] ?? null) ? $_POST['tl_numbers'] : null;
            if ($tlTenantPosted !== null) {
                try {
                    $tlTenantNumbers->assertAvailable($customerId, $id > 0 ? $id : -1, $tlTenantPosted, $tlEditableTenants);
                } catch (Throwable $e) {
                    $_SESSION['customer_address_error'] = $e->getMessage();
                    redirect('/system/customer-address/edit?customer_id='.$customerId.($id > 0 ? '&id='.$id : '').'&error=translogica-number');
                }
            }
            if ($tlTenantPosted === null && $translogicaSubmitted && $translogicaCustomerNumber !== '') {
                try {
                    CustomerExternalMappingService::assertSourceCustomerNumberAvailable($pdo, 'translogica', $translogicaCustomerNumber, $customerId, $id > 0 ? $id : -1, (int)($translogicaAddress['id'] ?? 0));
                } catch (Throwable $e) {
                    $_SESSION['customer_address_error'] = $e->getMessage();
                    redirect('/system/customer-address/edit?customer_id='.$customerId.($id > 0 ? '&id='.$id : '').'&error=translogica-number');
                }
            }
            if ($shippingnetCustomerNumber !== '') {
                try {
                    CustomerExternalMappingService::assertShippingnetCustomerNumberAvailable($pdo, $shippingnetCustomerNumber, $customerId, $id > 0 ? $id : -1, (int)($shippingnetAddress['id'] ?? 0));
                } catch (Throwable $e) {
                    $_SESSION['customer_address_error'] = $e->getMessage();
                    redirect('/system/customer-address/edit?customer_id='.$customerId.($id > 0 ? '&id='.$id : '').'&error=shippingnet-number');
                }
            }

            $wasNewAddress = $id <= 0;
            try {
                // Eine noch ausstehende Migration darf Änderungen ohne Zusatznamen
                // nicht blockieren. Eingegebenen Text dagegen niemals still verwerfen.
                $hasNameAddition = DatabaseSchema::hasColumn($pdo, 'customer_addresses', 'name_addition');
                if (!$hasNameAddition) {
                    if (trim((string)$baseData[':name_addition']) !== '') {
                        throw new RuntimeException('„Weiterer Firmenname“ kann noch nicht gespeichert werden. Bitte zuerst die Datenbankmigration 362_customer_address_name_addition.sql ausführen lassen.');
                    }
                    unset($baseData[':name_addition']);
                }
                $pdo->beginTransaction();
                $addressBefore = $id > 0 ? \App\Services\CustomerMasterAudit::snapshot($pdo, 'address', $id) : null;
                $addressCreated = $id <= 0;
                if ($id > 0) {
                    $updateData = $baseData;
                    $updateData[':updated_by'] = current_user_id();
                    $updateData[':id'] = $id;
                    $statement = $pdo->prepare('UPDATE customer_addresses SET address_type=:address_type,label=:label,name=:name,'.($hasNameAddition ? 'name_addition=:name_addition,' : '').'street=:street,zip=:zip,city=:city,country_code=:country_code,region_id=:region_id,is_default=:is_default,default_delivery_equipment=:default_delivery_equipment,default_loading_time_from=:default_loading_time_from,default_loading_time_to=:default_loading_time_to,default_loading_schedule_json=:default_loading_schedule_json,default_loading_note=:default_loading_note,note=:note,updated_by=:updated_by,updated_at=NOW() WHERE id=:id AND customer_id=:customer_id');
                    $statement->execute($updateData);
                } else {
                    $insertData = $baseData;
                    $insertData[':created_by'] = current_user_id();
                    $insertData[':updated_by'] = current_user_id();
                    $statement = $pdo->prepare('INSERT INTO customer_addresses (customer_id,address_type,label,name,'.($hasNameAddition ? 'name_addition,' : '').'street,zip,city,country_code,region_id,is_default,default_delivery_equipment,default_loading_time_from,default_loading_time_to,default_loading_schedule_json,default_loading_note,note,created_by,updated_by,created_at,updated_at) VALUES (:customer_id,:address_type,:label,:name,'.($hasNameAddition ? ':name_addition,' : '').':street,:zip,:city,:country_code,:region_id,:is_default,:default_delivery_equipment,:default_loading_time_from,:default_loading_time_to,:default_loading_schedule_json,:default_loading_note,:note,:created_by,:updated_by,NOW(),NOW())');
                    $statement->execute($insertData);
                    $id = (int)$pdo->lastInsertIdForTable('customer_addresses');
                }
                if ($id <= 0) {
                    throw new RuntimeException('Adress-ID konnte nach dem Speichern nicht ermittelt werden.');
                }
                if ($addressCreated) \App\Services\CustomerMasterAudit::created($pdo, 'address', $id, (int)$customerId, current_user_id());
                else \App\Services\CustomerMasterAudit::updated($pdo, 'address', $id, (int)$customerId, current_user_id(), $addressBefore);
                \App\Services\CustomerExternalNumberService::saveShippingnet($pdo, $customerId, $id, $shippingnetCustomerNumber, $shippingnetAddressNumber, (string)($customerRow['name'] ?? ''), current_user_id());
                if ($billingInstalled && array_key_exists('is_billing_form', $_POST)) {
                    // Kennzeichen „Rechnungsadresse“ zusätzlich zur Adressart (Nutzerentscheidung 19.11.2026).
                    $pdo->prepare('UPDATE customer_addresses SET is_billing=:is_billing WHERE id=:id AND customer_id=:customer_id')
                        ->execute([':is_billing' => !empty($_POST['is_billing']) ? 1 : 0, ':id' => $id, ':customer_id' => $customerId]);
                }
                if ($tlTenantPosted !== null) {
                    $tlTenantNumbers->save($customerId, $id, $tlTenantPosted, $tlEditableTenants, (string)($customerRow['name'] ?? ''), (int)current_user_id());
                } elseif ($translogicaSubmitted) {
                    CustomerExternalNumberService::saveTranslogica($pdo, $customerId, $id, $translogicaCustomerNumber, $translogicaAddressNumber, (string)($customerRow['name'] ?? ''), current_user_id(), replaceAddressMapping: true);
                }
                if ($sourceAddressId > 0) {
                    $sourceLinks->linkAddress($sourceAddressId, $customerId, $id, (int)current_user_id());
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $_SESSION['customer_address_error'] = $e->getMessage();
                redirect('/system/customer-address/edit?customer_id='.$customerId.(!$wasNewAddress && $id > 0 ? '&id='.$id : '').($sourceAddressId > 0 ? '&source_address='.$sourceAddressId : '').'&error=save');
            }
            redirect('/system/customers/show?id='.$customerId.'&saved=1#customer-tab-panel-addresses');
        }

        $countryOptions = CountryCatalogService::options($pdo);
        $regionOptions = CountryRegionService::options($pdo);
        return (new \App\Views\ViewRenderer())->render('customer-addresses/edit', get_defined_vars());
    }
}
