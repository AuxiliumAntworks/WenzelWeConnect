<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;

/**
 * Benannte Vorlagen des Frachttabellen-Generators je Mandant (Nutzerauftrag 25.11.2026, Migration 543).
 * Alle Abfragen sind auf den übergebenen Mandanten begrenzt; Speichern unter vorhandenem Namen aktualisiert.
 */
final class FreightTableTemplateStore
{
    public const TABLE = 'freight_table_templates';
    public const MAX_NAME = 120;
    public const MAX_NOTE_BYTES = 65535;

    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::tableExists($pdo, self::TABLE);
    }

    /** @return list<array{id:int,name:string}> */
    public static function all(PDO $pdo, int $tenant): array
    {
        if (!self::ready($pdo)) { return []; }
        $statement = $pdo->prepare('SELECT id,name FROM freight_table_templates WHERE tenant_id=? ORDER BY name,id LIMIT 500');
        $statement->execute([$tenant]);
        return array_map(static fn(array $row): array => ['id' => (int)$row['id'], 'name' => (string)$row['name']], $statement->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** @return array{id:int,name:string,settings:array<string,mixed>,note:string}|null */
    public static function find(PDO $pdo, int $tenant, int $id): ?array
    {
        if ($id < 1 || !self::ready($pdo)) { return null; }
        $statement = $pdo->prepare('SELECT id,name,settings_json,note_json FROM freight_table_templates WHERE id=? AND tenant_id=? LIMIT 1');
        $statement->execute([$id, $tenant]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) { return null; }
        $settings = json_decode((string)$row['settings_json'], true);
        return ['id' => (int)$row['id'], 'name' => (string)$row['name'], 'settings' => is_array($settings) ? $settings : [], 'note' => (string)$row['note_json']];
    }

    public static function cleanName(string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1f\x7f<>]/u', '', $name) ?? '') ?? '');
    }

    /** Speichert unter dem Namen (neu oder aktualisiert) und liefert die ID. @param array<string,mixed> $settings */
    public static function save(PDO $pdo, int $tenant, int $actor, string $name, array $settings, string $note): int
    {
        if (!self::ready($pdo)) { throw new RuntimeException('migration'); }
        $name = self::cleanName($name);
        if ($name === '' || mb_strlen($name) > self::MAX_NAME) { throw new RuntimeException('name'); }
        if (strlen($note) > self::MAX_NOTE_BYTES) { throw new RuntimeException('note'); }
        $now = date('Y-m-d H:i:s');
        $json = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $pdo->prepare('INSERT INTO freight_table_templates (tenant_id,name,settings_json,note_json,created_by,created_at,updated_by,updated_at)
            VALUES (?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE settings_json=VALUES(settings_json),note_json=VALUES(note_json),updated_by=VALUES(updated_by),updated_at=VALUES(updated_at)')
            ->execute([$tenant, $name, $json, $note, $actor ?: null, $now, $actor ?: null, $now]);
        $statement = $pdo->prepare('SELECT id FROM freight_table_templates WHERE tenant_id=? AND name=? LIMIT 1');
        $statement->execute([$tenant, $name]);
        $id = (int)$statement->fetchColumn();
        if ($id < 1) { throw new RuntimeException('save'); }
        return $id;
    }

    public static function delete(PDO $pdo, int $tenant, int $id): bool
    {
        if ($id < 1 || !self::ready($pdo)) { return false; }
        $statement = $pdo->prepare('DELETE FROM freight_table_templates WHERE id=? AND tenant_id=?');
        $statement->execute([$id, $tenant]);
        return $statement->rowCount() > 0;
    }
}
