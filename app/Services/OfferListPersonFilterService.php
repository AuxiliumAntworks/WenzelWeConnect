<?php
declare(strict_types=1);
namespace App\Services;
use PDO;

/** Person predicates shared by offer result and count queries. */
final class OfferListPersonFilterService
{
    public const ROLES = ['dispatcher'=>'Disponent', 'sales'=>'Außendienst', 'processor'=>'Innendienst'];

    public static function input(array $query): array
    {
        $filters = [];
        foreach (self::ROLES as $role => $label) {
            $value = $query[$role.'_q'] ?? '';
            $filters[$role] = is_scalar($value) ? trim((string)$value) : '';
        }
        return $filters;
    }

    /** @return array{where:array,params:array,search:string} SQL uses the offer alias o. */
    public static function predicates(PDO $pdo, array $filters, string $search = ''): array
    {
        $hasAssignments = \db_table_exists($pdo, 'offer_contact_assignments') && \db_table_exists($pdo, 'wenzel_contacts');
        $hasSpot = \db_table_exists($pdo, 'users') && \db_column_exists('offers', 'spot_dispatcher_user_id');
        $params = [];
        $expression = static function(array $roles, string $value, string $key) use ($hasAssignments, $hasSpot, &$params): string {
            $parts = [];
            // All roles originate from the fixed whitelist above, never request text.
            $rolesSql = "'".implode("','", $roles)."'";
            if ($hasAssignments) {
                $parts[] = "EXISTS (SELECT 1 FROM offer_contact_assignments pf JOIN wenzel_contacts pc ON pc.id=pf.contact_id WHERE pf.offer_id=o.id AND pf.assignment_role IN ($rolesSql) AND LOWER(pc.name) LIKE :{$key}_contact)";
                $params[':'.$key.'_contact'] = '%'.mb_strtolower($value, 'UTF-8').'%';
            }
            if ($hasSpot && in_array('dispatcher', $roles, true)) {
                $parts[] = "EXISTS (SELECT 1 FROM users pu WHERE pu.id=o.spot_dispatcher_user_id AND LOWER(COALESCE(NULLIF(pu.name,''),pu.email)) LIKE :{$key}_spot)";
                $params[':'.$key.'_spot'] = '%'.mb_strtolower($value, 'UTF-8').'%';
            }
            return $parts ? '('.implode(' OR ', $parts).')' : '1=0';
        };
        $where = [];
        foreach (self::ROLES as $role => $label) {
            $value = $filters[$role] ?? '';
            if ($value !== '') { $where[] = $expression([$role], $value, 'person_'.$role); }
        }
        $searchSql = $search !== '' ? $expression(array_keys(self::ROLES), $search, 'person_search') : '';
        return ['where'=>$where, 'params'=>$params, 'search'=>$searchSql];
    }
}
