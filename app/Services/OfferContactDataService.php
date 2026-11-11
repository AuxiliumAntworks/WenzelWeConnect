<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

final class OfferContactDataService
{
    public static function companyDefaults(): array {
        return [
            'company_name' => 'Wenzel Logistics GmbH',
            'street' => '',
            'zip' => '',
            'city' => '',
            'country' => 'Österreich',
            'phone' => '',
            'email' => '',
            'website' => '',
            'uid' => '',
            'company_register' => '',
            'court' => '',
            'legal_notes' => '',
            'certifications' => '',
        ];
    }

    public static function companyData(array $offer=[]): array {
        $pdo=Database::optionalPdo();
        if($pdo && (new \App\Tenancy\TenantCompanyContacts($pdo))->ready()) {
            $service=new \App\Tenancy\TenantCompanyContacts($pdo);
            $profile=$service->load($service->tenantForOffer($offer));
            return ['central'=>$profile['central'],'branches'=>$profile['branches']];
        }
        $central = self::companyDefaults();
        $rawCentral = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'wenzel_company_contact_central_json', '');
        $decodedCentral = $rawCentral !== '' ? json_decode($rawCentral, true) : null;
        if (is_array($decodedCentral)) {
            $central = array_merge($central, array_intersect_key($decodedCentral, $central));
        }

