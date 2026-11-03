<?php
declare(strict_types=1);
namespace App\Tenancy;

use InvalidArgumentException;

/**
 * Customer actions in the tenant scope 'customers' and the confirmed role standards (user decision B2,
 * 2026-11-02: like tenders – admin/internal/account managers read and write, dispatcher/viewer read, delete admin only).
 * Declaring them never assigns roles or enables a policy; the tenant setup service installs them.
 */
final class CustomerActionCatalog
{
    public const SCOPE = 'customers';

    /** @return array<string,array{label:string,level:AccessLevel}> */
    public static function all(): array
    {
        return [
            'action.customers.view' => ['label'=>'Kunden ansehen', 'level'=>AccessLevel::Read],
            'action.customers.export' => ['label'=>'Kundenliste exportieren', 'level'=>AccessLevel::Read],
            'action.customers.edit' => ['label'=>'Mandantenwerte bearbeiten (Status, Betreuung, Konditionen, Notizen)', 'level'=>AccessLevel::Write],
            'action.customers.create' => ['label'=>'Kunden anlegen', 'level'=>AccessLevel::Write],
            'action.customers.master.edit' => ['label'=>'Gemeinsame Stammdaten bearbeiten (Name, UID, Anschrift)', 'level'=>AccessLevel::Write],
            'action.customers.contacts.edit' => ['label'=>'Kunden-Ansprechpartner anlegen und bearbeiten', 'level'=>AccessLevel::Write],
            'action.customers.addresses.edit' => ['label'=>'Adressen anlegen und bearbeiten', 'level'=>AccessLevel::Write],
            'action.customers.delete' => ['label'=>'Kunden, Ansprechpartner und Adressen löschen', 'level'=>AccessLevel::Write],
        ];
    }

    /** Data level per role and allowed actions per role (role codes as in TenantTenderRoleStandardCatalog::ROLES). */
    public const ROLE_LEVELS = ['admin'=>3, 'sales_internal'=>3, 'sales_external'=>3, 'disponent'=>2, 'viewer'=>2];

    /** @return array<string,list<string>> */
    public static function roleActions(): array
    {
        $read = ['action.customers.view', 'action.customers.export'];
        $write = [...$read, 'action.customers.edit', 'action.customers.create', 'action.customers.master.edit',
            'action.customers.contacts.edit', 'action.customers.addresses.edit'];
        return ['admin'=>[...$write, 'action.customers.delete'], 'sales_internal'=>$write, 'sales_external'=>$write,
            'disponent'=>$read, 'viewer'=>$read];
    }

    public static function requiredLevel(string $action): AccessLevel
    {
        return self::all()[$action]['level'] ?? throw new InvalidArgumentException('Unbekannte Kundenaktion.');
    }
}
