<?php
declare(strict_types=1);

namespace App\Tenancy;

use PDO;

/** Reads only the approved card colour; other prepared design values remain inactive. */
final class TenantCardCircleColor
{
    public function __construct(private readonly PDO $pdo, private readonly ?string $authority = null) {}

    public function forWorkspace(int $actor, array $session, string $fallback = '#82BC21'): string
    {
        if ($actor <= 0) return $fallback;
        // Recheck account, role, membership, domain and release through the shared workspace gate.
        // The copied session keeps rendering from changing the user's workspace selection.
        $state = (new TenantWorkspace($this->pdo, $this->authority))->state($actor, $session);
        $scope = (int)($state['current']['id'] ?? 0);
        if ($scope <= 0) return $fallback;
        $statement = $this->pdo->prepare("SELECT scope_id, JSON_UNQUOTE(JSON_EXTRACT(values_json, '$.color_card_circle')) color FROM tenant_design_parameter_profiles WHERE scope_id IN (0, ?) ORDER BY scope_id DESC");
        $statement->execute([$scope]);
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $color = (string)($row['color'] ?? '');
            if (preg_match('/^#[0-9a-f]{6}$/iD', $color)) return strtoupper($color);
        }
        return $fallback;
    }

    public static function rgba(string $color): string
    {
        if (!preg_match('/^#[0-9a-f]{6}$/iD', $color)) $color = '#82BC21';
        return sprintf('rgba(%d,%d,%d,.13)', hexdec(substr($color, 1, 2)), hexdec(substr($color, 3, 2)), hexdec(substr($color, 5, 2)));
    }
}
