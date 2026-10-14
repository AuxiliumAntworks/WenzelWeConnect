<?php
declare(strict_types=1);
namespace App\Services;
use PDO;

/** Person predicates shared by offer result and count queries. */
final class OfferListPersonFilterService
{
    public const ROLES = ['dispatcher'=>'Disponent', 'sales'=>'Kundenbetreuer', 'processor'=>'Innendienst'];

    public static function input(array $query): array
    {
        $filters = [];
        foreach (self::ROLES as $role => $label) {
            $value = $query[$role.'_id'] ?? '';
            $value = is_scalar($value) ? trim((string)$value) : '';
            $filters[$role] = $value === '' ? '' : (preg_match('/^(contact|user):[1-9][0-9]*$/D', $value) ? $value : 'invalid');
        }
        return $filters;
    }

    /** Role-specific choices from the accessible list scope, before search and pagination. */
    public static function options(PDO $pdo, array $scopeWhere = [], array $scopeParams = []): array
    {
        $options = array_fill_keys(array_keys(self::ROLES), []);
        $where = $scopeWhere ? ' AND ('.implode(' AND ', $scopeWhere).')' : '';
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_contact_assignments') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) {
            $stmt = $pdo->prepare('SELECT DISTINCT pc.id,pc.name,'.PersonNameQueryService::columns($pdo, 'wenzel_contacts', 'pc').',pf.assignment_role FROM wenzel_contacts pc JOIN offer_contact_assignments pf ON pf.contact_id=pc.id JOIN offers o ON o.id=pf.offer_id WHERE pf.assignment_role IN (\'processor\',\'sales\',\'dispatcher\')'.$where);
            $stmt->execute($scopeParams);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $options[$row['assignment_role']]['contact:'.$row['id']] = PersonNameService::listLabel($row) ?: 'Kontakt #'.$row['id'];
            }
        }
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'users') && \App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'spot_dispatcher_user_id')) {
            $stmt = $pdo->prepare('SELECT DISTINCT pu.id,pu.name,pu.email,'.PersonNameQueryService::columns($pdo, 'users', 'pu').' FROM users pu JOIN offers o ON o.spot_dispatcher_user_id=pu.id WHERE 1=1'.$where);
            $stmt->execute($scopeParams);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $options['dispatcher']['user:'.$row['id']] = (PersonNameService::listLabel($row) ?: 'Benutzer #'.$row['id']).' (Tagespreis)';
            }
        }
        foreach ($options as &$choices) { uasort($choices, [PersonNameService::class, 'compareLabels']); }
        unset($choices);
        return $options;
    }

    /** @return array{where:array,params:array,search:string} SQL uses the offer alias o. */
    public static function predicates(PDO $pdo, array $filters, string $search = ''): array
    {
        $hasAssignments = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_contact_assignments') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts');
        $hasSpot = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'users') && \App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'spot_dispatcher_user_id');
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
            if ($value === '') { continue; }
            $key = ':person_'.$role.'_id';
            if ($hasAssignments && preg_match('/^contact:([1-9][0-9]*)$/D', $value, $match)) {
                $where[] = "EXISTS (SELECT 1 FROM offer_contact_assignments pf JOIN wenzel_contacts pc ON pc.id=pf.contact_id WHERE pf.offer_id=o.id AND pf.assignment_role='$role' AND pc.id=$key)";
                $params[$key] = $match[1];
            } elseif ($hasSpot && $role === 'dispatcher' && preg_match('/^user:([1-9][0-9]*)$/D', $value, $match)) {
                $where[] = "EXISTS (SELECT 1 FROM users pu WHERE pu.id=o.spot_dispatcher_user_id AND pu.id=$key)";
                $params[$key] = $match[1];
            } else { $where[] = '1=0'; }
        }
        $searchSql = $search !== '' ? $expression(array_keys(self::ROLES), $search, 'person_search') : '';
        return ['where'=>$where, 'params'=>$params, 'search'=>$searchSql];
    }
}
