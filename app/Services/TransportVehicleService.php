<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use InvalidArgumentException;

final class TransportVehicleService
{
    public function __construct(private readonly PDO $pdo) {}

    public function all(bool $activeOnly = false): array
    {
        return array_map(self::plainTextFields(...), $this->pdo->query('SELECT * FROM transport_vehicles'.($activeOnly ? ' WHERE is_active=1' : '').' ORDER BY is_active DESC,name,id')->fetchAll(PDO::FETCH_ASSOC));
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM transport_vehicles WHERE id=:id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? self::plainTextFields($row) : null;
    }

    private static function plainTextFields(array $row): array
    {
        foreach (['notes', 'load_limits'] as $field) {
            if (isset($row[$field]) && is_string($row[$field])) {
                $row[$field] = \editorjs_plain_text($row[$field]);
            }
        }
        return $row;
    }

    public function save(array $raw): int
    {
        $raw = self::plainTextFields($raw);
        $id = (int)TrailerInputService::number($raw['id'] ?? 0, 'Fahrzeug-ID', 0, 2147483647, true);
        if ($id > 0 && !$this->find($id)) { throw new InvalidArgumentException('Fahrzeug nicht gefunden.'); }
        $type = TrailerInputService::text($raw['vehicle_type'] ?? '', 'Fahrzeugart', 20);
        if (!in_array($type, ['trailer', 'anhanger'], true)) { throw new InvalidArgumentException('Bitte Trailer oder Anhänger auswählen.'); }
        $data = TrailerInputService::vehicle($raw) + [
            'name' => TrailerInputService::text($raw['name'] ?? '', 'Bezeichnung', 150),
            'vehicle_type' => $type,
            'notes' => TrailerInputService::text($raw['notes'] ?? '', 'Hinweise', 2000, false),
            'is_active' => ($raw['is_active'] ?? '') === '1' ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($id > 0) {
            $data['id'] = $id;
            $this->pdo->prepare('UPDATE transport_vehicles SET body_code=:body_code,body_certificate=:body_certificate,load_plan_ref=:load_plan_ref,load_limits=:load_limits,name=:name,vehicle_type=:vehicle_type,length_cm=:length_cm,width_cm=:width_cm,height_cm=:height_cm,payload_kg=:payload_kg,rear_height_cm=:rear_height_cm,rear_width_cm=:rear_width_cm,side_height_cm=:side_height_cm,side_width_cm=:side_width_cm,notes=:notes,is_active=:is_active,updated_at=:updated_at WHERE id=:id')->execute($data);
        } else {
            $data['created_at'] = $data['updated_at'];
            $this->pdo->prepare('INSERT INTO transport_vehicles (body_code,body_certificate,load_plan_ref,load_limits,name,vehicle_type,length_cm,width_cm,height_cm,payload_kg,rear_height_cm,rear_width_cm,side_height_cm,side_width_cm,notes,is_active,created_at,updated_at) VALUES (:body_code,:body_certificate,:load_plan_ref,:load_limits,:name,:vehicle_type,:length_cm,:width_cm,:height_cm,:payload_kg,:rear_height_cm,:rear_width_cm,:side_height_cm,:side_width_cm,:notes,:is_active,:created_at,:updated_at)')->execute($data);
            $id = (int)$this->pdo->lastInsertId();
        }
        return $id;
    }

    public function loadEquipment(): array
    {
        return $this->pdo->query('SELECT id,name,length_cm,width_cm FROM freight_pallet_types WHERE is_active=1 AND length_cm>0 AND width_cm>0 ORDER BY sort_order,name,id')->fetchAll(PDO::FETCH_ASSOC);
    }
}
