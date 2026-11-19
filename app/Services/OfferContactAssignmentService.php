<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Audit;
use PDO;
use Throwable;

final class OfferContactAssignmentService
{
    public function save(PDO $pdo,int $offerId,int $customerId,array $saved,array $post,bool $canManageSales = false,?int $tenantId=null): void
    {
        if(isset($post['customer_contacts_present'])){\App\Services\OfferCustomerContactService::save($pdo,$offerId,$customerId,(int)$saved['customer_contact_id'],(array)$saved['customer_contact_ids'],(array)$saved['customer_contact_email_ids']);}
        SalesAssignmentService::fromOfferForm($pdo,$offerId,$customerId,$post,$canManageSales,!empty($saved['is_new']),!empty($saved['customer_changed']),$tenantId);
        OfferBookingFallbackService::save($pdo,$offerId,$post);
        if(!isset($post['wenzel_contacts_present'])){ OfferContactPdfService::save($pdo,$offerId,$post); return; }
        $posted=is_array($post['wenzel_contacts']??null)?$post['wenzel_contacts']:[];
        if(isset($post['wenzel_processor_contact_id']))$posted['processor'][]=(int)$post['wenzel_processor_contact_id'];
        if(isset($post['wenzel_sales_contact_id']))$posted['sales'][]=(int)$post['wenzel_sales_contact_id'];
        $assignments=[];
        foreach(['processor','dispatcher','warehouse'] as $role){$ids=$posted[$role]??[];if(!is_array($ids))$ids=[$ids];$ids=array_values(array_unique(array_filter(array_map('intval',$ids),static fn(int $id): bool=>$id>0)));foreach($ids as $contactId){if(\App\Services\OfferContactRoleService::isValid($pdo, $contactId, $role))$assignments[]=['contact_id'=>$contactId,'role'=>$role,'show_on_pdf'=>1];}}
        // Manuelle Mailbox-Zuordnungen aus Altangeboten bleiben als enger Fallback
        // erhalten, bis für die Abteilung des Disponenten eine Auftragsmail gepflegt ist.
        if($offerId>0&&\App\Core\DatabaseSchema::cachedTableExists($pdo,'offer_contact_assignments')){try{$legacyMailboxStmt=$pdo->prepare('SELECT contact_id FROM offer_contact_assignments WHERE offer_id=:offer_id AND assignment_role="mailbox"');$legacyMailboxStmt->execute([':offer_id'=>$offerId]);foreach($legacyMailboxStmt->fetchAll(PDO::FETCH_COLUMN)?:[] as $legacyMailboxId){$legacyMailboxId=(int)$legacyMailboxId;if($legacyMailboxId>0&&\App\Services\OfferContactRoleService::isValid($pdo, $legacyMailboxId, 'mailbox'))$assignments[]=['contact_id'=>$legacyMailboxId,'role'=>'mailbox','show_on_pdf'=>1];}}catch(Throwable){}}
        if(!array_filter($assignments,static fn(array $row): bool=>$row['role']==='processor')&&!$this->isPureDailyPriceOffer($pdo,$offerId)){try{$fallback=\App\Services\OfferContactDefaultService::authorContact($offerId);if($fallback&&(int)($fallback['id']??0)>0&&\App\Services\OfferContactRoleService::isValid($pdo, (int)$fallback['id'], 'processor'))$assignments[]=['contact_id'=>(int)$fallback['id'],'role'=>'processor','show_on_pdf'=>1];}catch(Throwable){}}
        $assignments=OfferContactDepartmentService::attach($pdo,$offerId,$assignments,$post);
        $assignments=\App\Services\OfferContactAreaService::applyLeadAssignments($pdo, $assignments, !\App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo, $offerId));
        if(\App\Core\DatabaseSchema::cachedTableExists($pdo,'offer_contact_assignments'))self::saveAssignments($pdo, $offerId, $assignments, applyUserDefaults:true);
        OfferContactPdfService::save($pdo,$offerId,$post);
    }

    private function isPureDailyPriceOffer(PDO $pdo,int $offerId): bool
    {
        return $offerId>0&&\App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo, $offerId);
    }

    public static function dispatcherBookingContacts(int $offerId, ?PDO $connection = null, ?callable $authorizeContact = null): array {
        if ($offerId <= 0) { return []; }
        try {
            $pdo = $connection ?? Database::pdo();
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_contact_assignments') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) { return []; }
            $visibleSql = self::visibleSql($pdo, 'oca');
            $hasArea = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_areas') && \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'area_id');
            $hasRole = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_roles') && \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'role_id');
            $areaSelect = $hasArea ? ', ca.name AS area_name, ca.sort_order AS area_sort' : ', NULL AS area_name, 999 AS area_sort';
            $roleSelect = $hasRole ? ', cr.name AS contact_role_name, cr.sort_order AS contact_role_sort' : ', NULL AS contact_role_name, 999 AS contact_role_sort';
            $orderParts = [];
            $orderParts[] = $hasArea ? 'COALESCE(ca.sort_order,999)' : '999';
            $orderParts[] = $hasRole ? 'COALESCE(cr.sort_order,999)' : '999';
            if (\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'sort_order')) { $orderParts[] = 'COALESCE(wc.sort_order,100)'; }
            $orderParts[] = 'wc.name';
            $sql = 'SELECT wc.*, oca.assignment_role'.$areaSelect.$roleSelect.'
                FROM offer_contact_assignments oca
                JOIN wenzel_contacts wc ON wc.id=oca.contact_id'
                .($hasArea ? ' LEFT JOIN wenzel_contact_areas ca ON ca.id=wc.area_id' : '')
                .($hasRole ? ' LEFT JOIN wenzel_contact_roles cr ON cr.id=wc.role_id' : '').'
                WHERE oca.offer_id=:offer_id
                  AND oca.assignment_role="mailbox"
                  AND wc.is_active=1
                  AND '.$visibleSql.'=1
                ORDER BY '.implode(', ', $orderParts);
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':offer_id'=>$offerId]);
            $rows = [];
            $seen = [];
            $appendBookingContact = static function(array $contact) use ($pdo, &$rows, &$seen, $authorizeContact): void {
                $contactId = (int)($contact['id'] ?? 0);
                if ($contactId <= 0 || !\App\Services\OfferContactRoleService::isValid($pdo, $contactId, 'mailbox')) { return; }
                if ($authorizeContact !== null) { $authorizeContact($contactId); }
                $name = \App\Services\PersonNameService::display((string)($contact['first_name'] ?? ''), (string)($contact['last_name'] ?? ''), (string)($contact['name'] ?? ''));
                if ($name === '') { $name = 'Auftragsmail'; }
                $email = trim((string)($contact['email'] ?? ''));
                $phone = trim((string)(($contact['phone'] ?? '') ?: ($contact['mobile'] ?? '')));
                $area = trim((string)($contact['area_name'] ?? ''));
                if ($email === '' && $phone === '') { return; }
                $key = mb_strtolower(($email !== '' ? $email : $phone).'|'.$name, 'UTF-8');
                if (isset($seen[$key])) { return; }
                $seen[$key] = true;
                $rows[] = [
                    'area_id' => 0,
                    'area_name' => $area !== '' ? $area : 'Auftragsmail',
                    'title' => 'Beauftragung',
                    'phone' => $phone,
                    'email' => $email,
                    'note' => '',
                    'qr_value' => $email !== '' ? 'mailto:'.$email : '',
                    'is_active' => 1,
                    'sort_order' => 10 + count($rows),
                ];
            };
            $dispatcherStmt = $pdo->prepare('SELECT contact_id FROM offer_contact_assignments
                WHERE offer_id=:offer_id AND assignment_role="dispatcher"');
            $dispatcherStmt->execute([':offer_id'=>$offerId]);
            $dispatcherContactIds = array_values(array_unique(array_filter(array_map(
                'intval',
                $dispatcherStmt->fetchAll(PDO::FETCH_COLUMN) ?: []
            ))));
            foreach (\App\Services\OfferContactAreaService::orderMailContextsForDispatchers($pdo, $dispatcherContactIds, false, OfferContactDepartmentService::stored($pdo,$offerId)['dispatcher'] ?? []) as $departmentMail) {
                $departmentMail['area_name'] = (string)($departmentMail['department_name'] ?? 'Auftragsmail');
                $appendBookingContact($departmentMail);
            }
            // Sobald die neue Abteilungszuordnung greift, dürfen alte manuelle bzw.
            // bereichsbasierte Mailbox-Zuordnungen nicht zusätzlich ausgegeben werden.
            if ($rows) { return $rows; }
            foreach ($stmt->fetchAll() ?: [] as $contact) {
                $appendBookingContact($contact);
            }

            if ($hasArea) {
                $areaStmt = $pdo->prepare('SELECT DISTINCT wc.area_id
                    FROM offer_contact_assignments oca
                    JOIN wenzel_contacts wc ON wc.id=oca.contact_id
                    WHERE oca.offer_id=:offer_id
                      AND oca.assignment_role="dispatcher"
                      AND wc.is_active=1
                      AND wc.area_id IS NOT NULL');
                $areaStmt->execute([':offer_id'=>$offerId]);
                $areaIds = array_values(array_unique(array_filter(array_map('intval', $areaStmt->fetchAll(PDO::FETCH_COLUMN) ?: []), static fn(int $id): bool => $id > 0)));
                if ($areaIds) {
                    $roleCheck = \App\Services\OfferContactRoleService::conditions($pdo, 'mailbox', 'wc');
                    $placeholders = implode(',', array_fill(0, count($areaIds), '?'));
                    $mailboxSql = 'SELECT wc.*, "mailbox" AS assignment_role'.$areaSelect.$roleSelect.'
                        FROM wenzel_contacts wc'
                        .($hasArea ? ' LEFT JOIN wenzel_contact_areas ca ON ca.id=wc.area_id' : '')
                        .($hasRole ? ' LEFT JOIN wenzel_contact_roles cr ON cr.id=wc.role_id' : '')
                        .$roleCheck['joins'].'
                        WHERE wc.is_active=1
                          AND wc.area_id IN ('.$placeholders.')
                          AND '.$roleCheck['where'].'
                        ORDER BY '.implode(', ', $orderParts);
                    $mailboxStmt = $pdo->prepare($mailboxSql);
                    $mailboxStmt->execute($areaIds);
                    foreach ($mailboxStmt->fetchAll() ?: [] as $contact) {
                        $appendBookingContact($contact);
                    }
                }
            }
            return $rows;
        } catch (Throwable $e) {
            if ($authorizeContact !== null) { throw $e; }
            error_log('wenzel_offer_dispatcher_booking_contacts failed: '.$e->getMessage());
            return [];
        }
    }

    public static function personsForPdf(PDO $pdo, ?int $offerId = null, array $outputData = [], bool $strict = false): array {
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) {
            return [];
        }

        // Ansprechpartner im Angebot kommen aus der expliziten Baustein-Auswahl.
        // Der globale Fallback auf alle Stammdaten ist nur noch fuer kontextlose
        // Vorschau-/Altdarstellungen ohne Angebots-ID erlaubt.
        $hasPdfDefaultFlag = \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'show_on_pdf_default');
        $hasArea = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_areas') && \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'area_id');
        $hasRole = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_roles') && \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'role_id');
        $hasFunctionTitle = \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'function_title');
        $pdfOverrides = OfferContactPdfService::forPdf($pdo, (int)$offerId, $outputData);
        $contactOutputRoles = array_replace(array_fill_keys(array_keys(OfferContactPdfService::LABELS), 1), $pdfOverrides);

        $areaSelect = $hasArea ? ', ca.name AS area_name, COALESCE(ca.sort_order, 999) AS area_sort' : ', NULL AS area_name, 999 AS area_sort';
        $roleSelect = $hasRole ? ', cr.name AS contact_role_name, COALESCE(cr.sort_order, 999) AS contact_role_sort, cr.code AS contact_role_code' : ', NULL AS contact_role_name, 999 AS contact_role_sort, NULL AS contact_role_code';
        $functionSelect = $hasFunctionTitle ? ', wc.function_title AS function_title' : ', wc.role_title AS function_title';

        $loadRows = static function(bool $pdfOnly) use ($pdo, $hasPdfDefaultFlag, $hasArea, $hasRole, $areaSelect, $roleSelect, $functionSelect): array {
            $pdfDefaultWhere = ($pdfOnly && $hasPdfDefaultFlag) ? ' AND COALESCE(wc.show_on_pdf_default,0)=1' : '';
            $sql = 'SELECT wc.*, NULL AS assignment_role, COALESCE(d.name, "Allgemein") AS department_name, COALESCE(d.sort_order, 999) AS department_sort'
                . $areaSelect . $roleSelect . $functionSelect . '
                FROM wenzel_contacts wc
                LEFT JOIN wenzel_contact_departments d ON d.id = wc.department_id'
                . ($hasArea ? ' LEFT JOIN wenzel_contact_areas ca ON ca.id = wc.area_id' : '')
                . ($hasRole ? ' LEFT JOIN wenzel_contact_roles cr ON cr.id = wc.role_id' : '') . '
                WHERE wc.is_active=1'.$pdfDefaultWhere.'
                ORDER BY COALESCE(ca.sort_order, d.sort_order, 999), COALESCE(ca.name, d.name, "Allgemein"), COALESCE(cr.sort_order, 999), COALESCE(cr.name, wc.role_title, "Ansprechpartner"), wc.name, wc.id';
            $stmt = $pdo->query($sql);
            return $stmt ? ($stmt->fetchAll() ?: []) : [];
        };

        $rows = [];
        $assignmentRowsLoaded = false;
        if ($offerId !== null && $offerId > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_contact_assignments')) {
            try {
                if (method_exists(\App\Services\OfferContactSchemaService::class, 'ensureAssignments')) {
                    \App\Services\OfferContactSchemaService::ensureAssignments($pdo);
                }
                $pdfExpr = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'show_on_pdf')
                    ? 'COALESCE(oca.show_on_pdf,1)'
                    : (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'show_on_offer') ? 'COALESCE(oca.show_on_offer,1)' : '1');
                $assignmentCountStmt = $pdo->prepare('SELECT COUNT(*) FROM offer_contact_assignments WHERE offer_id=:offer_id AND assignment_role IN ("processor","sales","dispatcher","area_lead","mailbox","warehouse")');
                $assignmentCountStmt->execute([':offer_id'=>(int)$offerId]);
                $assignmentRowsLoaded = (int)$assignmentCountStmt->fetchColumn() > 0;
                $assignmentOrderParts = ['FIELD(oca.assignment_role,"sales","processor","area_lead","dispatcher","warehouse")'];
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'sort_order')) { $assignmentOrderParts[] = 'oca.sort_order'; }
                $assignmentOrderParts[] = $hasArea ? 'COALESCE(ca.sort_order, d.sort_order, 999)' : 'COALESCE(d.sort_order, 999)';
                $assignmentOrderParts[] = $hasRole ? 'COALESCE(cr.sort_order, 999)' : '999';
                $assignmentOrderParts[] = 'wc.name';
                $assignmentOrderParts[] = 'wc.id';
                $overrideRoles = array_keys($pdfOverrides);
                $overrideSql = $overrideRoles ? "oca.assignment_role IN ('".implode("','", $overrideRoles)."') OR " : '';
                $assignmentPdfWhere = ' AND ('.$overrideSql.$pdfExpr.'=1)';
                $sql = 'SELECT wc.*, oca.assignment_role, COALESCE(d.name, "Allgemein") AS department_name, COALESCE(d.sort_order, 999) AS department_sort'
                    . $areaSelect . $roleSelect . $functionSelect . ', '.$pdfExpr.' AS assignment_show_on_pdf
                    FROM offer_contact_assignments oca
                    JOIN wenzel_contacts wc ON wc.id=oca.contact_id
                    LEFT JOIN wenzel_contact_departments d ON d.id = wc.department_id'
                    . ($hasArea ? ' LEFT JOIN wenzel_contact_areas ca ON ca.id = wc.area_id' : '')
                    . ($hasRole ? ' LEFT JOIN wenzel_contact_roles cr ON cr.id = wc.role_id' : '') . '
                    WHERE oca.offer_id=:offer_id
                      AND oca.assignment_role IN ("processor","sales","dispatcher","area_lead","warehouse")
                      AND wc.is_active=1
                      '.$assignmentPdfWhere.'
                    ORDER BY '.implode(', ', $assignmentOrderParts);
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':offer_id'=>(int)$offerId]);
                $rows = $stmt->fetchAll() ?: [];
                if ($rows) {
                    $rows = array_values(array_filter($rows, static function(array $row) use ($pdo, $contactOutputRoles): bool {
                        $assignmentRole = (string)($row['assignment_role'] ?? '');
                        if (array_key_exists($assignmentRole, $contactOutputRoles) && empty($contactOutputRoles[$assignmentRole])) { return false; }
                        if (!in_array($assignmentRole, ['processor','sales','dispatcher','area_lead','warehouse'], true)) { return true; }
                        return \App\Services\OfferContactRoleService::isValid($pdo, (int)($row['id'] ?? 0), $assignmentRole);
                    }));
                }
                if (\App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo, (int)$offerId)) {
                    // Lagerverwaltung folgt bei reinen Tagespreisangeboten der Disposition (Nutzerentscheidung 10.11.2026).
                    $rows = array_values(array_filter($rows, static fn(array $row): bool =>
                        !in_array((string)($row['assignment_role'] ?? ''), ['dispatcher','area_lead','warehouse'], true)
                    ));
                } else {
                    // Die Bereichsleitung folgt der Auswahl der Disponenten, unabhängig
                    // davon, ob der Disponent selbst im PDF sichtbar geschaltet ist.
                    $seedStmt = $pdo->prepare('SELECT oca.contact_id, oca.assignment_role AS role, '.$pdfExpr.' AS show_on_pdf
                        FROM offer_contact_assignments oca
                        WHERE oca.offer_id=:offer_id
                          AND oca.assignment_role="dispatcher"');
                    $seedStmt->execute([':offer_id'=>(int)$offerId]);
                    $seedAssignments = OfferContactDepartmentService::attach($pdo,(int)$offerId,$seedStmt->fetchAll() ?: []);
                    $expandedAssignments = \App\Services\OfferContactAreaService::applyLeadAssignments($pdo, $seedAssignments, true);
                    $existingAreaLeadIds = [];
                    // Hidden persisted area leads are not missing assignments.
                    $storedLeads=$pdo->prepare('SELECT contact_id FROM offer_contact_assignments WHERE offer_id=:id AND assignment_role="area_lead"');
                    $storedLeads->execute([':id'=>(int)$offerId]);
                    foreach ($storedLeads->fetchAll(PDO::FETCH_COLUMN) as $storedId) { $existingAreaLeadIds[(int)$storedId]=true; }

                    foreach ($rows as $existingRow) {
                        if ((string)($existingRow['assignment_role'] ?? '') === 'area_lead') {
                            $existingAreaLeadIds[(int)($existingRow['id'] ?? 0)] = true;
                        }
                    }
                    $missingAreaLeadIds = [];
                    foreach ($expandedAssignments as $expandedAssignment) {
                        $contactId = (int)($expandedAssignment['contact_id'] ?? 0);
                        if ((string)($expandedAssignment['role'] ?? '') === 'area_lead' && $contactId > 0 && empty($existingAreaLeadIds[$contactId])) {
                            if (($pdfOverrides['area_lead'] ?? null) === 1 || (!array_key_exists('area_lead',$pdfOverrides) && UserNotificationPreferenceService::pdfVisible($pdo,$contactId))) { $missingAreaLeadIds[$contactId] = true; }
                        }
                    }
                    if ($missingAreaLeadIds) {
                        $leadPlaceholders = implode(',', array_fill(0, count($missingAreaLeadIds), '?'));
                        // Newly derived leads have no assignment row yet. Their
                        // query can only sort by joined contact/area/role fields.
                        $leadOrderParts = array_values(array_filter(array_slice($assignmentOrderParts, 1),
                            static fn(string $part): bool => !str_starts_with($part, 'oca.')));
                        $leadSql = 'SELECT wc.*, "area_lead" AS assignment_role, COALESCE(d.name, "Allgemein") AS department_name, COALESCE(d.sort_order, 999) AS department_sort'
                            . $areaSelect . $roleSelect . $functionSelect . ', 1 AS assignment_show_on_pdf
                            FROM wenzel_contacts wc
                            LEFT JOIN wenzel_contact_departments d ON d.id = wc.department_id'
                            . ($hasArea ? ' LEFT JOIN wenzel_contact_areas ca ON ca.id = wc.area_id' : '')
                            . ($hasRole ? ' LEFT JOIN wenzel_contact_roles cr ON cr.id = wc.role_id' : '') . '
                            WHERE wc.is_active=1 AND wc.id IN ('.$leadPlaceholders.')
                            ORDER BY '.implode(', ', $leadOrderParts);
                        $leadStmt = $pdo->prepare($leadSql);
                        $leadStmt->execute(array_keys($missingAreaLeadIds));
                        foreach ($leadStmt->fetchAll() ?: [] as $leadRow) {
                            if (\App\Services\OfferContactRoleService::isValid($pdo, (int)($leadRow['id'] ?? 0), 'area_lead')) {
                                $rows[] = $leadRow;
                            }
                        }
                    }

                    // Ein Bereichsleiter wird genau einmal ausgegeben. Seine Überschrift
                    // enthält gesammelt alle Bereiche, die aus den gewählten Disponenten
                    // resultieren. Eigene weitere Bereichszuständigkeiten des Leiters
                    // bleiben für dieses Angebot bewusst unberücksichtigt.
                    $dispatcherContactIds = [];
                    foreach ($expandedAssignments as $expandedAssignment) {
                        if ((string)($expandedAssignment['role'] ?? '') === 'dispatcher') {
                            $dispatcherContactIds[] = (int)($expandedAssignment['contact_id'] ?? 0);
                        }
                    }
                    $areaLeadContexts = \App\Services\OfferContactAreaService::leadContextsForDispatchers($pdo, $dispatcherContactIds, OfferContactDepartmentService::stored($pdo,(int)$offerId)['dispatcher'] ?? []);
                    $contextualRows = [];
                    $seenAreaLeadIds = [];
                    foreach ($rows as $row) {
                        if ((string)($row['assignment_role'] ?? '') !== 'area_lead') {
                            $contextualRows[] = $row;
                            continue;
                        }
                        $leadContactId = (int)($row['id'] ?? 0);
                        if ($leadContactId <= 0 || isset($seenAreaLeadIds[$leadContactId]) || empty($areaLeadContexts[$leadContactId]['areas'])) { continue; }
                        $seenAreaLeadIds[$leadContactId] = true;
                        $areas = (array)$areaLeadContexts[$leadContactId]['areas'];
                        $areaNames = array_values(array_filter(array_map(static fn(array $area): string => trim((string)($area['name'] ?? '')), $areas)));
                        $row['area_id'] = (int)($areas[0]['id'] ?? 0);
                        $row['area_name'] = implode(', ', $areaNames);
                        $row['area_sort'] = (int)($areas[0]['sort_order'] ?? 999);
                        $contextualRows[] = $row;
                    }
                    $rows = $contextualRows;
                }
            } catch (Throwable $contactAssignmentError) {
                if ($strict) { throw $contactAssignmentError; }
                error_log('Offer contact persons assignment rows failed: '.$contactAssignmentError->getMessage());
            }
        }
        try {
            if (!$rows && !$assignmentRowsLoaded && ($offerId === null || $offerId <= 0)) {
                $rows = $loadRows($hasPdfDefaultFlag);
            }
            if (!$rows && !$assignmentRowsLoaded && ($offerId === null || $offerId <= 0)) {
                $rows = $loadRows(false);
            }
        } catch (Throwable $error) {
            if ($strict) { throw $error; }
            return [];
        }
        if (!$rows) { return []; }
        $rows = array_values(array_filter($rows, static function(array $row) use ($contactOutputRoles): bool {
            $role = (string)($row['assignment_role'] ?? '');
            return !array_key_exists($role, $contactOutputRoles) || !empty($contactOutputRoles[$role]);
        }));
        if (!$rows) { return []; }

        // v516: Ansprechpartner abhängig vom automatisch erkannten Angebotsbereich.
        // Straße/Spot/Fracht, Schiene, Seefracht und Luftfracht sollen nur die passenden
        // Ansprechpartner ausgeben; allgemeine Kontakte bleiben sichtbar.
        if ($offerId !== null && $offerId > 0 && empty($rows[0]['assignment_role'])) {
            $allRowsBeforeProfileFilter = $rows;
            $profiles = \App\Services\OfferStructureService::profilesForOffer($pdo, (int)$offerId);
            $filteredRows = array_values(array_filter($rows, static fn(array $row): bool => \App\Services\OfferStructureService::contactMatchesProfiles($row, $profiles)));
            // v1160: Der PDF-Kontaktbaustein darf nicht komplett verschwinden, wenn die
            // Profilzuordnung eines Altangebots oder eines neuen Fracht-/Logistikprofils
            // noch nicht sauber auf Ansprechpartner gemappt ist. In diesem Fall werden die
            // aktiv fuer PDF gepflegten Ansprechpartner ausgegeben, statt den ganzen
            // Abschnitt still zu unterdruecken.
            $rows = $filteredRows ?: $allRowsBeforeProfileFilter;
        }


        // Kundenbetreuer im PDF immer unter „Vertrieb“ (Nutzerauftrag 12.11.2026).
        return OfferContactSalesArea::apply(OfferContactDepartmentService::contextualRows($pdo,(int)$offerId,$rows), OfferContactSalesArea::lookup($pdo));
    }

    public static function visibleSql(PDO $pdo, string $alias = ''): string {
        $prefix = $alias !== '' ? rtrim($alias, '.').'.' : '';
        $hasShowOnPdf = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'show_on_pdf');
        $hasShowOnOffer = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'show_on_offer');
        if ($hasShowOnPdf && $hasShowOnOffer) { return 'COALESCE('.$prefix.'show_on_pdf, '.$prefix.'show_on_offer, 1)'; }
        if ($hasShowOnPdf) { return 'COALESCE('.$prefix.'show_on_pdf, 1)'; }
        if ($hasShowOnOffer) { return 'COALESCE('.$prefix.'show_on_offer, 1)'; }
        return '1';
    }

    public static function state(PDO $pdo, int $offerId, array $offer, ?int $userId): array {
        \App\Services\OfferContactSchemaService::ensureAssignments($pdo);
        $isPureDailyPriceOffer = $offerId > 0 && \App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo, $offerId);
        $contacts = ['processor'=>[],'sales'=>[],'dispatcher'=>[],'area_lead'=>[],'mailbox'=>[],'warehouse'=>[]];
        $pdf = ['processor'=>1,'sales'=>1,'dispatcher'=>1,'area_lead'=>1,'mailbox'=>1,'warehouse'=>1];
        if ($offerId > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_contact_assignments')) {
            try {
                $cols = ['assignment_role', 'contact_id'];
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'show_on_offer')) { $cols[] = 'show_on_offer'; }
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'show_on_pdf')) { $cols[] = 'show_on_pdf'; }
                $orderParts = [];
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'sort_order')) { $orderParts[] = 'sort_order'; }
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'id')) { $orderParts[] = 'id'; }
                $orderSql = $orderParts ? (' ORDER BY '.implode(', ', $orderParts)) : '';
                $stmt = $pdo->prepare('SELECT '.implode(', ', $cols).' FROM offer_contact_assignments WHERE offer_id=:offer_id AND assignment_role IN ("processor","sales","dispatcher","area_lead","mailbox","warehouse")'.$orderSql);
                $stmt->execute([':offer_id'=>$offerId]);
                foreach ($stmt->fetchAll() as $row) {
                    $role = (string)($row['assignment_role'] ?? '');
                    if (!array_key_exists($role, $contacts)) { continue; }
                    $contactId = (int)($row['contact_id'] ?? 0);
                    if (!\App\Services\OfferContactRoleService::isValid($pdo, $contactId, $role)) { continue; }
                    $contacts[$role][] = $contactId;
                    if (array_key_exists('show_on_pdf', $row)) { $pdf[$role] = (int)$row['show_on_pdf']; }
                    elseif (array_key_exists('show_on_offer', $row)) { $pdf[$role] = (int)$row['show_on_offer']; }
                }
            } catch (Throwable $e) {
                error_log('Offer contact assignment state load failed: '.$e->getMessage());
            }
        }
        if (empty($contacts['processor']) && !$isPureDailyPriceOffer) {
            try {
                $authorContact = $offerId > 0 ? self::ensureAuthorProcessor($offerId, $userId) : null;
                $authorContactId = (int)($authorContact['id'] ?? 0);
                if ($authorContactId > 0 && \App\Services\OfferContactRoleService::isValid($pdo, $authorContactId, 'processor')) {
                    $contacts['processor'][] = $authorContactId;
                }
            } catch (Throwable) {}
        }
        if (empty($contacts['sales']) && $offer) {
            $defaultSalesContact = \App\Services\OfferContactDefaultService::salesContact($pdo, $offer);
            if ($defaultSalesContact && (int)($defaultSalesContact['id'] ?? 0) > 0) {
                $contacts['sales'][] = (int)$defaultSalesContact['id'];
            }
        }
        if ($isPureDailyPriceOffer) {
            $contacts['area_lead'] = [];
            $pdf['area_lead'] = 0;
        }
        return ['contacts'=>$contacts, 'pdf'=>$pdf];
    }

    public static function fromPost(PDO $pdo, array $post, int $offerId = 0): array {
        $postedContacts = is_array($post['wenzel_contacts'] ?? null) ? $post['wenzel_contacts'] : [];
        $postedPdf = is_array($post['wenzel_contacts_pdf'] ?? null) ? $post['wenzel_contacts_pdf'] : [];
        $assignments = [];
        // Bereichsleiter sind keine manuelle Eingabe mehr. Sie werden ausschließlich
        // aus den gewählten Disponenten und deren Bereichsrelationen abgeleitet.
        foreach (['processor','sales','dispatcher','mailbox','warehouse'] as $roleKey) {
            $ids = $postedContacts[$roleKey] ?? [];
            if (!is_array($ids)) { $ids = [$ids]; }
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $v): bool => $v > 0)));
            foreach ($ids as $contactId) {
                if (!\App\Services\OfferContactRoleService::isValid($pdo, $contactId, $roleKey)) { continue; }
                $assignments[] = ['contact_id'=>$contactId, 'role'=>$roleKey, 'show_on_pdf'=>isset($postedPdf[$roleKey]) ? 1 : 0];
            }
        }
        if (!array_filter($assignments, static fn(array $row): bool => $row['role'] === 'processor')
            && ($offerId <= 0 || !\App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo, $offerId))) {
            try {
                $fallbackProcessor = $offerId > 0 ? \App\Services\OfferContactDefaultService::authorContact($offerId) : null;
                if ($fallbackProcessor
                    && (int)($fallbackProcessor['id'] ?? 0) > 0
                    && \App\Services\OfferContactRoleService::isValid($pdo, (int)$fallbackProcessor['id'], 'processor')) {
                    $assignments[] = ['contact_id'=>(int)$fallbackProcessor['id'], 'role'=>'processor', 'show_on_pdf'=>1];
                }
            } catch (Throwable) {}
        }
        $assignments = OfferContactDepartmentService::attach($pdo,$offerId,$assignments,$post);
        if ($offerId > 0) {
            $assignments = \App\Services\OfferContactAreaService::applyLeadAssignments($pdo, $assignments, !\App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo, $offerId));
        }
        $seen = [];
        return array_values(array_filter($assignments, static function(array $row) use (&$seen): bool {
            $key = $row['role'].'|'.$row['contact_id'];
            if (isset($seen[$key])) { return false; }
            $seen[$key] = true;
            return true;
        }));
    }

    public static function initializeDailyPriceProcessor(PDO $pdo, int $offerId, ?int $userId): bool {
        if ($offerId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_contact_assignments') || !\App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo, $offerId)) {
            return false;
        }
        $processorId = \App\Services\OfferContactDefaultService::userProcessorId($pdo, $userId);
        if ($processorId <= 0) { return false; }
        // Further tenants (decision C6): only an internal contact assigned to the workspace tenant.
        if (($tenant = \App\Tenancy\LegacyOfferTenantGate::tenant()) !== null) {
            try { (new \App\Tenancy\TenantOfferAccess($pdo))->contact($tenant, $processorId); }
            catch (\DomainException) { return false; }
        }
        try {
            \App\Services\OfferContactSchemaService::ensureAssignments($pdo);
            $pdfExpr = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'show_on_pdf')
                ? 'show_on_pdf'
                : (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'show_on_offer') ? 'show_on_offer' : '1');
            $stmt = $pdo->prepare('SELECT contact_id, assignment_role AS role, '.$pdfExpr.' AS show_on_pdf
                FROM offer_contact_assignments
                WHERE offer_id=:offer_id
                  AND assignment_role IN ("processor","sales","dispatcher","area_lead","mailbox","warehouse")');
            $stmt->execute([':offer_id'=>$offerId]);
            $assignments = $stmt->fetchAll() ?: [];
            if (array_filter($assignments, static fn(array $row): bool =>
                (string)($row['role'] ?? '') === 'processor'
            )) { return false; }
            $assignments[] = ['contact_id'=>$processorId, 'role'=>'processor', 'show_on_pdf'=>1];
            self::saveAssignments($pdo, $offerId, $assignments);
            return true;
        } catch (Throwable $e) {
            error_log('Daily price initial processor assignment failed: '.$e->getMessage());
            return false;
        }
    }

    public static function saveAssignments(PDO $pdo, int $offerId, array $assignments, bool $canManageSales = false, bool $applyUserDefaults = false): void {
        if ($offerId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_contact_assignments')) { return; }
        \App\Services\OfferContactSchemaService::ensureAssignments($pdo);
        $assignments = OfferContactDepartmentService::attach($pdo,$offerId,$assignments);
        $assignments = \App\Services\OfferContactAreaService::applyLeadAssignments($pdo, $assignments, !\App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo, $offerId));
        $supportedRoles = \App\Services\OfferContactSchemaService::supportedAssignmentRoles($pdo);
        $previousVisibility=[];
        if ($applyUserDefaults) {
            $visibilitySql=self::visibleSql($pdo);
            $previous=$pdo->prepare('SELECT contact_id,assignment_role,'.$visibilitySql.' AS visible FROM offer_contact_assignments WHERE offer_id=:id');
            $previous->execute([':id'=>$offerId]);
            foreach ($previous->fetchAll(PDO::FETCH_ASSOC) as $existing) { $previousVisibility[$existing['assignment_role'].':'.$existing['contact_id']]=(int)$existing['visible']; }
            foreach ($assignments as &$assignment) {
                $key=$assignment['role'].':'.$assignment['contact_id'];
                $assignment['show_on_pdf']=$previousVisibility[$key] ?? (int)UserNotificationPreferenceService::pdfVisible($pdo,(int)$assignment['contact_id']);
            }
            unset($assignment);
        }
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) $pdo->beginTransaction();
        try {
            $rolesSql=$canManageSales?'"processor","sales","dispatcher","area_lead","mailbox","warehouse"':'"processor","dispatcher","area_lead","mailbox","warehouse"';
            $pdo->prepare('DELETE FROM offer_contact_assignments WHERE offer_id=:offer_id AND assignment_role IN ('.$rolesSql.')')->execute([':offer_id'=>$offerId]);
            $columns = ['offer_id','contact_id','assignment_role'];
            $values = [':offer_id',':contact_id',':assignment_role'];
            $hasDepartment = OfferContactDepartmentService::ready($pdo);
            if ($hasDepartment) { $columns[]='department_id'; $values[]=':department_id'; }
            $hasSortOrder = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'sort_order');
            $hasShowOnOffer = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'show_on_offer');
            $hasShowOnPdf = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'show_on_pdf');
            $hasCreatedAt = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'created_at');
            if ($hasSortOrder) { $columns[] = 'sort_order'; $values[] = ':sort_order'; }
            if ($hasShowOnOffer) { $columns[] = 'show_on_offer'; $values[] = ':show_on_offer'; }
            if ($hasShowOnPdf) { $columns[] = 'show_on_pdf'; $values[] = ':show_on_pdf'; }
            if ($hasCreatedAt) { $columns[] = 'created_at'; $values[] = 'NOW()'; }
            $stmt = $pdo->prepare('INSERT INTO offer_contact_assignments ('.implode(',', $columns).') VALUES ('.implode(',', $values).')');
            $sort = 10;
            foreach ($assignments as $row) {
                if (!$canManageSales && ($row['role'] ?? '') === 'sales') { continue; }
                if (empty($supportedRoles[(string)$row['role']])) { continue; }
                $params = [':offer_id'=>$offerId, ':contact_id'=>(int)$row['contact_id'], ':assignment_role'=>(string)$row['role']];
                if ($hasDepartment) { $params[':department_id'] = $row['department_id'] ?? null; }
                if ($hasSortOrder) { $params[':sort_order'] = $sort; }
                if ($hasShowOnOffer) { $params[':show_on_offer'] = (int)$row['show_on_pdf']; }
                if ($hasShowOnPdf) { $params[':show_on_pdf'] = (int)$row['show_on_pdf']; }
                $stmt->execute($params);
                $sort += 10;
            }
            if ($ownsTransaction) $pdo->commit();
        } catch (Throwable $error) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    public static function visibleContactByRole(?int $offerId, string $role, ?PDO $connection = null): ?array {
        if (!$offerId || $offerId <= 0 || !in_array($role, ['processor','sales','contact','signature'], true)) {
            return null;
        }
        try {
            $pdo = $connection ?? Database::pdo();
            $stmt = $pdo->prepare('SELECT wc.*, d.name AS department_name
                FROM offer_contact_assignments oca
                JOIN wenzel_contacts wc ON wc.id=oca.contact_id
                LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id
                WHERE oca.offer_id=:offer_id AND oca.assignment_role=:role AND COALESCE(oca.show_on_pdf, oca.show_on_offer)=1 AND wc.is_active=1
                ORDER BY wc.sort_order, wc.name
                LIMIT 1');
            $stmt->execute([':offer_id'=>$offerId, ':role'=>$role]);
            $row = $stmt->fetch();
            return $row ? OfferContactDepartmentService::contextualRows($pdo,(int)$offerId,[$row],$role)[0] : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function contactsByRole(?int $offerId, string $role, ?PDO $connection = null): array {
        if (!$offerId || $offerId <= 0 || !in_array($role, ['processor','sales','dispatcher','contact','signature'], true)) {
            return [];
        }
        try {
            $stmt = ($connection ?? Database::pdo())->prepare('SELECT wc.*, d.name AS department_name
                FROM offer_contact_assignments oca
                JOIN wenzel_contacts wc ON wc.id=oca.contact_id
                LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id
                WHERE oca.offer_id=:offer_id AND oca.assignment_role=:role AND wc.is_active=1
                ORDER BY wc.sort_order, wc.name, wc.id');
            $stmt->execute([':offer_id'=>$offerId, ':role'=>$role]);
            return OfferContactDepartmentService::contextualRows($connection ?? Database::pdo(),(int)$offerId,$stmt->fetchAll() ?: [],$role);
        } catch (Throwable) {
            return [];
        }
    }

    public static function contactByRole(?int $offerId, string $role, ?PDO $connection = null): ?array {
        if (!$offerId || $offerId <= 0 || !in_array($role, ['processor','sales','dispatcher','contact','signature'], true)) {
            return null;
        }
        try {
            $pdo = $connection ?? Database::pdo();
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_contact_assignments') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) {
                return null;
            }
            $hasShowOnPdf = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'show_on_pdf');
            $hasShowOnOffer = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'show_on_offer');
            if ($hasShowOnPdf && $hasShowOnOffer) {
                $pdfExpr = 'COALESCE(oca.show_on_pdf, oca.show_on_offer, 1)';
            } elseif ($hasShowOnPdf) {
                $pdfExpr = 'COALESCE(oca.show_on_pdf, 1)';
            } elseif ($hasShowOnOffer) {
                $pdfExpr = 'COALESCE(oca.show_on_offer, 1)';
            } else {
                $pdfExpr = '1';
            }
            $stmt = $pdo->prepare('SELECT wc.*, d.name AS department_name, '.$pdfExpr.' AS assignment_show_on_pdf
                FROM offer_contact_assignments oca
                JOIN wenzel_contacts wc ON wc.id=oca.contact_id
                LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id
                WHERE oca.offer_id=:offer_id AND oca.assignment_role=:role AND wc.is_active=1
                ORDER BY wc.sort_order, wc.name
                LIMIT 1');
            $stmt->execute([':offer_id'=>$offerId, ':role'=>$role]);
            $row = $stmt->fetch();
            return $row ? OfferContactDepartmentService::contextualRows($pdo,(int)$offerId,[$row],$role)[0] : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function ensureAuthorProcessor(?int $offerId, ?int $userId): ?array {
        if (!$offerId || $offerId <= 0) {
            return null;
        }

        $assigned = self::contactByRole($offerId, 'processor');
        if ($assigned) {
            return $assigned;
        }

        $authorContact = \App\Services\OfferContactDefaultService::authorContact($offerId);
        $contactId = (int)($authorContact['id'] ?? 0);
        if ($contactId <= 0) {
            return $authorContact;
        }

        try {
            $pdo = Database::pdo();
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_contact_assignments')
                || !\App\Services\OfferContactRoleService::isValid($pdo, $contactId, 'processor')) {
                return $authorContact;
            }

            \App\Services\OfferContactSchemaService::ensureAssignments($pdo);
            $columns = ['offer_id', 'contact_id', 'assignment_role'];
            $values = [':offer_id', ':contact_id', ':assignment_role'];
            $params = [
                ':offer_id' => $offerId,
                ':contact_id' => $contactId,
                ':assignment_role' => 'processor',
            ];
            if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_contact_assignments', 'show_on_offer')) {
                $columns[] = 'show_on_offer';
                $values[] = (string)(int)UserNotificationPreferenceService::pdfVisible($pdo,$contactId);
            }
            if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_contact_assignments', 'sort_order')) {
                $columns[] = 'sort_order';
                $values[] = '10';
            }
            if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_contact_assignments', 'show_on_pdf')) {
                $columns[] = 'show_on_pdf';
                $values[] = (string)(int)UserNotificationPreferenceService::pdfVisible($pdo,$contactId);
            }
            if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_contact_assignments', 'created_at')) {
                $columns[] = 'created_at';
                $values[] = 'NOW()';
            }

            $stmt = $pdo->prepare('INSERT IGNORE INTO offer_contact_assignments ('.implode(',', $columns).') VALUES ('.implode(',', $values).')');
            $stmt->execute($params);
            if ($stmt->rowCount() > 0) {
                Audit::log('offer.processor.auto_assigned', $userId, 'offer', (string)$offerId, [
                    'contact_id' => $contactId,
                    'source' => 'offer_author',
                ]);
            }
            return self::contactByRole($offerId, 'processor') ?: $authorContact;
        } catch (Throwable $e) {
            error_log('Offer author processor assignment failed for offer '.$offerId.': '.$e->getMessage());
            return $authorContact;
        }
    }
}
