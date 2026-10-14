<?php
declare(strict_types=1);

namespace App\Tenancy;

/** Proposed Wenzel role defaults for the disabled tenant tender scopes. */
final class TenantTenderRoleStandardCatalog
{
    /** @var array<string,string> */
    public const ROLES = [
        'admin' => 'Administrator',
        'sales_internal' => 'Innendienst',
        'sales_external' => 'Kundenbetreuer',
        'viewer' => 'Lesender Zugriff',
        'disponent' => 'Disponent',
    ];

    /** @var array<string,array<string,int>> */
    public const LEVELS = [
        'admin' => [
            'tenders' => 3,
            'tenders.documents' => 3,
            'tenders.approval' => 3,
            'tenders.submission' => 3,
            'tenders.result' => 3,
            'tenders.submission.correction' => 3,
            'tenders.result.correction' => 3,
            'tenders.archive' => 3,
            'tenders.delivery' => 3,
            'tenders.delivery.reconcile' => 3,
            'tenders.public_link' => 3,
        ],
        'sales_internal' => [
            'tenders' => 3,
            'tenders.documents' => 3,
            'tenders.approval' => 3,
            'tenders.submission' => 3,
            'tenders.result' => 3,
            'tenders.submission.correction' => 0,
            'tenders.result.correction' => 0,
            'tenders.archive' => 3,
            'tenders.delivery' => 3,
            'tenders.delivery.reconcile' => 0,
            'tenders.public_link' => 3,
        ],
        'sales_external' => [
            'tenders' => 3,
            'tenders.documents' => 2,
            'tenders.approval' => 3,
            'tenders.submission' => 3,
            'tenders.result' => 3,
            'tenders.submission.correction' => 0,
            'tenders.result.correction' => 0,
            'tenders.archive' => 0,
            'tenders.delivery' => 3,
            'tenders.delivery.reconcile' => 0,
            'tenders.public_link' => 3,
        ],
        'viewer' => [
            'tenders' => 2,
            'tenders.documents' => 2,
            'tenders.approval' => 0,
            'tenders.submission' => 0,
            'tenders.result' => 0,
            'tenders.submission.correction' => 0,
            'tenders.result.correction' => 0,
            'tenders.archive' => 0,
            'tenders.delivery' => 0,
            'tenders.delivery.reconcile' => 0,
            'tenders.public_link' => 0,
        ],
        'disponent' => [
            'tenders' => 3,
            'tenders.documents' => 2,
            'tenders.approval' => 0,
            'tenders.submission' => 0,
            'tenders.result' => 0,
            'tenders.submission.correction' => 0,
            'tenders.result.correction' => 0,
            'tenders.archive' => 0,
            'tenders.delivery' => 0,
            'tenders.delivery.reconcile' => 0,
            'tenders.public_link' => 0,
        ],
    ];

    public static function validate(): bool
    {
        $expectedScopes = array_keys(TenantTenderPermissionCatalog::LABELS);
        foreach (self::ROLES as $code => $_name) {
            if (!isset(self::LEVELS[$code]) || array_keys(self::LEVELS[$code]) !== $expectedScopes) {
                return false;
            }
            foreach (self::LEVELS[$code] as $level) {
                if ($level < 0 || $level > 3) {
                    return false;
                }
            }
        }
        return array_keys(self::LEVELS) === array_keys(self::ROLES);
    }
}