        $branches = [];
        $rawBranches = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'wenzel_company_contact_branches_json', '[]');
        $decodedBranches = $rawBranches !== '' ? json_decode($rawBranches, true) : null;
        if (is_array($decodedBranches)) {
            foreach ($decodedBranches as $branch) {
                if (!is_array($branch)) { continue; }
                $row = [
                    'name' => trim((string)($branch['name'] ?? '')),
                    'street' => trim((string)($branch['street'] ?? '')),
                    'zip' => trim((string)($branch['zip'] ?? '')),
                    'city' => trim((string)($branch['city'] ?? '')),
                    'country' => trim((string)($branch['country'] ?? '')),
                    'phone' => trim((string)($branch['phone'] ?? '')),
                    'email' => trim((string)($branch['email'] ?? '')),
                ];
                if (implode('', $row) !== '') { $branches[] = $row; }
            }
        }

        return ['central' => $central, 'branches' => $branches];
    }

    public static function companyPdfSettings(array $offer=[]): array {
        $pdo=Database::optionalPdo();
        if($pdo && (new \App\Tenancy\TenantCompanyContacts($pdo))->ready()) {
            $service=new \App\Tenancy\TenantCompanyContacts($pdo);$profile=$service->load($service->tenantForOffer($offer));
            return ['title'=>$profile['pdf_title'],'page_break_mode'=>$profile['page_break_mode']];
        }
        $title = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'wenzel_company_contact_pdf_title', 'Firmenkontaktdaten Wenzel'));
        if ($title === '') {
            $title = 'Firmenkontaktdaten Wenzel';
        }
        $pageBreakMode = \App\Services\OfferBlockPageFlowService::normalizeMode((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'wenzel_company_contact_page_break_mode', 'none'));
        return [
            'title' => $title,
            'page_break_mode' => $pageBreakMode,
        ];
    }

    public static function saveCompanyPdfSettings(string $title, string $pageBreakMode): void {
        $pdo = Database::pdo();
        if((new \App\Tenancy\TenantCompanyContacts($pdo))->ready())throw new \DomainException('Firmendaten ausschließlich über die Mandantenpflege speichern.');
        $title = trim($title) !== '' ? trim($title) : 'Firmenkontaktdaten Wenzel';
        $pageBreakMode = \App\Services\OfferBlockPageFlowService::normalizeMode($pageBreakMode);
        $save = static function(string $key, string $value, string $type, string $label, string $description) use ($pdo): void {
            $stmt = $pdo->prepare('INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES (:k,:v,:t,:l,:d,1,NOW(),NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), setting_type=VALUES(setting_type), label=VALUES(label), description=VALUES(description), is_active=1, updated_at=NOW()');
            $stmt->execute([':k'=>$key, ':v'=>$value, ':t'=>$type, ':l'=>$label, ':d'=>$description]);
        };
        $save('wenzel_company_contact_pdf_title', $title, 'string', 'PDF-Bausteinname Firmenkontakt', 'Überschrift des Pflichtbausteins Firmenkontakt in der PDF-Ausgabe.');
        $save('wenzel_company_contact_page_break_mode', $pageBreakMode, 'string', 'PDF-Seitenumbruch Firmenkontakt', 'Seitenumbruchsteuerung für den Pflichtbaustein Firmenkontakt.');
    }

    public static function companyPageFlowMode(array $offer=[]): string {
        $settings = self::companyPdfSettings($offer);
        return (string)$settings['page_break_mode'];
    }

    public static function saveCompany(array $central, array $branches): void {
        $pdo = Database::pdo();
        if((new \App\Tenancy\TenantCompanyContacts($pdo))->ready())throw new \DomainException('Firmendaten ausschließlich über die Mandantenpflege speichern.');
        $save = static function(string $key, string $value, string $label, string $description) use ($pdo): void {
            $stmt = $pdo->prepare('INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES (:k,:v,"json",:l,:d,1,NOW(),NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), label=VALUES(label), description=VALUES(description), is_active=1, updated_at=NOW()');
            $stmt->execute([':k'=>$key, ':v'=>$value, ':l'=>$label, ':d'=>$description]);
        };
        $save('wenzel_company_contact_central_json', json_encode($central, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), 'Wenzel Zentrale Kontaktdaten', 'Pflichtblock Firmenkontaktdaten für jedes Angebots-PDF.');
        $save('wenzel_company_contact_branches_json', json_encode(array_values($branches), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), 'Wenzel Niederlassungen', 'Weitere Niederlassungen für den Pflichtblock Firmenkontaktdaten.');
    }

    public static function bookingData(?PDO $connection = null, bool $fresh = false): array {
        if ($fresh && $connection) {
            $query=$connection->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=? AND is_active=1 LIMIT 1');
            $query->execute(['wenzel_booking_contacts_json']);$raw=(string)($query->fetchColumn() ?: '[]');
        } else {
            $raw = \App\Services\SettingsReader::offer($connection ?? \App\Core\Database::optionalPdo(), 'wenzel_booking_contacts_json', '[]');
        }
        $decoded = $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($decoded)) { return []; }
        $rows = [];
        foreach ($decoded as $row) {
            if (!is_array($row)) { continue; }
            $areaId = (int)($row['area_id'] ?? 0);
            $areaName = trim((string)($row['area_name'] ?? ''));
            $title = trim((string)($row['title'] ?? ''));
            $phone = trim((string)($row['phone'] ?? ''));
            $email = trim((string)($row['email'] ?? ''));
            $note = trim((string)($row['note'] ?? ''));
            $qrValue = trim((string)($row['qr_value'] ?? ''));
            $active = !empty($row['is_active']) ? 1 : 0;
            $sort = (int)($row['sort_order'] ?? 100);
            if ($areaName === '' && $areaId <= 0) { $areaName = 'Allgemein'; }
            if ($title === '') { $title = $areaName !== '' ? $areaName : 'Allgemein'; }
            if ($phone === '' && $email === '' && $note === '') { continue; }
            $rows[] = [
                'area_id' => $areaId,
                'area_name' => $areaName,
                'title' => $title,
                'phone' => $phone,
                'email' => $email,
                'note' => $note,
                'qr_value' => $qrValue,
                'is_active' => $active,
                'sort_order' => $sort,
            ];
        }
        usort($rows, static fn($a,$b) => [$a['sort_order'], $a['title']] <=> [$b['sort_order'], $b['title']]);
        return $rows;
    }

    public static function saveBooking(array $rows): void {
        $clean = [];
        foreach ($rows as $row) {
            if (!is_array($row)) { continue; }
            $areaId = (int)($row['area_id'] ?? 0);
            $areaName = trim((string)($row['area_name'] ?? ''));
            $title = trim((string)($row['title'] ?? ''));
            $phone = trim((string)($row['phone'] ?? ''));
            $email = trim((string)($row['email'] ?? ''));
            $note = trim((string)($row['note'] ?? ''));
            $qrValue = trim((string)($row['qr_value'] ?? ''));
            if ($title === '') { $title = $areaName !== '' ? $areaName : 'Allgemein'; }
            if ($phone === '' && $email === '' && $note === '') { continue; }
            $clean[] = [
                'area_id' => $areaId,
                'area_name' => $areaName,
                'title' => $title,
                'phone' => $phone,
                'email' => $email,
                'note' => $note,
                'qr_value' => $qrValue,
                'is_active' => !empty($row['is_active']) ? 1 : 0,
                'sort_order' => (int)($row['sort_order'] ?? 100),
            ];
        }
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES ("wenzel_booking_contacts_json", :v, "json", "Allgemeine Buchungskontakte", "Telefon und E-Mail für Auftragsbuchungen je Bereich.", 1, NOW(), NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), setting_type=VALUES(setting_type), label=VALUES(label), description=VALUES(description), is_active=1, updated_at=NOW()');
        $stmt->execute([':v' => json_encode(array_values($clean), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
    }

    public static function warehouseBookingContacts(int $offerId, ?PDO $connection = null, bool $strict = false, ?array $warehouseCatalog = null): array {
        if ($offerId <= 0) { return []; }
        try {
            $pdo = $connection ?? Database::pdo();
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances') || !\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'data_json')) { return []; }
            $enabledSql = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'is_enabled') ? ' AND COALESCE(is_enabled,1)=1' : '';
            if ($strict) {
                // Strict (tenant) path: every saved block carries an empty "warehouse" structure, so only
                // Lagerlogistik blocks may need the captured catalog – the same rule as TenantOfferPdfWarehouseCatalog.
                $columns = \App\Core\DatabaseSchema::columns($pdo, 'offer_block_instances');
                $select = 'i.data_json'.(isset($columns['block_code']) ? ',i.block_code' : '');
                $join = '';
                if (isset($columns['block_id']) && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_blocks')) {
                    $libraryColumns = \App\Core\DatabaseSchema::columns($pdo, 'offer_blocks');
                    $select .= (isset($libraryColumns['code']) ? ',b.code AS library_code' : '').(isset($libraryColumns['config_json']) ? ',b.config_json' : '');
                    $join = ' LEFT JOIN offer_blocks b ON b.id=i.block_id';
                }
                $stmt = $pdo->prepare('SELECT '.$select.' FROM offer_block_instances i'.$join.' WHERE i.offer_id=:offer_id'.($enabledSql !== '' ? ' AND COALESCE(i.is_enabled,1)=1' : '').' ORDER BY i.sort_order,i.id');
            } else {
                $stmt = $pdo->prepare('SELECT data_json FROM offer_block_instances WHERE offer_id=:offer_id'.$enabledSql.' ORDER BY sort_order,id');
            }
            $stmt->execute([':offer_id'=>$offerId]);
            $rows = [];
            $seen = [];
            foreach ($stmt->fetchAll() ?: [] as $blockRow) {
                $raw = (string)($blockRow['data_json'] ?? '');
                if ($raw === '' || !str_contains($raw, 'warehouse')) { continue; }
                $decoded = json_decode($raw, true);
                if (!is_array($decoded)) { continue; }
                if ($strict && !self::isWarehouseBookingSource($blockRow)) { continue; }
                if ($strict && !$warehouseCatalog) { throw new \DomainException('Erfasster Lagerkatalog für Auftragskontakte fehlt.'); }
                $warehouse = \App\Services\OfferWarehouseService::effectiveData($decoded, $warehouseCatalog);
                $bookingLocations=\App\Services\OfferWarehouseLocations::selected($warehouse);
                if(!$bookingLocations&&!array_key_exists('warehouse_locations',$warehouse)&&trim((string)($warehouse['warehouse_order_email']??''))!=='')$bookingLocations=[['name'=>'','order_email'=>$warehouse['warehouse_order_email'],'show_booking_email'=>true]];
                foreach($bookingLocations as $selectedWarehouse){
                    if(!$selectedWarehouse['show_booking_email'])continue;
                    $email=trim((string)$selectedWarehouse['order_email']);
                    $location=(string)$selectedWarehouse['name'];
                    if($email==='')continue;
                    $key=mb_strtolower($location.'|'.$email,'UTF-8');
                    if(isset($seen[$key]))continue;$seen[$key]=true;
                    $rows[]=['area_id'=>-80,'area_name'=>'Lagerlogistik','title'=>'Beauftragung','phone'=>'','email'=>$email,'note'=>'','qr_value'=>'mailto:'.$email,'is_active'=>1,'sort_order'=>5];
                }
            }
            return $rows;
        } catch (Throwable $e) {
            if ($strict) { throw $e; }
            error_log('wenzel_offer_warehouse_booking_contacts failed: '.$e->getMessage());
            return [];
        }
    }

    /** Strict path only: block kind as used by the tenant PDF structure; undeterminable rows stay candidates. */
    private static function isWarehouseBookingSource(array $blockRow): bool {
        if (!array_key_exists('block_code', $blockRow) && !array_key_exists('library_code', $blockRow) && !array_key_exists('config_json', $blockRow)) { return true; }
        $code = trim((string)($blockRow['block_code'] ?? ''));
        if ($code === '') { $code = (string)($blockRow['library_code'] ?? ''); }
        return \App\Services\OfferBlockEditorRegistry::kind(['block_code' => $code, 'config_json' => $blockRow['config_json'] ?? null, 'data_json' => $blockRow['data_json'] ?? '']) === 'warehouse_logistics';
    }

    public static function groupPersons(array $rows, string $processorLabel = 'Innendienst'): array {
        $assignmentRoleLabels = [
            'area_lead' => ['label' => 'Bereichsleitung', 'sort' => 10],
            'sales' => ['label' => 'Kundenbetreuer', 'sort' => 20],
            'processor' => ['label' => $processorLabel, 'sort' => 30],
            'dispatcher' => ['label' => 'Disposition', 'sort' => 40],
            'warehouse' => ['label' => 'Lagerverwaltung', 'sort' => 50],
        ];
        // The caller has already applied PDF visibility and offer/profile filters.
        // Pick one highest visible role per contact across all department groups.
        $persons = [];
        foreach ($rows as $row) {
            $id = (int)($row['id'] ?? 0);
            if ($id <= 0) { continue; }
            $priority = $assignmentRoleLabels[self::personOutputRole($row)]['sort'] ?? 999;
            if (!isset($persons[$id]) || $priority < $persons[$id]['priority']) {
                $persons[$id] = ['priority' => $priority, 'row' => $row];
            }
        }
        $rows = array_column(array_values($persons), 'row');
        $groups = [];
        foreach ($rows as $row) {
            $id = (int)($row['id'] ?? 0);
            if ($id <= 0) { continue; }

            // Hierarchie: Abteilung -> Rolle -> Ansprechpartner alphabetisch.
            // Abteilung kommt bevorzugt aus dem Bereich/area, Fallback Department.
            $area = trim((string)($row['area_name'] ?? ''));
            $dept = trim((string)($row['department_name'] ?? ''));
            $roleLikeDepartments = ['innendienst','außendienst','aussendienst','kundenbetreuer','sales','processor','kontakt','ansprechpartner'];
            $deptNorm = mb_strtolower($dept);
            $departmentTitle = $area !== '' ? $area : ($dept !== '' && !in_array($deptNorm, $roleLikeDepartments, true) ? $dept : 'Allgemein');
            $departmentSort = $area !== '' ? (int)($row['area_sort'] ?? 999) : (int)($row['department_sort'] ?? 999);

            $assignmentRole = self::personOutputRole($row);
            if (isset($assignmentRoleLabels[$assignmentRole])) {
                $roleTitle = $assignmentRoleLabels[$assignmentRole]['label'];
                $roleSort = (int)$assignmentRoleLabels[$assignmentRole]['sort'];
            } else {
                $roleTitle = trim((string)($row['contact_role_name'] ?? ''));
                if ($roleTitle === '') {
                    $roleTitle = trim((string)($row['role_title'] ?? ''));
                }
                if ($roleTitle === '') { $roleTitle = 'Ansprechpartner'; }
                $roleSort = (int)($row['contact_role_sort'] ?? 999);
            }

            $departmentKey = sprintf('%06d|%s', $departmentSort, mb_strtolower($departmentTitle));
            $roleKey = sprintf('%06d|%s', $roleSort, mb_strtolower($roleTitle));
            if (!isset($groups[$departmentKey])) {
                $groups[$departmentKey] = ['title' => $departmentTitle, 'roles' => []];
            }
            if (!isset($groups[$departmentKey]['roles'][$roleKey])) {
                $groups[$departmentKey]['roles'][$roleKey] = ['title' => $roleTitle, 'rows' => [], 'seen' => []];
            }
            if (isset($groups[$departmentKey]['roles'][$roleKey]['seen'][$id])) { continue; }
            $groups[$departmentKey]['roles'][$roleKey]['seen'][$id] = true;
            $groups[$departmentKey]['roles'][$roleKey]['rows'][] = $row;
        }
        ksort($groups, SORT_NATURAL);


        return $groups;
    }

    private static function personOutputRole(array $row): string {
        $role = trim((string)($row['assignment_role'] ?? ''));
        if ($role !== '') { return $role; }
        $role = trim((string)($row['contact_role_code'] ?? ''));
        if ($role !== '') { return $role; }
        // Contextless historical previews can expose only the role label.
        $label = trim((string)($row['contact_role_name'] ?? ''));
        if ($label === '') { $label = trim((string)($row['role_title'] ?? '')); }
        return match (mb_strtolower($label, 'UTF-8')) {
            'bereichsleitung' => 'area_lead',
            'außendienst', 'aussendienst', 'kundenbetreuer' => 'sales',
            'innendienst' => 'processor',
            'disposition' => 'dispatcher',
            'lagerverwaltung' => 'warehouse',
            default => '',
        };
    }

    public static function bookingRowsForPdf(?int $offerId = null, ?PDO $connection = null, ?callable $authorizeContact = null, bool $allowGlobalDefaults = true, ?array $warehouseCatalog = null): array {
        $daily=$offerId!==null && $offerId>0 ? OfferDailyOrderMailService::forOffer($connection??Database::pdo(),$offerId) : null;
        if ($daily!==null && $daily['enabled']) {
            return OfferSalesOrderMailService::position($connection??Database::pdo(),$offerId)==='booking'
                ? OfferDailyOrderMailService::rows($connection??Database::pdo(),$offerId,$authorizeContact) : [];
        }
        $rows=self::baseBookingRowsForPdf($offerId,$connection,$authorizeContact,$allowGlobalDefaults,$warehouseCatalog);
        if ($daily!==null) return $rows; // Explicitly off: only the normal automatic derivation.
        return $offerId !== null && $offerId > 0
            ? OfferSalesOrderMailService::appendForPdf($connection ?? Database::pdo(),$offerId,$rows,$authorizeContact) : $rows;
    }

    private static function baseBookingRowsForPdf(?int $offerId, ?PDO $connection, ?callable $authorizeContact, bool $allowGlobalDefaults, ?array $warehouseCatalog): array {
        $pdo = $connection ?? ($offerId !== null && $offerId > 0 ? Database::pdo() : null);
        $warehouseBookingRows = ($offerId !== null && $offerId > 0) ? self::warehouseBookingContacts((int)$offerId, $pdo, $authorizeContact !== null, $warehouseCatalog) : [];
        if ($offerId !== null && $offerId > 0) {
            $fallbackRows = OfferBookingFallbackService::rowsWhenMissing($pdo, $offerId, (bool)$warehouseBookingRows);
            if ($fallbackRows) {
                $fallbackRows = OfferBookingFallbackService::withoutWarehouseCovered($pdo, $fallbackRows, (bool)$warehouseBookingRows);
                $hasDepartmentMail = OfferContactAreaService::orderMailContextsForDispatchers($pdo, array_column(
                    OfferContactAssignmentService::contactsByRole($offerId, 'dispatcher', $pdo), 'id'
                ), false, OfferContactDepartmentService::stored($pdo,$offerId)['dispatcher']??[]);
                $dispatcherRows = $hasDepartmentMail ? OfferContactAssignmentService::dispatcherBookingContacts($offerId, $pdo, $authorizeContact) : [];
                return array_merge($fallbackRows, OfferOrderMailPdfService::filter($pdo, $offerId, $dispatcherRows, false), $warehouseBookingRows);
            }
        }
        $dispatcherBookingRows = ($offerId !== null && $offerId > 0) ? \App\Services\OfferContactAssignmentService::dispatcherBookingContacts((int)$offerId, $pdo, $authorizeContact) : [];
        if ($dispatcherBookingRows) {
            return array_merge(OfferOrderMailPdfService::filter($pdo, (int)$offerId, $dispatcherBookingRows), $warehouseBookingRows);
        }
        $offerSpecificRows = array_values(array_merge($dispatcherBookingRows, $warehouseBookingRows));
        if (!$offerSpecificRows && !$allowGlobalDefaults) { throw new \DomainException('Globale Buchungskontakte sind diesem Mandanten nicht freigegeben.'); }
        $rows = $offerSpecificRows ?: array_values(array_filter(self::bookingData($pdo, $authorizeContact !== null), static fn($r) => !empty($r['is_active'])));

        // v1079: Auftragskontakte exakt nach den im Angebot aktiven Fachprofilen filtern.
        // Es gibt keinen stillen Stückgut-Fallback mehr. Damit erhält ein reines
        // Lagerlogistik-Angebot ausschließlich Lagerlogistik-Auftragskontakte.
        if (!$offerSpecificRows && $rows && $offerId !== null && $offerId > 0) {
            $allRowsBeforeProfileFilter = $rows;
            try {
                $profiles = \App\Services\OfferStructureService::profilesForOffer($pdo, (int)$offerId);
                $filteredRows = array_values(array_filter($rows, static fn(array $row): bool => \App\Services\OfferStructureService::contactMatchesProfiles($row, $profiles)));
                // v1160: Auftragskontakt im PDF nicht komplett ausblenden, wenn ein
                // Angebotsprofil noch nicht auf die gepflegten Buchungskontakte passt.
                // Dann lieber die aktiven Buchungskontakte ausgeben als einen fehlenden
                // Pflicht-/Kontaktabschnitt im Angebot erzeugen.
                $rows = $filteredRows ?: $allRowsBeforeProfileFilter;
            } catch (Throwable $e) {
                if ($authorizeContact !== null) { throw $e; }
                error_log('wenzel_booking_contacts_pdf_html profile filter failed: '.$e->getMessage());
                $rows = $allRowsBeforeProfileFilter;
            }
        }
        if (!$rows) { return []; }


        return $rows;
    }
}
