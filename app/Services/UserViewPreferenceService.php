<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use PDO;

/** Personal display defaults; no tenant data or access grants are stored here. */
final class UserViewPreferenceService
{
    public const STANDARD = 'view.list_length';
    public const CUSTOMERS = 'view.customer_list_length';
    public const OFFER_TEMPLATE = 'view.offer_pdf_template';
    public const OFFER_TEMPLATE_OPTIONS = [''=>'Keine Vorauswahl','annual'=>'Jahresofferte','daily'=>'Tagespreisofferte'];
    private static array $requestValues = [];

    public static function definitions(): array
    {
        return [
            self::STANDARD => ['name'=>'list_length', 'label'=>'Standard-Listenlänge', 'options'=>[25,50,100]],
            self::CUSTOMERS => ['name'=>'customer_list_length', 'label'=>'Listenlänge der Kundenliste', 'options'=>[100,250,500]],
        ];
    }

    public static function values(PDO $pdo, int $userId): array
    {
        $values = array_fill_keys(array_keys(self::definitions()), 0) + [self::OFFER_TEMPLATE=>''];
        $stmt = $pdo->prepare('SELECT p.preference_key,p.preference_value FROM user_preferences p JOIN users u ON u.id=p.user_id AND u.status=\'active\' WHERE p.user_id=? AND p.preference_key IN (?,?,?)');
        $stmt->execute([$userId,self::STANDARD,self::CUSTOMERS,self::OFFER_TEMPLATE]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $key = (string)$row['preference_key'];
            if ($key === self::OFFER_TEMPLATE && array_key_exists((string)$row['preference_value'],self::OFFER_TEMPLATE_OPTIONS)) {
                $values[$key] = (string)$row['preference_value'];
            }
            if (isset(self::definitions()[$key]) && in_array((string)$row['preference_value'], array_map('strval',self::definitions()[$key]['options']), true)) {
                $values[$key] = (int)$row['preference_value'];
            }
        }
        return $values;
    }

    /** Initial form rendering only. POST input and existing offers always win. */
    public static function applyOfferDefault(PDO $pdo,int $userId,int $offerId,string $method,array &$offer,array $choices): void
    {
        if ($offerId > 0 || $method !== 'GET' || $userId < 1) { return; }
        try { $key = self::values($pdo,$userId)[self::OFFER_TEMPLATE]; }
        catch (\Throwable) { return; } // Optional preference availability must not prevent offer entry.
        if ($key === '') { return; }
        foreach ($choices as $choice) {
            if (($choice['pdf_layout_key'] ?? '') === $key && !empty($choice['is_active'])) {
                $offer['template_id'] = (int)$choice['id'];
                return;
            }
        }
    }

    public static function currentValues(): array
    {
        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId < 1) { return []; }
        if (!array_key_exists($userId,self::$requestValues)) {
            try { self::$requestValues[$userId] = self::values(Database::pdo(),$userId); }
            catch (\Throwable) { self::$requestValues[$userId] = []; }
        }
        return self::$requestValues[$userId];
    }

    public static function defaultLength(int $fallback, string $key = self::STANDARD): int
    {
        return (self::currentValues()[$key] ?? 0) ?: $fallback;
    }

    /** Invalidate only pagination memory; searches, sorting and other filters survive. */
    public static function synchronizeMemory(array &$session, array $values): void
    {
        $previous = $session['view_list_defaults'] ?? null;
        foreach (self::definitions() as $key => $definition) {
            $value = (int)($values[$key] ?? 0);
            if ($value === (int)($previous[$key] ?? 0)) { continue; }
            foreach (($session['admin_filter_memory'] ?? []) as $path => $state) {
                $isCustomer = $path === '/system/customers';
                if (($key === self::CUSTOMERS) !== $isCustomer) { continue; }
                if (is_array($state['query'] ?? null)) {
                    unset($session['admin_filter_memory'][$path]['query']['per_page'],$session['admin_filter_memory'][$path]['query']['page']);
                }
            }
        }
        $session['view_list_defaults'] = $values;
    }

    public static function save(PDO $pdo, int $userId, array $input): array
    {
        $values = [];
        foreach (self::definitions() as $key => $definition) {
            $value = $input[$definition['name']] ?? null;
            if (!is_scalar($value) || !in_array((string)$value,array_map('strval',[0,...$definition['options']]),true)) {
                throw new \DomainException('Bitte eine gültige Listenlänge auswählen.');
            }
            $values[$key] = (int)$value;
        }
        // An already open older settings form must not erase this newer preference.
        if (array_key_exists('offer_pdf_template',$input)) {
            $candidate=$input['offer_pdf_template'];
            if (!is_string($candidate) || !array_key_exists($candidate,self::OFFER_TEMPLATE_OPTIONS)) {
                throw new \DomainException('Bitte eine gültige Angebotsart auswählen.');
            }
            $values[self::OFFER_TEMPLATE]=$candidate;
        }
        $pdo->beginTransaction();
        try {
            $user = $pdo->prepare('SELECT status FROM users WHERE id=? FOR UPDATE');
            $user->execute([$userId]);
            if ($userId < 1 || $user->fetchColumn() !== 'active') { throw new \DomainException('Das Benutzerkonto ist nicht aktiv.'); }
            $before = self::values($pdo,$userId);
            $values[self::OFFER_TEMPLATE] ??= $before[self::OFFER_TEMPLATE];
            $stmt = $pdo->prepare('INSERT INTO user_preferences (user_id,preference_key,preference_value,created_at,updated_at) VALUES (?,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE preference_value=VALUES(preference_value),updated_at=NOW()');
            foreach ($values as $key => $value) { $stmt->execute([$userId,$key,(string)$value]); }
            $pdo->commit();
            self::$requestValues[$userId] = $values;
            return ['before'=>$before,'after'=>$values];
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
    }
}
