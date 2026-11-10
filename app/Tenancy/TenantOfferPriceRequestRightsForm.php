<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;

/** Session-bound form of the price request rights (decision W6); controller still enforces login, CSRF and view mode. */
final class TenantOfferPriceRequestRightsForm
{
    public static function sign(int $actor, int $tenant, string $type, int $subject, string $expected, string $secret): array
    {
        self::validate($actor, $tenant, $type, $subject, $expected, $secret);
        return PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'scope'=>'offers','type'=>'price_request_rights_'.$type,
            'subject'=>$subject,'expected'=>$expected,'catalog'=>self::catalog()], $secret);
    }

    public static function request(int $actor, string $secret, array $input): array
    {
        if (strlen($secret) < 32 || !is_string($input['context'] ?? null) || !is_string($input['signature'] ?? null)
            || !is_array($input['decisions'] ?? null)) throw new DomainException('Ungültiges Preisanfragerechteformular.');
        $form = PermissionFormContext::verify($input['context'], $input['signature'], $secret, $actor);
        if (!in_array($form['type'] ?? null, ['price_request_rights_role','price_request_rights_user'], true)
            || ($form['scope'] ?? null) !== 'offers' || ($form['catalog'] ?? null) !== self::catalog()
            || !is_int($form['tenant'] ?? null) || !is_int($form['subject'] ?? null) || !is_string($form['expected'] ?? null)) {
            throw new DomainException('Falscher Preisanfragerechteformularbezug.');
        }
        $keys = array_keys($input['decisions']);sort($keys);$catalog = array_keys(TenantOfferPriceRequestActionCatalog::LABELS);sort($catalog);
        if ($keys !== $catalog) throw new \InvalidArgumentException('Unvollständiges Preisanfragerechteformular.');
        $type = substr($form['type'], 21);
        self::validate($actor, $form['tenant'], $type, $form['subject'], $form['expected'], $secret);
        return ['tenant'=>$form['tenant'],'type'=>$type,'subject'=>$form['subject'],'expected'=>$form['expected'],'decisions'=>$input['decisions']];
    }

    private static function validate(int $actor, int $tenant, string $type, int $subject, string $expected, string $secret): void
    {
        if (min($actor, $tenant, $subject) < 1 || !in_array($type, ['role','user'], true)
            || !preg_match('/^[a-f0-9]{64}$/D', $expected) || strlen($secret) < 32) throw new DomainException('Ungültiger Preisanfragerechteformularbezug.');
    }

    private static function catalog(): string
    {
        return hash('sha256', json_encode(array_keys(TenantOfferPriceRequestActionCatalog::LABELS), JSON_THROW_ON_ERROR));
    }
}
