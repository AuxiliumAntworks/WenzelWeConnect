<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/** The department is part of an offer assignment, independent of the contact's home department. */
final class OfferContactDepartmentService
{
    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::hasColumn($pdo,'offer_contact_assignments','department_id');
    }

    public static function stored(PDO $pdo, int $offerId): array
    {
        if ($offerId <= 0 || !self::ready($pdo)) return [];
        $stmt = $pdo->prepare('SELECT contact_id,assignment_role,department_id FROM offer_contact_assignments WHERE offer_id=? AND department_id IS NOT NULL');
        $stmt->execute([$offerId]);
        $result = [];
        foreach ($stmt->fetchAll() as $row) $result[$row['assignment_role']][(int)$row['contact_id']] = (int)$row['department_id'];
        return $result;
    }

    public static function dispatcherMap(array $assignments): array
    {
        $map = [];
        foreach ($assignments as $row) if (($row['role'] ?? '') === 'dispatcher' && isset($row['department_id'])) $map[(int)$row['contact_id']] = (int)$row['department_id'];
        return $map;
    }

    public static function attach(PDO $pdo, int $offerId, array $assignments, ?array $post = null): array
    {
        $raw = $post['wenzel_contact_departments'] ?? [];
        if (!is_array($raw)) throw new DomainException('Ungültige Angebotsabteilungen.');
        if (!self::ready($pdo)) {
            if ($raw) throw new DomainException('Für Angebotsabteilungen ist Migration 352 erforderlich.');
            return $assignments;
        }
        $stored = self::stored($pdo,$offerId);
        foreach ($assignments as &$row) {
            $role = $row['role']; $id = (int)$row['contact_id'];
            if (!isset(ContactDepartmentService::ROLES[$role])) continue;
            if (isset($raw[$role]) && !is_array($raw[$role])) throw new DomainException('Ungültige Angebotsabteilungen.');
            $explicit = isset($raw[$role]) && array_key_exists($id,$raw[$role]);
            $value = $explicit ? $raw[$role][$id] : ($row['department_id'] ?? $stored[$role][$id] ?? null);
            if ($value !== null && ((!is_string($value) && !is_int($value)) || !ctype_digit((string)$value))) throw new DomainException('Bitte die Abteilung für den Ansprechpartner auswählen.');
            $options = ContactDepartmentService::options($pdo,$id,$role);
            $allowed = array_map('intval',array_column($options,'id'));
            if ($value === null) {
                $stmt = $pdo->prepare('SELECT department_id FROM wenzel_contacts WHERE id=?'); $stmt->execute([$id]);
                $primary = (int)$stmt->fetchColumn();
                $value = in_array($primary,$allowed,true) ? $primary : ($allowed[0] ?? 0);
            }
            $departmentId = (int)$value;
            // Keep an existing assignment even if its master-data responsibility was removed.
            // New or changed selections must be in the person's current allowed departments.
            if (!in_array($departmentId,$allowed,true) && ($stored[$role][$id] ?? null) !== $departmentId && ($departmentId !== 0 || $allowed)) throw new DomainException('Diese Abteilung ist dem Ansprechpartner für diese Rolle nicht zugeordnet.');
            $row['department_id'] = $departmentId;
        }
        unset($row);
        return $assignments;
    }

    public static function departmentSql(array $map, string $alias): string
    {
        $sql = $alias.'.department_id';
        if (!$map) return $sql;
        $cases = '';
        foreach ($map as $id => $department) $cases .= ' WHEN '.(int)$id.' THEN '.(int)$department;
        return '(CASE '.$alias.'.id'.$cases.' ELSE '.$sql.' END)';
    }

    public static function metadata(PDO $pdo, int $departmentId): ?array
    {
        $missing = ['department_id'=>$departmentId,'department_name'=>$departmentId>0 ? 'Abteilung #'.$departmentId.' (nicht mehr verfügbar)' : '', 'department_sort'=>999,'area_id'=>0,'area_name'=>'','area_sort'=>999];
        if ($departmentId <= 0 || !DatabaseSchema::cachedTableExists($pdo,'wenzel_contact_departments')) return $missing;
        $hierarchy = DatabaseSchema::cachedTableExists($pdo,'wenzel_department_area_assignment');
        $stmt = $pdo->prepare('SELECT d.id AS department_id,d.name AS department_name,d.sort_order AS department_sort'
            .($hierarchy ? ',a.id AS area_id,a.name AS area_name,a.sort_order AS area_sort' : ',NULL AS area_id,NULL AS area_name,999 AS area_sort')
            .' FROM wenzel_contact_departments d'.($hierarchy ? ' LEFT JOIN wenzel_department_area_assignment m ON m.department_id=d.id LEFT JOIN wenzel_contact_areas a ON a.id=m.area_id' : '').' WHERE d.id=?');
        $stmt->execute([$departmentId]);
        return $stmt->fetch() ?: $missing;
    }

    /** Abteilung mit zugeordnetem Bereich; null, wenn die Abteilung nicht mehr existiert. */
    private static function existingMetadata(PDO $pdo, int $departmentId): ?array
    {
        if ($departmentId <= 0 || !DatabaseSchema::cachedTableExists($pdo,'wenzel_contact_departments')) return null;
        $exists = $pdo->prepare('SELECT 1 FROM wenzel_contact_departments WHERE id=?');
        $exists->execute([$departmentId]);
        if (!$exists->fetchColumn()) return null;
        $meta = self::metadata($pdo, $departmentId);
        return ['department_id'=>$departmentId,'department_name'=>(string)$meta['department_name'],'department_sort'=>(int)($meta['department_sort'] ?? 999),
            'area_id'=>(int)($meta['area_id'] ?? 0),'area_name'=>(string)($meta['area_name'] ?? ''),'area_sort'=>(int)($meta['area_sort'] ?? 999)];
    }

    public static function contextualRows(PDO $pdo, int $offerId, array $rows, ?string $role = null): array
    {
        $stored = self::stored($pdo,$offerId);
        $warehouseDepartments = [];
        foreach ($rows as &$row) {
            $assignmentRole = $role ?? $row['assignment_role'] ?? '';
            // Lagerverwaltung (Nutzerentscheidung 10.11.2026): Gruppierung nach der Hauptabteilung und
            // deren Bereich wie im Ansprechpartner-Editor („Wird über die Abteilung festgelegt“),
            // nicht nach einem veralteten eigenen Bereich des Kontakts.
            if ($assignmentRole === 'warehouse') {
                $departmentId = (int)($row['department_id'] ?? 0);
                if ($departmentId <= 0) continue;
                if (!array_key_exists($departmentId, $warehouseDepartments)) $warehouseDepartments[$departmentId] = self::existingMetadata($pdo, $departmentId);
                if ($warehouseDepartments[$departmentId]) $row = array_replace($row, $warehouseDepartments[$departmentId]);
                continue;
            }
            $departmentId = $stored[$assignmentRole][(int)$row['id']] ?? null;
            if ($departmentId === null || !isset(ContactDepartmentService::ROLES[$assignmentRole])) continue;
            $meta = self::metadata($pdo,$departmentId);
            if ($meta) $row = array_replace($row,$meta);
        }
        unset($row);
        return $rows;
    }

    public static function form(PDO $pdo, int $offerId, array $roles, bool $derive = true): array
    {
        if (!self::ready($pdo)) return ['options'=>[], 'selected'=>[], 'derivations'=>[]];
        $selected = self::stored($pdo,$offerId); $options = []; $derivations = [];
        foreach (ContactDepartmentService::ROLES as $role => $label) foreach ($roles[$role]['contacts'] ?? [] as $contact) {
            $id = (int)$contact['id'];
            $choices = ContactDepartmentService::options($pdo,$id,$role);
            $storedId = $selected[$role][$id] ?? null;
            if ($storedId !== null && !in_array($storedId,array_map('intval',array_column($choices,'id')),true)) {
                $meta = self::metadata($pdo,$storedId);
                if ($meta) $choices[] = ['id'=>$storedId,'name'=>($meta['department_name'] ?: 'Keine Abteilung').' (bestehende Zuordnung)'];
            }
            $options[$role][$id] = $choices;
            if ($role !== 'dispatcher' || !$derive) continue;
            foreach ($choices as $department) {
                $departmentId = (int)$department['id']; $map = [$id=>$departmentId];
                $leads = [];
                foreach (OfferContactAreaService::leadContextsForDispatchers($pdo,[$id],$map) as $lead) {
                    $areas = array_column($lead['areas'],'name');
                    $leads[] = $lead['name'].($areas ? ' · '.implode(', ',$areas) : '');
                }
                $mails = []; $mailChoices = [];
                foreach (OfferContactAreaService::orderMailContextsForDispatchers($pdo,[$id],false,$map) as $mail) {
                    $label = $mail['department_name'].' · '.$mail['email'];
                    $mails[] = $label; $mailChoices[] = ['email'=>$mail['email'], 'label'=>$label];
                }
                $derivations[$id][$departmentId] = ['area_leads'=>$leads,'order_mails'=>$mails,'order_mail_choices'=>$mailChoices];
            }
        }
        return ['options'=>$options,'selected'=>$selected,'derivations'=>$derivations];
    }
}
