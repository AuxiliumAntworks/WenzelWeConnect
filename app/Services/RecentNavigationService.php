<?php
declare(strict_types=1);
namespace App\Services;

/** Session-local references only; resolve names and access again on every read. */
final class RecentNavigationService
{
    public function __construct(private \Closure $resolve) {}

    public function remember(array &$session, int $actor, ?int $tenant, string $type, int $id): void
    {
        if (!in_array($type, ['customer', 'contact'], true) || $id <= 0 || $actor <= 0) {
            throw new \InvalidArgumentException('Ungültiger Navigationseintrag.');
        }
        if (!(($this->resolve)($type, $id))) return;
        $key = $actor.':'.($tenant ?? 0);
        $scopes = $session['navigation_recent'] ?? [];
        $scope = $scopes[$key] ?? [];
        $ids = array_values(array_filter($scope[$type] ?? [], static fn($value) => $value !== $id));
        array_unshift($ids, $id);
        $scope[$type] = array_slice($ids, 0, 3);
        unset($scopes[$key]);
        $scopes[$key] = $scope;
        $session['navigation_recent'] = array_slice($scopes, -12, null, true);
    }

    public function items(array &$session, int $actor, ?int $tenant): array
    {
        $key = $actor.':'.($tenant ?? 0);
        $result = ['customer'=>[], 'contact'=>[]];
        foreach (array_keys($result) as $type) {
            $valid = [];
            foreach (array_slice($session['navigation_recent'][$key][$type] ?? [], 0, 3) as $id) {
                $rows = ($this->resolve)($type, (int)$id);
                if (!$rows) continue;
                $result[$type][] = $rows[0];
                $valid[] = (int)$id;
            }
            if (isset($session['navigation_recent'][$key])) $session['navigation_recent'][$key][$type] = $valid;
        }
        return $result;
    }
}
