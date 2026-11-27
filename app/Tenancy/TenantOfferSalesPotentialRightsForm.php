<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;

/** Session-bound form of the sales potential rights (decision A2); controller still enforces login, CSRF and view mode. */
final class TenantOfferSalesPotentialRightsForm
{
    public static function sign(int $actor, int $tenant, string $type, int $subject, string $expected, string $secret): array
    {
        self::validate($actor, $tenant, $type, $subject, $expected, $secret);
        return PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'scope'=>'offers','type'=>'sales_potential_rights_'.$type,
            'subject'=>$subject,'expected'=>$expected,'catalog'=>self::catalog()], $secret);
    }

    public static function request(int $actor, string $secret, array $input): array
    {
        if (strlen($secret) < 32 || !is_string($input['context'] ?? null) || !is_string($input['signature'] ?? null)
            || !is_array($input['decisions'] ?? null)) throw new DomainException('Ungültiges Umsatzpotenzialrechteformular.');
        $form = PermissionFormContext::verify($input['context'], $input['signature'], $secret, $actor);
        if (!in_array($form['type'] ?? null, ['sales_potential_rights_role','sales_potential_rights_user'], true)
            || ($form['scope'] ?? null) !== 'offers' || ($form['catalog'] ?? null) !== self::catalog()
            || !is_int($form['tenant'] ?? null) || !is_int($form['subject'] ?? null) || !is_string($form['expected'] ?? null)) {
            throw new DomainException('Falscher Umsatzpotenzialrechteformularbezug.');
        }
        $keys = array_keys($input['decisions']);sort($keys);$catalog = array_keys(TenantOfferSalesPotentialActionCatalog::LABELS);sort($catalog);
        if ($keys !== $catalog) throw new \InvalidArgumentException('Unvollständiges Umsatzpotenzialrechteformular.');
        $type = substr($form['type'], 23);
        self::validate($actor, $form['tenant'], $type, $form['subject'], $form['expected'], $secret);
        return ['tenant'=>$form['tenant'],'type'=>$type,'subject'=>$form['subject'],'expected'=>$form['expected'],'decisions'=>$input['decisions']];
    }

    private static function validate(int $actor, int $tenant, string $type, int $subject, string $expected, string $secret): void
    {
        if (min($actor, $tenant, $subject) < 1 || !in_array($type, ['role','user'], true)
            || !preg_match('/^[a-f0-9]{64}$/D', $expected) || strlen($secret) < 32) throw new DomainException('Ungültiger Umsatzpotenzialrechteformularbezug.');
    }

    private static function catalog(): string
    {
        return hash('sha256', json_encode(array_keys(TenantOfferSalesPotentialActionCatalog::LABELS), JSON_THROW_ON_ERROR));
    }
}
