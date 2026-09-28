<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/** Additional departments never grant a role; existing role eligibility remains authoritative. */
final class ContactDepartmentService
{
    public const ROLES = ['dispatcher'=>'Disposition', 'processor'=>'Innendienst'];

    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::tableExists($pdo, 'wenzel_contact_department_roles');
    }

    public static function additional(PDO $pdo, int $contactId): array
    {
        $result = array_fill_keys(array_keys(self::ROLES), []);
        if ($contactId <= 0 || !self::ready($pdo)) return $result;
        $stmt = $pdo->prepare('SELECT role_code,department_id FROM wenzel_contact_department_roles WHERE contact_id=? ORDER BY department_id');
        $stmt->execute([$contactId]);
        foreach ($stmt->fetchAll() as $row) if (isset($result[$row['role_code']])) $result[$row['role_code']][] = (int)$row['department_id'];
        return $result;
    }

    public static function validate(PDO $pdo, array $post): ?array
    {
        if (!isset($post['contact_departments_present'])) return null;
        if (!self::ready($pdo)) throw new DomainException('Für zusätzliche Abteilungen ist Migration 352 erforderlich.');
        $raw = $post['contact_departments'] ?? [];
        if (!is_array($raw) || array_diff(array_keys($raw), array_keys(self::ROLES))) throw new DomainException('Ungültige Abteilungszuordnung.');
        $active = array_map('intval', $pdo->query('SELECT id FROM wenzel_contact_departments WHERE is_active=1')->fetchAll(PDO::FETCH_COLUMN));
        $result = [];
        foreach (self::ROLES as $role => $label) {
            $values = $raw[$role] ?? [];
            if (!is_array($values)) throw new DomainException('Ungültige Abteilungszuordnung.');
            $result[$role] = [];
            foreach ($values as $value) {
                if ((!is_string($value) && !is_int($value)) || !ctype_digit((string)$value) || !in_array((int)$value, $active, true)) throw new DomainException('Bitte nur aktive Abteilungen auswählen.');
                $result[$role][(int)$value] = (int)$value;
            }
            $result[$role] = array_values($result[$role]);
        }
        return $result;
    }

    /** Called in the contact-save transaction, after the contact ID is known. */
    public static function save(PDO $pdo, int $contactId, ?array $departments): void
    {
        if ($departments === null) return;
        $pdo->prepare('DELETE FROM wenzel_contact_department_roles WHERE contact_id=?')->execute([$contactId]);
        $insert = $pdo->prepare('INSERT INTO wenzel_contact_department_roles(contact_id,department_id,role_code) VALUES(?,?,?)');
        foreach ($departments as $role => $ids) foreach ($ids as $id) $insert->execute([$contactId,$id,$role]);
    }

    public static function options(PDO $pdo, int $contactId, string $role): array
    {
        if (!isset(self::ROLES[$role]) || !DatabaseSchema::tableExists($pdo,'wenzel_contact_departments')) return [];
        $stmt = $pdo->prepare('SELECT department_id FROM wenzel_contacts WHERE id=?');
        $stmt->execute([$contactId]);
        $ids = self::additional($pdo,$contactId)[$role];
        $ids[] = (int)$stmt->fetchColumn();
        $ids = array_values(array_unique(array_filter($ids)));
        if (!$ids) return [];
        $stmt = $pdo->prepare('SELECT id,name,sort_order FROM wenzel_contact_departments WHERE is_active=1 AND id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY sort_order,name');
        $stmt->execute($ids);
        return $stmt->fetchAll();
    }
}
