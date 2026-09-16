<?php
namespace App\Services;
use PDO;
use Throwable;
use App\Core\Env;
use App\Core\Database;
use App\Admin\Layout;

final class OfferContactLabelService
{
    public static function displayName(array $row): string {
    return trim((string)($row['name'] ?? '')) ?: trim((string)($row['title'] ?? '').' '.(string)($row['first_name'] ?? '').' '.(string)($row['last_name'] ?? ''));
}

    public static function labels(PDO $pdo, array $ids): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) { return []; }
    try {
        $ph=[]; $params=[];
        foreach ($ids as $i=>$id) { $key=':contact_label_'.$i; $ph[]=$key; $params[$key]=$id; }
        $stmt=$pdo->prepare('SELECT id, name, email FROM wenzel_contacts WHERE id IN ('.implode(',', $ph).') ORDER BY name');
        $stmt->execute($params);
        $labels=[];
        foreach (($stmt->fetchAll() ?: []) as $row) {
            $label=trim((string)($row['name'] ?? ''));
            $email=trim((string)($row['email'] ?? ''));
            $labels[] = $label !== '' ? ($email !== '' ? $label.' · '.$email : $label) : ($email !== '' ? $email : ('Kontakt #'.(int)$row['id']));
        }
        return $labels;
    } catch (Throwable $e) { return []; }
}

}
