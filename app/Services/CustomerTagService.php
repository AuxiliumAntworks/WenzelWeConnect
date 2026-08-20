<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class CustomerTagService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function all(bool $activeOnly = false): array
    {
        $sql = 'SELECT t.*, (SELECT COUNT(*) FROM customer_tag_assignments a WHERE a.tag_id=t.id) assignment_count FROM customer_tags t';
        if ($activeOnly) {
            $sql .= ' WHERE t.is_active=1';
        }
        $statement = $this->pdo->query($sql.' ORDER BY t.is_active DESC,t.sort_order,t.name');
        $rows = $statement ? ($statement->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        foreach ($rows as &$row) {
            $row['description'] = self::plainDescription((string)($row['description'] ?? ''));
        }
        unset($row);
        return $rows;
    }

    public function get(int $id, bool $activeOnly = false): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM customer_tags WHERE id=:id'.($activeOnly ? ' AND is_active=1' : '').' LIMIT 1');
        $statement->execute([':id' => $id]);
        $tag = $statement->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($tag) {
            $tag['description'] = self::plainDescription((string)($tag['description'] ?? ''));
        }
        return $tag;
    }

    public function save(array $input, int $userId): int
    {
        $id = max(0, (int)($input['id'] ?? 0));
        $name = trim((string)($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120) {
            throw new RuntimeException('Der Tag-Name ist erforderlich und darf höchstens 120 Zeichen enthalten.');
        }
        $color = strtoupper(trim((string)($input['color'] ?? '#82BC21')));
        if (!preg_match('/^#[0-9A-F]{6}$/', $color)) {
            throw new RuntimeException('Die Tag-Farbe ist ungültig.');
        }
        $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', $name) ?? $name);
        $description = self::plainDescription((string)($input['description'] ?? ''));
        $params = [':name' => $name, ':normalized' => $normalized, ':description' => $description !== '' ? $description : null, ':color' => $color, ':active' => !empty($input['is_active']) ? 1 : 0, ':sort' => (int)($input['sort_order'] ?? 100), ':user' => $userId];
        try {
            if ($id > 0) {
                $params[':id'] = $id;
                $statement = $this->pdo->prepare('UPDATE customer_tags SET name=:name,normalized_name=:normalized,description=:description,color=:color,is_active=:active,sort_order=:sort,updated_by=:user,updated_at=NOW() WHERE id=:id');
                $statement->execute($params);
                return $id;
            }
            $insertParams = $params;
            unset($insertParams[':user']);
            $insertParams[':created_by'] = $userId;
            $insertParams[':updated_by'] = $userId;
            $statement = $this->pdo->prepare('INSERT INTO customer_tags (name,normalized_name,description,color,is_active,sort_order,created_by,updated_by,created_at,updated_at) VALUES (:name,:normalized,:description,:color,:active,:sort,:created_by,:updated_by,NOW(),NOW())');
            $statement->execute($insertParams);
            return (int)$this->pdo->lastInsertId();
        } catch (\PDOException $exception) {
            if ((string)$exception->getCode() === '23000') {
                throw new RuntimeException('Ein Tag mit diesem Namen ist bereits vorhanden.');
            }
            throw $exception;
        }
    }

    public function assign(int $customerId, int $tagId, int $importId, int $userId): bool
    {
        $statement = $this->pdo->prepare("INSERT IGNORE INTO customer_tag_assignments (customer_id,tag_id,source,import_id,assigned_by,assigned_at) VALUES (:customer,:tag,'excel_reconciliation',:import,:user,NOW())");
        $statement->execute([':customer' => $customerId, ':tag' => $tagId, ':import' => $importId, ':user' => $userId]);
        return $statement->rowCount() > 0;
    }

    public static function plainDescription(string $value): string
    {
        $value = trim($value);
        if ($value === '' || !str_starts_with($value, '{')) {
            return $value;
        }
        $document = json_decode($value, true);
        if (!is_array($document) || !isset($document['blocks']) || !is_array($document['blocks'])) {
            return $value;
        }
        $lines = [];
        foreach ($document['blocks'] as $block) {
            if (!is_array($block)) {
                continue;
            }
            $data = is_array($block['data'] ?? null) ? $block['data'] : [];
            if (isset($data['text']) && is_string($data['text'])) {
                $text = trim(html_entity_decode(strip_tags($data['text']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($text !== '') {
                    $lines[] = $text;
                }
            }
            if (isset($data['items']) && is_array($data['items'])) {
                foreach ($data['items'] as $item) {
                    $text = is_array($item) ? (string)($item['content'] ?? '') : (string)$item;
                    $text = trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if ($text !== '') {
                        $lines[] = $text;
                    }
                }
            }
        }
        return implode("\n", $lines);
    }
}
